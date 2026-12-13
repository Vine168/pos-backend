<?php

declare(strict_types=1);

namespace App\Data;

use App\Models\Staff;
use App\Models\StaffSession;

final readonly class StaffLogin
{
    public function __construct(
        public Staff $staff,
        public StaffSession $session,
        public string $plainTextToken,
    ) {}
}
