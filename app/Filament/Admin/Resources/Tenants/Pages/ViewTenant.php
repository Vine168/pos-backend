<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Tenants\Pages;

use App\Enums\OrderStatus;
use App\Enums\PaymentStatus;
use App\Enums\UserRole;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\Order;
use App\Models\Payment;
use App\Models\SubscriptionInvoice;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Admin\ClientHealth;
use App\Services\Audit\AuditLogger;
use App\Services\Tenancy\TenantContext;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Facades\Filament;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ViewRecord;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Auth\CanResetPassword;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\Password;

/**
 * Admin-Client: one client at a glance: plan, sales, branches and devices,
 * invoices, modules, recent activity, support tickets and support tools.
 *
 * @property Tenant $record
 */
class ViewTenant extends ViewRecord
{
    protected static string $resource = TenantResource::class;

    protected string $view = 'admin.client';

    public function getTitle(): string|Htmlable
    {
        return $this->record->name;
    }

    public function getSubheading(): string|Htmlable|null
    {
        $province = $this->record->branches()->whereNotNull('province')->value('province');

        return collect([__('admin.client.id', ['id' => $this->record->slug]), $this->record->business_type->getLabel(), $province])->filter()->join(' · ');
    }

    protected function getHeaderActions(): array
    {
        $actions = collect(TenantResource::accountActions())->keyBy(fn (Action $a): string => (string) $a->getName());

        return [
            $actions['changePlan'],
            $actions['subscribe'],
            $actions['suspend'],
            $actions['activate'],
            ActionGroup::make([
                EditAction::make(),
                $actions['extendTrial'],
                $actions['cancelAtPeriodEnd'],
                $this->resetOwnerAction(),
            ]),
        ];
    }

    public function owner(): ?User
    {
        return User::query()->where('tenant_id', $this->record->id)->where('role', UserRole::Owner)->orderBy('id')->first();
    }

    /** Sends the owner a link to set a new back-office password (by email: the only channel there is today). */
    public function resetOwnerAction(): Action
    {
        return Action::make('resetOwner')
            ->label(__('admin.client.reset_owner'))
            ->icon(Heroicon::OutlinedKey)
            ->requiresConfirmation()
            ->modalDescription(fn (): string => ($owner = $this->owner()) !== null && filled($owner->email)
                ? __('admin.client.reset_owner_help', ['email' => $owner->email])
                : __('admin.client.reset_owner_no_email'))
            ->disabled(fn (): bool => blank($this->owner()?->email))
            ->action(function (): void {
                $owner = $this->owner();
                if ($owner === null || blank($owner->email)) {
                    return;
                }

                $panel = Filament::getPanel('office');
                Password::broker($panel->getAuthPasswordBroker())->sendResetLink(['email' => $owner->email], function (CanResetPassword $user, string $token) use ($panel): void {
                    $notification = app(ResetPasswordNotification::class, ['token' => $token]);
                    $notification->url = $panel->getResetPasswordUrl($token, $user);
                    $user->notify($notification);
                });

                app(TenantContext::class)->run($this->record->id, fn () => app(AuditLogger::class)->log('admin.owner_reset_sent', $owner, auth()->user()));
                Notification::make()->success()->title(__('admin.client.reset_sent'))->send();
            });
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $tenant = $this->record->loadMissing('subscription.plan');
        $health = new ClientHealth([$tenant]);

        return app(TenantContext::class)->run($tenant->id, function () use ($tenant, $health): array {
            $from = Date::now()->subDays(30);
            $sales = Order::query()->whereIn('status', [OrderStatus::Paid, OrderStatus::Refunded])->where('paid_at', '>=', $from);
            $net = (int) (clone $sales)->sum('total_usd_cents') - (int) (clone $sales)->sum('refunded_usd_cents');
            $paid = Payment::query()->where('status', PaymentStatus::Confirmed)->whereIn('order_id', (clone $sales)->select('id'));
            $paidTotal = (int) (clone $paid)->sum('amount_usd_cents');
            $khqr = (int) (clone $paid)->where('method', 'khqr')->sum('amount_usd_cents');
            $devices = Device::query()->with('branch:id,name')->whereNull('revoked_at')->whereNotNull('paired_at')->orderBy('branch_id')->orderBy('name')->get();

            return [
                'tenant' => $tenant,
                'health' => $health->health($tenant),
                'owner' => $this->owner(),
                'sales' => $net,
                'orders' => (clone $sales)->count(),
                'khqrShare' => $paidTotal === 0 ? null : (int) round($khqr * 100 / $paidTotal),
                'branches' => $health->branches($tenant),
                'devices' => $devices,
                'offline' => $devices->filter(fn (Device $d): bool => ! $d->isOnline())->count(),
                'invoices' => SubscriptionInvoice::query()->orderByDesc('issued_on')->limit(6)->get(),
                'activity' => AuditLog::query()->with('actor')->orderByDesc('id')->limit(15)->get(),
                'tickets' => SupportTicket::query()->orderByDesc('id')->limit(10)->get(),
            ];
        });
    }
}
