<?php

declare(strict_types=1);

namespace App\Providers;

use App\Models\Branch;
use App\Models\CashMovement;
use App\Models\Category;
use App\Models\Device;
use App\Models\DiningTable;
use App\Models\ExchangeRate;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Payment;
use App\Models\PersonalAccessToken;
use App\Models\Plan;
use App\Models\Printer;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderLine;
use App\Models\QrCode;
use App\Models\RecipeLine;
use App\Models\Refund;
use App\Models\Shift;
use App\Models\Staff;
use App\Models\StockAdjustment;
use App\Models\StockItem;
use App\Models\StockItemLevel;
use App\Models\StockItemMovement;
use App\Models\StockLevel;
use App\Models\StockMovement;
use App\Models\Subscription;
use App\Models\SubscriptionInvoice;
use App\Models\Supplier;
use App\Models\SupportTicket;
use App\Models\TaxDocument;
use App\Models\TelegramSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Billing\ModuleAddons;
use App\Services\EInvoicing\EInvoiceSubmitter;
use App\Services\Otp\ChainOtpSender;
use App\Services\Otp\LogOtpSender;
use App\Services\Otp\OtpSender;
use App\Services\Otp\PlasGateSmsSender;
use App\Services\Otp\TelegramGatewayOtpSender;
use App\Services\Tenancy\TenantContext;
use Filament\Tables\Table;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use InvalidArgumentException;
use Laravel\Sanctum\Sanctum;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // One tenant context per request / job lifecycle.
        $this->app->scoped(TenantContext::class);
        $this->app->scoped(ModuleAddons::class);

        // E-invoicing (CamInvoice) driver: "none" until the official integration exists.
        $this->app->singleton(EInvoiceSubmitter::class, function ($app): EInvoiceSubmitter {
            $driver = (string) (config('einvoice.driver') ?: 'none');
            $class = config("einvoice.drivers.{$driver}") ?? throw new InvalidArgumentException("Unknown EINVOICE_DRIVER [{$driver}].");

            return $app->make($class);
        });

        // One-time codes: OTP_DRIVER lists senders, first match per channel ("telegram,log").
        $this->app->singleton(OtpSender::class, function ($app): OtpSender {
            $drivers = array_values(array_filter(array_map('trim', explode(',', (string) (config('pos.otp.driver') ?: 'log')))));

            return new ChainOtpSender(array_map(fn (string $driver): OtpSender => match ($driver) {
                'log' => $app->make(LogOtpSender::class),
                'telegram' => $app->make(TelegramGatewayOtpSender::class),
                'plasgate' => $app->make(PlasGateSmsSender::class),
                default => throw new InvalidArgumentException("Unknown OTP_DRIVER [{$driver}]."),
            }, $drivers));
        });
    }

    public function boot(): void
    {
        // Fail loudly on lazy loading, silently discarded attributes and missing attributes.
        Model::shouldBeStrict(! $this->app->isProduction());

        // BO-Phone-Set: on a phone every list reads as stacked rows, not a table to scroll sideways.
        Table::configureUsing(fn (Table $table): Table => $table->stackedOnMobile());

        // Short, stable type names in polymorphic columns (audit logs, tokens).
        Relation::enforceMorphMap([
            'user' => User::class,
            'tenant' => Tenant::class,
            'branch' => Branch::class,
            'staff' => Staff::class,
            'device' => Device::class,
            'category' => Category::class,
            'product' => Product::class,
            'product_variant' => ProductVariant::class,
            'modifier_group' => ModifierGroup::class,
            'modifier' => Modifier::class,
            'exchange_rate' => ExchangeRate::class,
            'order' => Order::class,
            'order_item' => OrderItem::class,
            'payment' => Payment::class,
            'refund' => Refund::class,
            'shift' => Shift::class,
            'cash_movement' => CashMovement::class,
            'telegram_setting' => TelegramSetting::class,
            'dining_table' => DiningTable::class,
            'qr_code' => QrCode::class,
            'stock_level' => StockLevel::class,
            'stock_movement' => StockMovement::class,
            'plan' => Plan::class,
            'subscription' => Subscription::class,
            'subscription_invoice' => SubscriptionInvoice::class,
            'tax_document' => TaxDocument::class,
            'printer' => Printer::class,
            'supplier' => Supplier::class,
            'stock_item' => StockItem::class,
            'stock_item_level' => StockItemLevel::class,
            'stock_item_movement' => StockItemMovement::class,
            'stock_adjustment' => StockAdjustment::class,
            'purchase_order' => PurchaseOrder::class,
            'purchase_order_line' => PurchaseOrderLine::class,
            'recipe_line' => RecipeLine::class,
            'support_ticket' => SupportTicket::class,
        ]);

        Sanctum::usePersonalAccessTokenModel(PersonalAccessToken::class);

        $this->configureRateLimiting();
    }

    private function configureRateLimiting(): void
    {
        // Default limiter for /api (applied by throttleApi()). Keyed by the
        // authenticated device/user when present, otherwise by IP. Stricter
        // limiters for PIN login and payments are added with those endpoints.
        RateLimiter::for('api', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(120)->by(
                $user !== null ? $user::class.':'.$user->getAuthIdentifier() : 'ip:'.$request->ip(),
            );
        });

        // Pairing codes: brute-force protection per IP.
        RateLimiter::for('pairing', fn (Request $request): Limit => Limit::perMinute(10)->by('pair:'.$request->ip()));

        // Orders, payments, voids, refunds, sync (they may carry a manager PIN): per device.
        RateLimiter::for('payments', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(120)->by('payments:'.($user !== null ? $user->getAuthIdentifier() : $request->ip()));
        });

        // Payment provider webhooks: per IP, generous (providers retry in bursts).
        // Public QR menu: page views per IP; placing orders is limited in PlaceQrOrder.
        RateLimiter::for('qr-menu', fn (Request $request): Limit => Limit::perMinute(60)->by('qr-menu:'.$request->ip()));

        RateLimiter::for('webhooks', fn (Request $request): Limit => Limit::perMinute(600)->by('webhooks:'.$request->ip()));

        // PIN login: per device (PIN lockout per staff member is handled in LoginStaffWithPin).
        RateLimiter::for('pin', function (Request $request): Limit {
            $user = $request->user();

            return Limit::perMinute(20)->by('pin:'.($user !== null ? $user->getAuthIdentifier() : $request->ip()));
        });
    }
}
