<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\Module;
use App\Services\Billing\ModuleAddons;
use Illuminate\Database\Eloquent\Model;

/**
 * Admin-Plans: the monthly price of a module sold as an add-on to any plan
 * that doesn't include it. Inactive = no longer offered to new shops; shops
 * that have it keep it and pay the price.
 *
 * @property Module $module
 */
class ModulePrice extends Model
{
    protected $fillable = ['module', 'price_usd_cents', 'active'];

    protected function casts(): array
    {
        return [
            'module' => Module::class,
            'price_usd_cents' => 'integer',
            'active' => 'boolean',
        ];
    }

    protected static function booted(): void
    {
        static::saved(fn () => app(ModuleAddons::class)->flush());
        static::deleted(fn () => app(ModuleAddons::class)->flush());
    }
}
