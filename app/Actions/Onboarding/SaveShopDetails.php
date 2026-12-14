<?php

declare(strict_types=1);

namespace App\Actions\Onboarding;

use App\Models\Branch;
use App\Models\Tenant;
use App\Services\Onboarding\SetupWizard;
use App\Services\Tenancy\TenantContext;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Wizard step 2: shop names, first branch, contact details and VAT status.
 *
 * @phpstan-type ShopDetails array{name: string, name_km: ?string, branch_name: string, phone: ?string, address: ?string, province: ?string, vat_registered: bool}
 */
final readonly class SaveShopDetails
{
    public function __construct(private TenantContext $tenancy) {}

    /** @param  ShopDetails  $data */
    public function handle(Tenant $tenant, array $data, ?UploadedFile $logo = null): void
    {
        DB::transaction(function () use ($tenant, $data, $logo): void {
            $changes = [
                'name' => $data['name'],
                'name_km' => $data['name_km'],
                'vat_registered' => $data['vat_registered'],
            ];

            // The sign-up slug is random: give the shop a readable one once it has a name.
            $slug = Str::slug($data['name']);
            if (str_starts_with($tenant->slug, 'shop-') && $slug !== ''
                && ! Tenant::query()->where('slug', $slug)->whereKeyNot($tenant->id)->exists()) {
                $changes['slug'] = $slug;
            }

            if ($logo !== null) {
                $path = $logo->storePubliclyAs('logos', $tenant->id.'-'.Str::lower(Str::random(8)).'.'.$logo->extension(), 'public');
                if ($tenant->logo_path !== null) {
                    Storage::disk('public')->delete($tenant->logo_path);
                }
                $changes['logo_path'] = $path;
            }

            $tenant->update($changes);

            $this->tenancy->run($tenant->id, function () use ($data): void {
                $branch = Branch::query()->oldest('id')->firstOrFail();
                $branch->update([
                    'name' => $data['branch_name'],
                    'phone' => $data['phone'],
                    'address' => $data['address'],
                    'province' => $data['province'],
                ]);
            });

            SetupWizard::complete($tenant, 'shop');
        });
    }
}
