<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Enums\KitchenStatus;
use App\Enums\Module;
use App\Enums\OrderSource;
use App\Enums\OrderStatus;
use App\Events\OrderUpdated;
use App\Models\Order;
use App\Models\Tenant;
use App\Services\Audit\AuditLogger;
use App\Services\QrMenu\QrOrdering;
use App\Services\Tenancy\TenantContext;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/**
 * BO-QR-Settings "Auto-reject after N min if nobody answers": QR orders that
 * staff never accepted are cancelled, so the customer is not left waiting.
 * Only unpaid orders with nothing sent to the kitchen.
 */
class RejectWaitingQrOrdersCommand extends Command
{
    protected $signature = 'pos:reject-waiting-qr-orders';

    protected $description = 'Cancel QR orders nobody accepted within the shop\'s time limit';

    public function handle(TenantContext $tenancy, AuditLogger $audit): int
    {
        $tenants = $tenancy->withoutTenancy(fn () => Tenant::query()->whereNotNull('qr_settings')->get());
        $rejected = 0;

        foreach ($tenants as $tenant) {
            $minutes = QrOrdering::settings($tenant)['auto_reject_minutes'];

            if (! is_int($minutes) || $minutes <= 0 || ! $tenant->isActive() || ! $tenant->hasModule(Module::QrMenu)) {
                continue;
            }

            $rejected += $tenancy->run($tenant->id, function () use ($tenant, $minutes, $audit): int {
                $orders = Order::query()
                    ->where('source', OrderSource::Qr)
                    ->where('status', OrderStatus::Open)
                    ->where('opened_at', '<=', Date::now()->subMinutes($minutes))
                    ->whereDoesntHave('items', fn ($q) => $q->where('kitchen_status', '!=', KitchenStatus::Pending))
                    ->whereDoesntHave('payments')
                    ->get();

                foreach ($orders as $order) {
                    DB::transaction(function () use ($order, $tenant, $minutes, $audit): void {
                        $order->forceFill([
                            'status' => OrderStatus::Voided,
                            'voided_at' => Date::now(),
                            'void_reason' => __('qr.auto_rejected', ['minutes' => $minutes], $tenant->locale),
                            'version' => $order->version + 1,
                        ])->save();
                        $order->items()->update(['kitchen_status' => KitchenStatus::Cancelled]);
                        $audit->log('order.auto_rejected', $order, null, ['minutes' => $minutes], $order->branch_id);
                    });
                    event(OrderUpdated::for($order));
                }

                return $orders->count();
            });
        }

        $this->info("Rejected: {$rejected}");

        return self::SUCCESS;
    }
}
