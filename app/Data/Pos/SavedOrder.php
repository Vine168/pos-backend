<?php

declare(strict_types=1);

namespace App\Data\Pos;

use App\Models\Order;

final readonly class SavedOrder
{
    public function __construct(public Order $order, public bool $created) {}
}
