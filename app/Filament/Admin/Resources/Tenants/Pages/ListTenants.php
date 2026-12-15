<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Tenants\Pages;

use App\Enums\SubscriptionInvoiceStatus;
use App\Enums\SubscriptionStatus;
use App\Enums\TenantStatus;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use App\Models\Tenant;
use App\Services\Admin\ClientHealth;
use App\Services\Billing\BillingClock;
use App\Services\Money\MoneyFormatter;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Filament\Schemas\Components\EmbeddedTable;
use Filament\Schemas\Components\RenderHook;
use Filament\Schemas\Components\Tabs\Tab;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\View\PanelsRenderHook;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Admin-Clients. */
class ListTenants extends ListRecords
{
    protected static string $resource = TenantResource::class;

    private ?ClientHealth $health = null;

    public function getTitle(): string|Htmlable
    {
        return __('admin.clients.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return __('admin.clients.subheading', [
            'companies' => number_format(Tenant::query()->count()),
            'branches' => number_format(DB::table('branches')->count()),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('export')->label(__('admin.export'))->icon(Heroicon::OutlinedArrowDownTray)->color('gray')
                ->action(fn (): StreamedResponse => $this->export()),
            CreateAction::make()->label(__('admin.clients.add')),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('admin.clients-kpis')->viewData(fn (): array => ['totals' => ClientHealth::totals()]),
            $this->getTabsContentComponent(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_BEFORE),
            EmbeddedTable::make(),
            RenderHook::make(PanelsRenderHook::RESOURCE_PAGES_LIST_RECORDS_TABLE_AFTER),
        ]);
    }

    public function getTabs(): array
    {
        return [
            'all' => Tab::make(__('admin.clients.tabs.all'))->badge(Tenant::query()->count()),
            'attention' => Tab::make(__('admin.clients.tabs.attention'))
                ->modifyQueryUsing(fn (Builder $query): Builder => self::needsAttention($query))
                ->badge(self::needsAttention(Tenant::query())->count()),
            'trials' => Tab::make(__('admin.clients.tabs.trials'))
                ->modifyQueryUsing(fn (Builder $query): Builder => self::withStatus($query, SubscriptionStatus::Trialing))
                ->badge(self::withStatus(Tenant::query(), SubscriptionStatus::Trialing)->count()),
            'past_due' => Tab::make(__('admin.clients.tabs.past_due'))
                ->modifyQueryUsing(fn (Builder $query): Builder => self::pastDue($query))
                ->badge(self::pastDue(Tenant::query())->count()),
            'not_syncing' => Tab::make(__('admin.clients.tabs.not_syncing'))
                ->modifyQueryUsing(fn (Builder $query): Builder => self::notSyncing($query))
                ->badge(self::notSyncing(Tenant::query())->count()),
        ];
    }

    /** The health of the clients on this page of the list, worked out once. */
    public function health(): ClientHealth
    {
        return $this->health ??= new ClientHealth($this->getTableRecords()->all());
    }

    /**
     * @param  Builder<Tenant>  $query
     * @return Builder<Tenant>
     */
    public static function notSyncing(Builder $query): Builder
    {
        $paired = fn ($q) => $q->whereNull('revoked_at')->whereNotNull('paired_at');

        return $query->whereHas('devices', $paired)
            ->whereDoesntHave('devices', fn ($q) => $paired($q)->where('last_seen_at', '>=', Date::now()->subHours(ClientHealth::NOT_SYNCING_HOURS)));
    }

    /**
     * @param  Builder<Tenant>  $query
     * @return Builder<Tenant>
     */
    public static function pastDue(Builder $query): Builder
    {
        return $query->whereExists(fn ($q) => $q->from('subscription_invoices')->whereColumn('subscription_invoices.tenant_id', 'tenants.id')
            ->where('status', SubscriptionInvoiceStatus::Open->value)
            ->whereDate('due_on', '<', BillingClock::today()->toDateString()));
    }

    /**
     * @param  Builder<Tenant>  $query
     * @return Builder<Tenant>
     */
    public static function needsAttention(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->where('status', TenantStatus::Suspended)
            ->orWhereNull('onboarded_at')
            ->orWhere(fn (Builder $q) => self::pastDue($q))
            ->orWhere(fn (Builder $q) => self::notSyncing($q)));
    }

    /**
     * @param  Builder<Tenant>  $query
     * @return Builder<Tenant>
     */
    private static function withStatus(Builder $query, SubscriptionStatus $status): Builder
    {
        return $query->whereHas('subscription', fn ($q) => $q->where('status', $status));
    }

    private function export(): StreamedResponse
    {
        $tenants = Tenant::query()->with('subscription.plan')->orderBy('name')->get();
        $health = new ClientHealth($tenants);

        return response()->streamDownload(function () use ($tenants, $health): void {
            $out = fopen('php://output', 'wb');
            if ($out === false) {
                return;
            }
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', __('admin.clients.client'), __('admin.clients.type'), __('admin.clients.plan'), __('admin.clients.branches'), __('admin.clients.devices'), 'MRR', __('admin.clients.last_sync'), __('admin.clients.health')], escape: '');
            foreach ($tenants as $tenant) {
                fputcsv($out, [
                    $tenant->id, $tenant->name, $tenant->business_type->getLabel(), $tenant->subscription?->plan->code ?? '',
                    $health->branches($tenant), $health->devices($tenant), MoneyFormatter::usd(ClientHealth::mrr($tenant->subscription, $tenant->addon_modules)),
                    $health->lastSync($tenant)?->toIso8601String() ?? '', $health->health($tenant)['label'],
                ], escape: '');
            }
            fclose($out);
        }, 'clients-'.Date::now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
