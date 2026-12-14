<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Products\Pages;

use App\Filament\Office\Resources\Products\ProductForm;
use App\Filament\Office\Resources\Products\ProductResource;
use App\Models\Product;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;

/** BO-Product-Edit for a new item. */
class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;

    public static bool $formActionsAreSticky = true;

    protected static bool $canCreateAnother = false;

    protected function handleRecordCreation(array $data): Model
    {
        return ProductForm::save(new Product, $data);
    }
}
