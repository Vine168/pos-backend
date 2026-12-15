<?php

declare(strict_types=1);

namespace App\Services\Admin;

use App\Enums\BillingInterval;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Models\Device;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\Tenant;
use App\Services\Billing\BillingClock;
use App\Services\Billing\ModuleAddons;
use App\Services\Onboarding\SetupWizard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * Admin-Clients: how each client is doing, worked out for many clients at
 * once (no query per row). Run without tenancy (the admin panel does).
 *
 * Health, most urgent first: suspended, past due, not syncing (a paired
 * device and no sync for 24 h), setup not finished, trial, healthy.
 */
final class ClientHealth
{
    public const int NOT_SYNCING_HOURS = 24;

    public const string SUSPENDED = 'suspended';

    public const string PAST_DUE = 'past_due';

    public const string NOT_SYNCING = 'not_syncing';

    public const string SETUP = 'setup';

    public const string TRIAL = 'trial';

    public const string HEALTHY = 'healthy';

    /** Health values that need someone to look. */
    public const array ATTENTION = [self::SUSPENDED, self::PAST_DUE, self::NOT_SYNCING, self::SETUP];

    /** @var array<int, array{devices: int, last_sync: Carbon|null, branches: int, overdue_since: string|null}> */
    private array $stats = [];

    /** @param  iterable<Tenant>  $tenants */
    public function __construct(iterable $tenants)
    {
        $ids = collect($tenants)->map(fn (Tenant $t): int => $t->id)->all();

        if ($ids === []) {
            return;
        }

        $devices = DB::table('devices')->whereIn('tenant_id', $ids)->whereNull('revoked_at')->whereNotNull('paired_at')
            ->groupBy('tenant_id')->selectRaw('tenant_id, count(*) as n, max(last_seen_at) as last')->get()->keyBy('tenant_id');
        $branches = DB::table('branches')->whereIn('tenant_id', $ids)->groupBy('tenant_id')->selectRaw('tenant_id, count(*) as n')->pluck('n', 'tenant_id');
        $overdue = DB::table('subscription_invoices')->whereIn('tenant_id', $ids)
            ->where('status', SubscriptionInvoiceStatus::Open->value)
            ->whereDate('due_on', '<', BillingClock::today()->toDateString())
            ->groupBy('tenant_id')->selectRaw('tenant_id, min(due_on) as since')->pluck('since', 'tenant_id');

        foreach ($ids as $id) {
            $last = $devices[$id]->last ?? null;
            $this->stats[$id] = [
                'devices' => (int) ($devices[$id]->n ?? 0),
                'last_sync' => $last !== null ? Date::parse((string) $last) : null,
                'branches' => (int) ($branches[$id] ?? 0),
                'overdue_since' => isset($overdue[$id]) ? substr((string) $overdue[$id], 0, 10) : null,
            ];
        }
    }

    public function devices(Tenant $tenant): int
    {
        return $this->stats[$tenant->id]['devices'] ?? 0;
    }

    public function branches(Tenant $tenant): int
    {
        return $this->stats[$tenant->id]['branches'] ?? 0;
    }

    public function lastSync(Tenant $tenant): ?Carbon
    {
        return $this->stats[$tenant->id]['last_sync'] ?? null;
    }

    /** Days since the oldest unpaid invoice was due, or null. */
    public function daysPastDue(Tenant $tenant): ?int
    {
        $since = $this->stats[$tenant->id]['overdue_since'] ?? null;

        return $since === null ? null : (int) BillingClock::date($since)->diffInDays(BillingClock::today());
    }

    /** @return array{key: string, label: string, color: string} */
    public function health(Tenant $tenant): array
    {
        $subscription = $tenant->subscription;
        $last = $this->lastSync($tenant);
        $done = count(array_intersect(SetupWizard::STEPS, [...($tenant->onboarding['done'] ?? []), ...($tenant->onboarding['skipped'] ?? [])]));

        [$key, $label] = match (true) {
            ! $tenant->isActive() => [self::SUSPENDED, __('admin.health.suspended')],
            ($days = $this->daysPastDue($tenant)) !== null => [self::PAST_DUE, trans_choice('admin.health.past_due', $days, ['n' => $days])],
            $this->devices($tenant) > 0 && ($last === null || $last->lt(Date::now()->subHours(self::NOT_SYNCING_HOURS))) => [
                self::NOT_SYNCING,
                $last === null ? __('admin.health.never_synced') : __('admin.health.not_syncing', ['hours' => (int) $last->diffInHours(Date::now())]),
            ],
            $tenant->onboarded_at === null => [self::SETUP, __('admin.health.setup', ['done' => $done, 'total' => count(SetupWizard::STEPS)])],
            $subscription?->status === SubscriptionStatus::Trialing => [self::TRIAL, trans_choice('admin.health.trial', $d = $this->trialDaysLeft($subscription), ['n' => $d])],
            default => [self::HEALTHY, __('admin.health.healthy')],
        };

        return ['key' => $key, 'label' => $label, 'color' => match ($key) {
            self::HEALTHY => 'success',
            self::TRIAL => 'info',
            self::SETUP => 'gray',
            self::NOT_SYNCING, self::PAST_DUE => 'warning',
            default => 'danger',
        }];
    }

    public static function icon(string $key): Heroicon
    {
        return match ($key) {
            self::HEALTHY => Heroicon::CheckCircle,
            self::TRIAL => Heroicon::Clock,
            self::SETUP => Heroicon::WrenchScrewdriver,
            self::SUSPENDED => Heroicon::PauseCircle,
            default => Heroicon::ExclamationTriangle,
        };
    }

    /**
     * Monthly recurring revenue of one client in cents while it pays (not on trial):
     * the plan price per month plus its add-ons.
     *
     * @param  list<string>  $addons  the client's add-on modules (Tenant::$addon_modules)
     */
    public static function mrr(?Subscription $subscription, array $addons = []): int
    {
        if ($subscription === null || ! in_array($subscription->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true)) {
            return 0;
        }

        $plan = $subscription->plan;
        $planMonthly = $plan->interval === BillingInterval::Year ? intdiv($plan->price_usd_cents, 12) : $plan->price_usd_cents;
        $addons = array_diff($addons, $plan->moduleValues());

        return $planMonthly + app(ModuleAddons::class)->monthlyCents(array_values($addons));
    }

    public static function trialDaysLeft(Subscription $subscription): int
    {
        return $subscription->trial_ends_at === null ? 0 : max(0, (int) BillingClock::today()->diffInDays(BillingClock::date($subscription->trial_ends_at), false));
    }

    /**
     * The four numbers above the list.
     *
     * @return array{paying: int, paying_new: int, mrr: int, mrr_avg: int, trials: int, trials_ending: int, past_due: int, outstanding: int}
     */
    public static function totals(): array
    {
        $subscriptions = Subscription::query()->with(['plan', 'tenant:id,addon_modules'])->get();
        $paying = $subscriptions->filter(fn (Subscription $s): bool => in_array($s->status, [SubscriptionStatus::Active, SubscriptionStatus::PastDue], true));
        $mrr = $paying->sum(fn (Subscription $s): int => self::mrr($s, $s->tenant->addon_modules ?? []));
        $trials = $subscriptions->filter(fn (Subscription $s): bool => $s->status === SubscriptionStatus::Trialing);
        $today = BillingClock::today();

        return [
            'paying' => $paying->count(),
            'paying_new' => $paying->filter(fn (Subscription $s): bool => $s->created_at !== null && $s->created_at->gte($today->startOfMonth()))->count(),
            'mrr' => (int) $mrr,
            'mrr_avg' => $paying->isEmpty() ? 0 : intdiv((int) $mrr, $paying->count()),
            'trials' => $trials->count(),
            'trials_ending' => $trials->filter(fn (Subscription $s): bool => $s->trial_ends_at !== null && BillingClock::date($s->trial_ends_at)->lte($today->addDays(7)))->count(),
            'past_due' => $subscriptions->filter(fn (Subscription $s): bool => $s->status === SubscriptionStatus::PastDue)->count(),
            'outstanding' => (int) SubscriptionInvoice::query()->where('status', SubscriptionInvoiceStatus::Open)->whereDate('due_on', '<', $today->toDateString())->sum('amount_usd_cents'),
        ];
    }

    /** Device ids of a client that are paired and have not synced for a day. */
    public static function isStale(Device $device): bool
    {
        return $device->last_seen_at === null || $device->last_seen_at->lt(Date::now()->subHours(self::NOT_SYNCING_HOURS));
    }
}
