<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\PurchaseOrders\Pages;

use App\Filament\Office\Resources\PurchaseOrders\PurchaseOrderResource;
use App\Filament\Support\InventorySection;
use Filament\Actions\Action;
use Filament\Resources\Pages\ListRecords;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

class ListPurchaseOrders extends ListRecords
{
    use InventorySection;

    protected static string $resource = PurchaseOrderResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        return $this->branch()?->name;
    }

    protected function getHeaderActions(): array
    {
        return array_values(array_filter([
            $this->branchAction(),
            Action::make('create')->label(__('inventory.po.new'))->icon(Heroicon::Plus)
                ->url(PurchaseOrderResource::getUrl('create', ['branch' => $this->branchId()])),
        ]));
    }
}
