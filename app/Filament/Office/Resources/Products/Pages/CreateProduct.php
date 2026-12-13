<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Products\Pages;

use App\Filament\Office\Resources\Products\ProductResource;
use Filament\Resources\Pages\CreateRecord;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;
}
