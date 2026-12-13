<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Tenants\Pages;

use App\Actions\Tenants\CreateTenant as CreateTenantAction;
use App\Data\NewTenant;
use App\Enums\BusinessType;
use App\Enums\Module;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

class CreateTenant extends CreateRecord
{
    protected static string $resource = TenantResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        /** @var list<string> $modules */
        $modules = $data['modules'] ?? [];
        $type = $data['business_type'];

        return app(CreateTenantAction::class)->handle(new NewTenant(
            name: (string) $data['name'],
            slug: (string) $data['slug'],
            businessType: $type instanceof BusinessType ? $type : BusinessType::from((string) $type),
            modules: array_values(array_map(fn (string $m): Module => Module::from($m), $modules)),
            ownerName: (string) $data['owner_name'],
            ownerEmail: (string) $data['owner_email'],
            ownerPassword: (string) $data['owner_password'],
        ));
    }
}
