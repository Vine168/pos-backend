<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\TaxDocuments\Pages;

use App\Filament\Office\Resources\TaxDocuments\TaxDocumentResource;
use Filament\Resources\Pages\ListRecords;

class ListTaxDocuments extends ListRecords
{
    protected static string $resource = TaxDocumentResource::class;
}
