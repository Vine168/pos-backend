<?php

declare(strict_types=1);

namespace App\Data\Pos;

use App\Models\Payment;

final readonly class SavedPayment
{
    public function __construct(public Payment $payment, public bool $created) {}
}
