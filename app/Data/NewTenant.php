<?php

declare(strict_types=1);

namespace App\Data;

use App\Enums\BusinessType;
use App\Enums\Module;

final readonly class NewTenant
{
    /**
     * @param  list<Module>  $modules
     */
    public function __construct(
        public string $name,
        public string $slug,
        public BusinessType $businessType,
        public array $modules,
        public string $ownerName,
        public string $ownerEmail,
        public string $ownerPassword,
        public string $branchName = 'Main',
        public ?int $usdToKhr = null,
    ) {}
}
