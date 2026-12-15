<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SubscriptionInvoices\Pages;

use App\Actions\Billing\SendInvoiceReminder;
use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Filament\Admin\Resources\SubscriptionInvoices\SubscriptionInvoiceResource;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\User;
use App\Services\Billing\BillingClock;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use RuntimeException;

/** Admin-Subscriptions: this month's billing, then every invoice. */
class ListSubscriptionInvoices extends ListRecords
{
    protected static string $resource = SubscriptionInvoiceResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('admin.nav.invoices');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return BillingClock::today()->translatedFormat('F Y');
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('remindAll')
                ->label(__('admin.invoices.remind_all'))
                ->icon(Heroicon::OutlinedBellAlert)
                ->requiresConfirmation()
                ->modalDescription(fn (): string => trans_choice('admin.invoices.remind_all_help', $n = self::overdue(SubscriptionInvoice::query())->count(), ['n' => $n]))
                ->disabled(fn (): bool => ! self::overdue(SubscriptionInvoice::query())->exists())
                ->action(function (): void {
                    /** @var User $admin */
                    $admin = auth()->user();
                    $sent = 0;
                    $skipped = 0;
                    foreach (self::overdue(SubscriptionInvoice::query()->with('tenant'))->get() as $invoice) {
                        try {
                            app(SendInvoiceReminder::class)->handle($invoice, $admin);
                            $sent++;
                        } catch (RuntimeException) {
                            $skipped++;
                        }
                    }
                    Notification::make()->success()->title(__('admin.invoices.remind_all_done', ['sent' => $sent, 'skipped' => $skipped]))->send();
                }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('admin.invoices-kpis')->viewData(fn (): array => ['kpis' => self::month()]),
            $this->getTabsContentComponent(),
            EmbeddedTable::make(),
            View::make('admin.invoices-note'),
        ]);
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('admin.invoices.tabs.all')),
            'unpaid' => Tab::make(__('admin.invoices.tabs.unpaid'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', SubscriptionInvoiceStatus::Open))
                ->badge(SubscriptionInvoice::query()->where('status', SubscriptionInvoiceStatus::Open)->count()),
            'overdue' => Tab::make(__('admin.invoices.tabs.overdue'))
                ->modifyQueryUsing(fn (Builder $query): Builder => self::overdue($query))
                ->badge(self::overdue(SubscriptionInvoice::query())->count())
                ->badgeColor('danger'),
            'paid' => Tab::make(__('admin.invoices.tabs.paid'))
                ->modifyQueryUsing(fn (Builder $query): Builder => $query->where('status', SubscriptionInvoiceStatus::Paid)),
        ];
    }

    /**
     * @param  Builder<SubscriptionInvoice>  $query
     * @return Builder<SubscriptionInvoice>
     */
    public static function overdue(Builder $query): Builder
    {
        return $query->where('status', SubscriptionInvoiceStatus::Open)->whereDate('due_on', '<', BillingClock::today()->toDateString());
    }

    /** @return array{billed: int, invoices: int, collected: int, paid: int, outstanding: int, open: int, overdue: int, cancelled: int, cancelled_share: int} */
    public static function month(): array
    {
        $today = BillingClock::today();
        $month = SubscriptionInvoice::query()->where('status', '!=', SubscriptionInvoiceStatus::Void)
            ->whereBetween('issued_on', [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()]);
        $billed = (int) (clone $month)->sum('amount_usd_cents');
        $paid = (clone $month)->where('status', SubscriptionInvoiceStatus::Paid);
        $open = SubscriptionInvoice::query()->where('status', SubscriptionInvoiceStatus::Open);
        $cancelled = Subscription::query()->where('cancelled_at', '>=', $today->startOfMonth())->count();
        $paying = Subscription::query()->whereIn('status', [SubscriptionStatus::Active, SubscriptionStatus::PastDue])->count();

        return [
            'billed' => $billed,
            'invoices' => (clone $month)->count(),
            'collected' => (int) (clone $paid)->sum('amount_usd_cents'),
            'paid' => (clone $paid)->count(),
            'outstanding' => (int) (clone $open)->sum('amount_usd_cents'),
            'open' => (clone $open)->count(),
            'overdue' => self::overdue(SubscriptionInvoice::query())->count(),
            'cancelled' => $cancelled,
            'cancelled_share' => $paying + $cancelled === 0 ? 0 : (int) round($cancelled * 100 / ($paying + $cancelled)),
        ];
    }
}
