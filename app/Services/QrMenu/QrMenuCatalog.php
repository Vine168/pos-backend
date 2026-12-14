<?php

declare(strict_types=1);

namespace App\Services\QrMenu;

use App\Actions\Orders\LinePricer;
use App\Models\Branch;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Services\Money\ExchangeRate as Rate;
use App\Services\Money\KhrRounding;
use App\Services\Money\Money;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Storage;

/**
 * The public menu of a branch, as plain arrays in one language: active
 * products shown on the QR menu and available at the branch, with branch
 * prices, active variants and options. Riel amounts use today's rate and the
 * shop's rounding (what the order will be charged in riel).
 */
final readonly class QrMenuCatalog
{
    private Rate $rate;

    public function __construct(private Branch $branch, private string $locale)
    {
        $this->rate = Rate::of(LinePricer::rateAt(CarbonImmutable::now()->utc()));
    }

    public function rounding(): KhrRounding
    {
        return $this->branch->tenant->khrRounding();
    }

    public function khr(int $usdCents): int
    {
        return $this->rounding()->apply(Money::usdCentsToKhr($usdCents, $this->rate));
    }

    /**
     * @return list<array{id: int, name: string, products: list<array<string, mixed>>}>
     */
    public function categories(): array
    {
        $products = Product::query()
            ->where('active', true)
            ->where('show_on_qr_menu', true)
            ->whereDoesntHave('branchSettings', fn ($q) => $q->where('branch_id', $this->branch->id)->where('available', false))
            ->with([
                'category',
                'branchSettings' => fn ($q) => $q->where('branch_id', $this->branch->id),
                'variants' => fn ($q) => $q->where('active', true)->orderBy('sort'),
                'modifierGroups.modifiers' => fn ($q) => $q->where('active', true),
            ])
            ->orderBy('sort')
            ->orderBy('id')
            ->get()
            ->filter(fn (Product $p): bool => $p->category === null || $p->category->active);

        $categories = [];

        foreach ($products as $product) {
            $category = $product->category;
            $key = $category->id ?? 0;
            $categories[$key] ??= [
                'id' => $key,
                'name' => $category?->translate('name', $this->locale) ?? __('qr.other', locale: $this->locale),
                'sort' => $category->sort ?? PHP_INT_MAX,
                'products' => [],
            ];
            $categories[$key]['products'][] = $this->product($product);
        }

        uasort($categories, fn (array $a, array $b): int => [$a['sort'], $a['id']] <=> [$b['sort'], $b['id']]);

        return array_values(array_map(fn (array $c): array => ['id' => $c['id'], 'name' => $c['name'], 'products' => $c['products']], $categories));
    }

    /** @return array<string, mixed> */
    private function product(Product $product): array
    {
        $price = $product->branchSettings->first()->price_usd_cents_override ?? $product->price_usd_cents;

        return [
            'id' => $product->id,
            'name' => $product->translate('name', $this->locale),
            'description' => $product->translate('description', $this->locale),
            'image_url' => $product->image_path !== null ? Storage::disk('public')->url($product->image_path) : null,
            'price_usd_cents' => $price,
            'price_khr' => $this->khr($price),
            'variants' => $product->variants->map(fn (ProductVariant $v): array => [
                'id' => $v->id,
                'name' => $v->translate('name', $this->locale),
                'price_usd_cents' => Money::add($price, $v->price_delta_usd_cents),
                'price_khr' => $this->khr(Money::add($price, $v->price_delta_usd_cents)),
            ])->values()->all(),
            'groups' => $product->modifierGroups->sortBy('pivot.sort')
                ->filter(fn (ModifierGroup $g): bool => $g->modifiers->isNotEmpty())
                ->map(fn (ModifierGroup $g): array => [
                    'id' => $g->id,
                    'name' => $g->translate('name', $this->locale),
                    'min' => max($g->min_select, $g->required ? 1 : 0),
                    'max' => $g->max_select,
                    'modifiers' => $g->modifiers->map(fn (Modifier $m): array => [
                        'id' => $m->id,
                        'name' => $m->translate('name', $this->locale),
                        'price_usd_cents' => $m->price_usd_cents,
                        'default' => $m->is_default,
                    ])->values()->all(),
                ])->values()->all(),
        ];
    }
}
