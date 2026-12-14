<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\SubscriptionInvoices\Pages;

use App\Filament\Admin\Resources\SubscriptionInvoices\SubscriptionInvoiceResource;
use Filament\Resources\Pages\ListRecords;

class ListSubscriptionInvoices extends ListRecords
{
    protected static string $resource = SubscriptionInvoiceResource::class;
}
