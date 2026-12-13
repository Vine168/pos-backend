<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Tenants\Pages;

use App\Enums\Module;
use App\Filament\Admin\Resources\Tenants\TenantResource;
use Filament\Resources\Pages\EditRecord;

class EditTenant extends EditRecord
{
    protected static string $resource = TenantResource::class;

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeSave(array $data): array
    {
        /** @var list<string> $modules */
        $modules = $data['modules'] ?? [];
        $data['modules'] = array_values(array_unique([Module::Core->value, ...$modules]));

        return $data;
    }
}
