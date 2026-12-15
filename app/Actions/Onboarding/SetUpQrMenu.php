<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Enums\Module;
use App\Enums\QrAcceptMode;
use App\Enums\QrPayMode;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\QrCode;
use App\Models\Tenant;
use App\Services\Onboarding\SetupWizard;
use App\Services\Tenancy\TenantContext;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Wizard step 7: switches QR menu ordering on at the first branch, with numbered
 * table codes (dining tables too in a restaurant) and optionally a counter code.
 */
final readonly class SetUpQrMenu
{
    public const int MAX_TABLES = 50;

    public function __construct(private TenantContext $tenancy) {}

    public function handle(Tenant $tenant, QrPayMode $payMode, QrAcceptMode $acceptMode, int $tables, bool $counter): void
    {
        if (! SetupWizard::planAllows($tenant, Module::QrMenu)) {
            throw new InvalidArgumentException('plan');
        }
        if ($payMode === QrPayMode::Now) {
            // Paying on the QR page needs the real KHQR gateway.
            throw new InvalidArgumentException('pay_now');
        }

        DB::transaction(fn () => $this->tenancy->run($tenant->id, function () use ($tenant, $payMode, $acceptMode, $tables, $counter): void {
            $tenant->update([
                'modules' => array_values(array_unique([...$tenant->modules, Module::QrMenu->value])),
                'qr_settings' => ['pay_mode' => $payMode->value, 'accept_mode' => $acceptMode->value],
            ]);

            $branch = Branch::query()->oldest('id')->firstOrFail();
            $restaurant = $tenant->hasModule(Module::Restaurant);
            $label = __('onboarding.qr.table_label', [], $tenant->locale);

            if (! QrCode::query()->where('branch_id', $branch->id)->exists()) {
                for ($n = 1; $n <= min($tables, self::MAX_TABLES); $n++) {
                    $name = "{$label} {$n}";
                    $table = $restaurant
                        ? DiningTable::query()->firstOrCreate(['branch_id' => $branch->id, 'name' => $name], ['sort' => $n])
                        : null;
                    QrCode::query()->create(['branch_id' => $branch->id, 'kind' => QrCode::KIND_TABLE, 'table_id' => $table?->id, 'label' => $name]);
                }
                if ($counter) {
                    QrCode::query()->create(['branch_id' => $branch->id, 'kind' => QrCode::KIND_COUNTER, 'label' => __('onboarding.qr.counter_label', [], $tenant->locale)]);
                }
            }

            SetupWizard::complete($tenant, 'qr');
        }));
    }
}
