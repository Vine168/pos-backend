<?php

declare(strict_types=1);

namespace App\Filament\Office\Pages;

use App\Actions\Billing\SwitchAddon;
use App\Enums\Module;
use App\Enums\SupportTicketStatus;
use App\Filament\Office\Clusters\SettingsCluster;
use App\Models\Plan;
use App\Models\Subscription as SubscriptionModel;
use App\Models\SubscriptionInvoice;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\ModuleAddons;
use App\Services\Billing\PlanLimits;
use App\Services\Money\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;

/**
 * BO-Billing: plans, the next payment, invoices and cancelling. Reachable by
 * the owner even while the shop is suspended for an unpaid invoice. Plan
 * changes go to the platform team as a request (they change the bill).
 */
class Subscription extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?int $navigationSort = 19;

    protected static ?string $slug = 'subscription';

    protected static ?string $cluster = SettingsCluster::class;

    protected string $view = 'filament.office.pages.subscription';

    public static function getNavigationLabel(): string
    {
        return __('settings.nav.billing');
    }

    public function getTitle(): string
    {
        return __('settings.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->user()->tenant->name ?? null;
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        // BO-Staff: billing & subscription is the owner's.
        return $user instanceof User && $user->isOwner();
    }

    public function subscription(): ?SubscriptionModel
    {
        return SubscriptionModel::query()->with('plan')->first();
    }

    /** @return Collection<int, Plan> */
    public function plans(): Collection
    {
        return Plan::query()->where('active', true)->orderBy('sort')->orderBy('price_usd_cents')->get();
    }

    /** @return Collection<int, SubscriptionInvoice> */
    public function invoices(): Collection
    {
        return SubscriptionInvoice::query()->orderByDesc('period_start')->orderByDesc('id')->limit(24)->get();
    }

    /** @return array{branches: array{used: int, max: int|null}, devices: array{used: int, max: int|null}} */
    public function usage(): array
    {
        return PlanLimits::usage($this->user()->tenant);
    }

    /** The plan a still-open request asks for, if any. */
    public function requestedPlanId(): ?int
    {
        $ticket = SupportTicket::query()
            ->where('kind', SupportTicket::KIND_PLAN_CHANGE)
            ->where('status', '!=', SupportTicketStatus::Solved)
            ->latest('id')
            ->first();

        return isset($ticket?->meta['to_plan_id']) ? (int) $ticket->meta['to_plan_id'] : null;
    }

    public function requestPlanAction(): Action
    {
        return Action::make('requestPlan')
            ->label(fn (array $arguments): string => $this->isUpgrade($this->planOf($arguments)) ? __('billing.upgrade') : __('billing.downgrade'))
            ->color(fn (array $arguments): string => $this->isUpgrade($this->planOf($arguments)) ? 'primary' : 'gray')
            ->size('sm')
            ->requiresConfirmation()
            ->modalIcon(Heroicon::OutlinedArrowsRightLeft)
            ->modalHeading(fn (array $arguments): string => __('billing.request_title', ['plan' => $this->planOf($arguments)?->translate('name')]))
            ->modalDescription(function (array $arguments): string {
                $plan = $this->planOf($arguments);
                $usage = $this->usage();
                $over = collect(['branches' => $plan?->max_branches, 'devices' => $plan?->max_devices])
                    ->filter(fn (?int $max, string $what): bool => $max !== null && $usage[$what]['used'] > $max)
                    ->map(fn (?int $max, string $what): string => $usage[$what]['used'].' '.__('billing.'.$what))
                    ->join(', ');

                return __('billing.request_body', ['price' => MoneyFormatter::usd($plan->price_usd_cents ?? 0).' '.__('billing.per_'.($plan?->interval->value ?? 'month'))])
                    .($over !== '' ? ' '.__('billing.request_body_limits', ['plan' => $plan?->translate('name'), 'usage' => $over]) : '');
            })
            ->action(function (array $arguments): void {
                $plan = $this->planOf($arguments);
                $current = $this->subscription()?->plan;

                if ($plan === null || $plan->id === $current?->id) {
                    return;
                }

                $ticket = SupportTicket::query()->create([
                    'user_id' => $this->user()->id,
                    'kind' => SupportTicket::KIND_PLAN_CHANGE,
                    'subject' => __('billing.request_subject', ['from' => $current?->translate('name') ?? '—', 'to' => $plan->translate('name')], 'en'),
                    'meta' => ['from_plan_id' => $current?->id, 'to_plan_id' => $plan->id],
                ]);
                app(AuditLogger::class)->log('subscription.change_requested', $ticket, $this->user(), ['to' => $plan->code]);

                Notification::make()->success()->title(__('billing.request_sent'))->send();
            });
    }

    public function cancelAction(): Action
    {
        $subscription = $this->subscription();
        $ends = $subscription?->current_period_end->translatedFormat('j M Y');

        return Action::make('cancel')
            ->label(__('billing.cancel'))
            ->color('danger')
            ->outlined()
            ->visible($subscription !== null && ! $subscription->cancel_at_period_end)
            ->requiresConfirmation()
            ->modalDescription(__('billing.cancel_body', ['date' => $ends]))
            ->action(function () use ($subscription, $ends): void {
                $subscription?->update(['cancel_at_period_end' => true]);
                app(AuditLogger::class)->log('subscription.cancel_requested', $subscription, $this->user());
                Notification::make()->success()->title(__('billing.cancelled', ['date' => $ends]))->send();
            });
    }

    public function keepAction(): Action
    {
        $subscription = $this->subscription();

        return Action::make('keep')
            ->label(__('billing.keep'))
            ->visible($subscription !== null && $subscription->cancel_at_period_end)
            ->action(function () use ($subscription): void {
                $subscription?->update(['cancel_at_period_end' => false]);
                app(AuditLogger::class)->log('subscription.kept', $subscription, $this->user());
                Notification::make()->success()->title(__('billing.kept'))->send();
            });
    }

    /**
     * Modules the plan doesn't include that are sold as add-ons, and the ones the shop has.
     *
     * @return list<array{module: Module, cents: int, on: bool, offered: bool}>
     */
    public function addons(): array
    {
        $subscription = $this->subscription();
        $plan = $subscription?->plan;
        if ($plan === null) {
            return [];
        }

        $addons = app(ModuleAddons::class);
        $mine = $addons->of($this->freshTenant(), $plan);
        $rows = [];
        foreach (Module::cases() as $module) {
            $price = $addons->prices()->get($module->value);
            $on = in_array($module->value, $mine, true);
            if ($module === Module::Core || in_array($module->value, $plan->moduleValues(), true) || $price === null || (! $on && ! $price->active)) {
                continue;
            }
            $rows[] = ['module' => $module, 'cents' => $price->price_usd_cents, 'on' => $on, 'offered' => $price->active];
        }

        return $rows;
    }

    /** What the next period costs: the plan and the add-ons at today's prices. */
    public function nextAmount(): int
    {
        $subscription = $this->subscription();
        if ($subscription === null) {
            return 0;
        }

        $addons = app(ModuleAddons::class);

        return (int) array_sum(array_column($addons->lines($subscription->plan, $addons->of($this->freshTenant(), $subscription->plan)), 'amount_usd_cents'));
    }

    /** Add or remove one add-on (arguments: module, on). */
    public function addonAction(): Action
    {
        return Action::make('addon')
            ->label(fn (array $arguments): string => ($arguments['on'] ?? false) ? __('billing.addons.add') : __('billing.addons.remove'))
            ->color(fn (array $arguments): string => ($arguments['on'] ?? false) ? 'primary' : 'gray')
            ->outlined(fn (array $arguments): bool => ! ($arguments['on'] ?? false))
            ->requiresConfirmation()
            ->modalHeading(fn (array $arguments): string => __(($arguments['on'] ?? false) ? 'billing.addons.add_title' : 'billing.addons.remove_title', ['module' => Module::tryFrom($arguments['module'] ?? '')?->label() ?? '']))
            ->modalDescription(function (array $arguments): string {
                $price = app(ModuleAddons::class)->prices()->get($arguments['module'] ?? '');
                $per = __('billing.per_month');

                return ($arguments['on'] ?? false)
                    ? __('billing.addons.add_body', ['price' => MoneyFormatter::usd($price->price_usd_cents ?? 0).' '.$per])
                    : __('billing.addons.remove_body');
            })
            ->action(function (array $arguments, SwitchAddon $switch): void {
                $module = Module::tryFrom($arguments['module'] ?? '');
                if ($module === null) {
                    return;
                }

                try {
                    $switch->handle($this->freshTenant(), $module, (bool) ($arguments['on'] ?? false), $this->user());
                } catch (InvalidArgumentException) {
                    Notification::make()->danger()->title(__('billing.addons.failed'))->send();

                    return;
                }

                Notification::make()->success()->title(__(($arguments['on'] ?? false) ? 'billing.addons.added' : 'billing.addons.removed', ['module' => $module->label()]))->send();
            });
    }

    /** @param  array<string, mixed>  $arguments */
    private function planOf(array $arguments): ?Plan
    {
        return Plan::query()->where('active', true)->find($arguments['plan'] ?? null);
    }

    private function isUpgrade(?Plan $plan): bool
    {
        return ($plan->price_usd_cents ?? 0) > ($this->subscription()->plan->price_usd_cents ?? 0);
    }

    /** The shop as it is now (add-ons change within the request). */
    private function freshTenant(): Tenant
    {
        return Tenant::query()->findOrFail($this->user()->tenant_id);
    }

    private function user(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->tenant !== null, 403);

        return $user;
    }
}
