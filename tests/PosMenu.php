<?php

declare(strict_types=1);

namespace Tests;

use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductVariant;

final readonly class PosMenu
{
    public function __construct(
        public Product $latte,
        public ProductVariant $large,
        public ModifierGroup $toppings,
        public Modifier $pearl,
        public Modifier $jelly,
        public Product $croissant,
    ) {}
}
