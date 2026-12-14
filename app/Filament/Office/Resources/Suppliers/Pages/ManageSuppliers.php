<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Suppliers\Pages;

use App\Filament\Office\Resources\Suppliers\SupplierResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ManageSuppliers extends ManageRecords
{
    protected static string $resource = SupplierResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('office.nav.stock');
    }

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label(__('inventory.suppliers.add'))->icon(Heroicon::Plus)];
    }
}
