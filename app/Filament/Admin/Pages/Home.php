<?php

declare(strict_types=1);

namespace App\Filament\Admin\Pages;

use App\Filament\Admin\Resources\Tenants\TenantResource;
use Filament\Pages\Dashboard;

/** The admin starts on Clients (the board has no dashboard). */
class Home extends Dashboard
{
    protected static bool $shouldRegisterNavigation = false;

    public function mount(): void
    {
        $this->redirect(TenantResource::getUrl());
    }
}
