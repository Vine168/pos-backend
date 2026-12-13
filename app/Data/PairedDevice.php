<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Device;

final readonly class PairedDevice
{
    public function __construct(
        public Device $device,
        public string $plainTextToken,
    ) {}
}
