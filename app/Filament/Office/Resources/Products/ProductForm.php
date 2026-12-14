<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Products;

use App\Enums\Module;
use App\Filament\Office\Resources\StockItems\StockItemResource;
use App\Filament\Support\Fields;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Modifier;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\RecipeLine;
use App\Models\StockItem;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Money\KhrRounding;
use App\Services\Money\Money;
use App\Services\Money\MoneyFormatter;
use App\Services\Tenancy\TenantContext;
use App\Services\Time\BusinessDay;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\HtmlString;

/**
 * BO-Product-Edit: details, sizes at their full price with cost and margin,
 * modifier groups in POS order, the recipe per size, branches, the switches
 * for the POS, and saving all of it in one go.
 *
 * Sizes are stored as before (product price + a delta per size): the
 * cheapest size becomes the product price, the others add the difference.
 */
final class ProductForm
{
    /** Form keys saved by save() rather than as product columns. */
    private const array EXTRAS = ['sizes', 'modifier_groups', 'recipe', 'branches', 'sold_out_today'];

    /** @var Collection<int, StockItem>|null */
    private static ?Collection $stockItems = null;

    public static function configure(Schema $schema): Schema
    {
        return $schema->components([
            Grid::make(1)->columnSpan(['default' => 3, 'lg' => 2])->schema([
                self::details(),
                self::sizes(),
                self::modifiers(),
                self::recipe(),
            ]),
            Grid::make(1)->columnSpan(['default' => 3, 'lg' => 1])->schema([
                self::branches(),
                self::pos(),
            ]),
        ])->columns(3);
    }

    private static function details(): Section
    {
        return Section::make(__('products.edit.details'))->description(__('products.edit.details_note'))->schema([
            FileUpload::make('image_path')->label(__('products.edit.photo'))
                ->helperText(__('products.edit.photo_note'))
                ->image()->imageEditor()->imageCropAspectRatio('1:1')
                ->disk('public')->maxSize(2048)
                ->directory(fn (): string => 'products/'.app(TenantContext::class)->idOrFail()),
            Grid::make(2)->schema([
                TextInput::make('name.en')->label(__('products.edit.name_en'))->required()->maxLength(255),
                TextInput::make('name.km')->label(__('products.edit.name_km'))->maxLength(255),
            ]),
            TextInput::make('name.zh')->label(__('products.edit.name_zh'))->helperText(__('products.edit.name_zh_note'))->maxLength(255),
            Grid::make(2)->schema([
                Select::make('category_id')->label(Fields::label('category'))
                    ->options(fn (): array => Category::query()->orderBy('sort')->get()->mapWithKeys(fn (Category $c): array => [$c->id => (string) $c->translate('name')])->all())
                    ->searchable(),
                TextInput::make('barcode')->label(__('products.edit.barcode'))->helperText(__('products.edit.barcode_note'))->maxLength(64),
            ]),
            Fields::translatable('description', required: false, textarea: true),
            TextInput::make('sku')->label(Fields::label('sku'))->maxLength(64),
        ])->columns(1);
    }

    private static function sizes(): Section
    {
        $noSizes = fn (Get $get): bool => ($get('sizes') ?? []) === [];

        return Section::make(__('products.edit.sizes'))->description(__('products.edit.sizes_note'))->schema([
            Grid::make(3)->visible($noSizes)->schema([
                Fields::usd('price_usd_cents')->label(__('products.price'))->live(onBlur: true),
                Fields::khr('price_khr'),
                Text::make(fn (Get $get): string => self::costLabel(self::recipeCost($get('recipe') ?? [], null), Money::parseUsd((string) $get('price_usd_cents'))))
                    ->color('gray'),
            ]),
            Repeater::make('sizes')->hiddenLabel()
                ->table([
                    TableColumn::make(__('products.edit.size')),
                    TableColumn::make(__('products.edit.size_km')),
                    TableColumn::make(__('products.price'))->width('130px'),
                    TableColumn::make(__('products.edit.riel'))->width('100px'),
                    TableColumn::make(__('products.edit.cost_margin'))->width('130px'),
                ])
                ->schema([
                    Hidden::make('id'),
                    TextInput::make('name_en')->required()->maxLength(64),
                    TextInput::make('name_km')->maxLength(64),
                    TextInput::make('price')->prefix('$')->required()->numeric()->minValue(0)->live(onBlur: true),
                    Text::make(fn (Get $get): string => self::riel(Money::parseUsd((string) $get('price'))))->color('gray'),
                    Text::make(fn (Get $get): string => self::costLabel(self::recipeCost($get('../../recipe') ?? [], filled($get('id')) ? (int) $get('id') : null), Money::parseUsd((string) $get('price'))))
                        ->color('gray'),
                ])
                ->defaultItems(0)
                ->live()
                ->addActionLabel(__('products.edit.add_size')),
        ]);
    }

    private static function modifiers(): Section
    {
        return Section::make(__('office.resources.modifier_group.plural'))->description(__('products.edit.modifiers_note'))->schema([
            Repeater::make('modifier_groups')->hiddenLabel()
                ->simple(Select::make('id')
                    ->options(fn (): array => ModifierGroup::query()->orderBy('sort')->get()->mapWithKeys(fn (ModifierGroup $g): array => [$g->id => (string) $g->translate('name')])->all())
                    ->required()->distinct()->live()
                    ->helperText(fn (?string $state): ?string => $state === null ? null : self::groupSummary((int) $state)))
                ->defaultItems(0)
                ->addActionLabel(__('products.edit.attach_group')),
        ]);
    }

    private static function recipe(): Section
    {
        return Section::make(__('products.edit.recipe'))->description(__('products.edit.recipe_note'))->schema([
            Text::make(fn (): HtmlString => new HtmlString(e(__('products.edit.no_stock_items')).' <a class="fi-link" href="'.e(StockItemResource::getUrl()).'">'.e(__('office.nav.stock')).'</a>'))
                ->visible(fn (): bool => self::stockItems()->isEmpty()),
            Repeater::make('recipe')->hiddenLabel()
                ->table([
                    TableColumn::make(__('products.edit.size'))->width('22%'),
                    TableColumn::make(__('products.edit.ingredient')),
                    TableColumn::make(__('products.edit.amount'))->width('150px'),
                    TableColumn::make(__('products.edit.cost'))->width('90px'),
                ])
                ->schema([
                    Select::make('variant_id')
                        ->options(fn (Get $get): array => ['all' => __('products.edit.every_size')] + collect((array) ($get('../../sizes') ?? []))
                            ->filter(fn (array $s): bool => filled($s['id'] ?? null))
                            ->mapWithKeys(fn (array $s): array => [(string) $s['id'] => (string) ($s['name_en'] ?? '')])
                            ->all())
                        ->default('all')->selectablePlaceholder(false)->live(),
                    Select::make('stock_item_id')
                        ->options(fn (): array => self::stockItems()->mapWithKeys(fn (StockItem $i): array => [$i->id => (string) $i->translate('name')])->all())
                        ->required()->searchable()->live(),
                    TextInput::make('qty')->integer()->minValue(1)->required()->live(onBlur: true)
                        ->suffix(fn (Get $get): ?string => self::stockItems()->get((int) $get('stock_item_id'))?->unit->baseUnit()),
                    Text::make(fn (Get $get): string => ($item = self::stockItems()->get((int) $get('stock_item_id'))) !== null && is_numeric($get('qty'))
                        ? MoneyFormatter::usd($item->cost((int) $get('qty')))
                        : '—')->color('gray'),
                ])
                ->defaultItems(0)
                ->live()
                ->addActionLabel(__('products.edit.add_ingredient')),
            Text::make(fn (Get $get): string => self::costSummary($get('recipe') ?? [], $get('sizes') ?? []))->weight('semibold'),
        ]);
    }

    private static function branches(): Section
    {
        return Section::make(__('products.branches'))->description(__('products.edit.branches_note'))->schema(fn (): array => Branch::query()->orderBy('id')->get()
            ->map(fn (Branch $b): Grid => Grid::make(1)->schema([
                Toggle::make("branches.{$b->id}.available")->label($b->name)->default(true)
                    ->helperText(fn (Get $get): string => self::branchPrices($get, $b->id)),
                TextInput::make("branches.{$b->id}.price")->label(__('products.edit.branch_price'))
                    ->prefix('$')->numeric()->minValue(0)->live(onBlur: true)
                    ->placeholder(fn (Get $get): string => self::basePrice($get) === null ? '' : Money::centsToDecimalString((int) self::basePrice($get))),
            ]))->all());
    }

    private static function pos(): Section
    {
        return Section::make(__('products.edit.on_pos'))->schema([
            Toggle::make('active')->label(__('products.edit.available'))->default(true),
            Toggle::make('sold_out_today')->label(__('products.edit.sold_out_today'))->helperText(__('products.edit.sold_out_note')),
            Toggle::make('send_to_kitchen')->label(__('products.edit.send_to_kitchen'))->default(true),
            Toggle::make('show_on_customer_display')->label(__('products.edit.customer_display'))->default(true),
            Toggle::make('show_on_qr_menu')->label(__('products.edit.qr_menu'))->helperText(__('products.edit.qr_menu_note'))->default(true),
            Toggle::make('track_stock')->label(Fields::label('track_stock'))
                ->visible(fn (): bool => auth()->user() instanceof User && auth()->user()->tenant?->hasModule(Module::Retail) === true),
        ]);
    }

    /**
     * Form state for an item: sizes at their full price, groups in order,
     * the recipe, and each branch's switch and price.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function fill(Product $product, array $data): array
    {
        $product->loadMissing(['variants', 'modifierGroups', 'branchSettings', 'recipeLines']);

        $data['sizes'] = $product->variants->map(fn (ProductVariant $v): array => [
            'id' => $v->id,
            'name_en' => $v->translate('name', 'en'),
            'name_km' => is_array($v->name) ? ($v->name['km'] ?? null) : null,
            'price' => Money::centsToDecimalString($product->price_usd_cents + $v->price_delta_usd_cents),
        ])->all();

        $data['modifier_groups'] = $product->modifierGroups->sortBy(fn (ModifierGroup $g): int => (int) $g->getRelationValue('pivot')?->getAttribute('sort'))
            ->map(fn (ModifierGroup $g): string => (string) $g->id)->values()->all();

        $data['recipe'] = $product->recipeLines->sortBy('sort')->map(fn (RecipeLine $l): array => [
            'variant_id' => $l->variant_id === null ? 'all' : (string) $l->variant_id,
            'stock_item_id' => (string) $l->stock_item_id,
            'qty' => $l->qty,
        ])->values()->all();

        $settings = $product->branchSettings->keyBy('branch_id');
        $data['branches'] = Branch::query()->pluck('id')->mapWithKeys(fn (int $id): array => [$id => [
            'available' => $settings->get($id)->available ?? true,
            'price' => ($p = $settings->get($id)?->price_usd_cents_override) === null ? null : Money::centsToDecimalString($p),
        ]])->all();

        $data['sold_out_today'] = $product->branchSettings->contains(fn (BranchProduct $s): bool => $s->sold_out);

        return $data;
    }

    /** @param array<string, mixed> $data */
    public static function save(Product $product, array $data): Product
    {
        return DB::transaction(function () use ($product, $data): Product {
            $extras = Arr::only($data, self::EXTRAS);
            $sizes = array_values($extras['sizes'] ?? []);
            $fields = Arr::except($data, self::EXTRAS);
            $fields['name'] = array_filter((array) ($fields['name'] ?? []), fn (mixed $v): bool => is_string($v) && $v !== '');
            $creating = ! $product->exists;

            $prices = array_map(fn (array $s): int => Money::parseUsd((string) $s['price']) ?? 0, $sizes);
            if ($prices !== []) {
                $base = min($prices);
                if ($base !== $product->price_usd_cents) {
                    $fields['price_khr'] = null; // a fixed riel price no longer matches
                }
                $fields['price_usd_cents'] = $base;
            }

            $product->fill($fields);
            $product->save();

            // Sizes: keep, update, add, remove.
            $keep = [];
            foreach ($sizes as $i => $size) {
                $name = array_filter(['en' => $size['name_en'] ?? null, 'km' => $size['name_km'] ?? null], fn (mixed $v): bool => is_string($v) && $v !== '');
                $values = ['name' => $name, 'price_delta_usd_cents' => $prices[$i] - $product->price_usd_cents, 'sort' => $i];
                $variant = filled($size['id'] ?? null) ? $product->variants()->whereKey((int) $size['id'])->first() : null;
                if ($variant instanceof ProductVariant) {
                    if ($variant->price_delta_usd_cents !== $values['price_delta_usd_cents']) {
                        $values['price_delta_khr'] = null;
                    }
                    $variant->update($values);
                } else {
                    $variant = $product->variants()->create($values);
                }
                $keep[] = $variant->id;
            }
            $product->variants()->whereKeyNot($keep)->get()->each->delete();

            // Modifier groups in the order shown.
            $groups = [];
            foreach (array_values($extras['modifier_groups'] ?? []) as $i => $row) {
                $id = (int) (is_array($row) ? ($row['id'] ?? 0) : $row);
                if ($id > 0) {
                    $groups[$id] = ['sort' => $i];
                }
            }
            $product->modifierGroups()->sync($groups);

            // Recipe: replaced as a whole; a line for a size of another item is dropped.
            $product->recipeLines()->delete();
            foreach (array_values($extras['recipe'] ?? []) as $i => $line) {
                $variantId = ($line['variant_id'] ?? 'all') === 'all' ? null : (int) $line['variant_id'];
                if (($variantId !== null && ! in_array($variantId, $keep, true)) || ! StockItem::query()->whereKey((int) $line['stock_item_id'])->exists()) {
                    continue;
                }
                $product->recipeLines()->create(['variant_id' => $variantId, 'stock_item_id' => (int) $line['stock_item_id'], 'qty' => max(1, (int) $line['qty']), 'sort' => $i]);
            }

            self::saveBranches($product, (array) ($extras['branches'] ?? []), (bool) ($extras['sold_out_today'] ?? false));

            $user = auth()->user();
            app(AuditLogger::class)->log($creating ? 'product.created' : 'product.updated', $product, $user instanceof User ? $user : null);

            return $product->refresh();
        });
    }

    /** @param array<int|string, array{available?: mixed, price?: mixed}> $branches */
    private static function saveBranches(Product $product, array $branches, bool $soldOut): void
    {
        $settings = $product->branchSettings()->get()->keyBy('branch_id');

        foreach (Branch::query()->get() as $branch) {
            $row = $branches[$branch->id] ?? [];
            $available = (bool) ($row['available'] ?? true);
            $price = filled($row['price'] ?? null) ? Money::parseUsd((string) $row['price']) : null;
            $setting = $settings->get($branch->id);

            if ($available && $price === null && ! $soldOut) {
                $setting?->delete();

                continue;
            }

            $setting ??= new BranchProduct(['branch_id' => $branch->id, 'product_id' => $product->id]);
            if ($price !== $setting->price_usd_cents_override) {
                $setting->price_khr_override = null;
            }
            $setting->available = $available;
            $setting->price_usd_cents_override = $price;

            if ($soldOut && ! $setting->sold_out) {
                $cutoff = $branch->business_day_cutoff ?? '04:00';
                $tz = $branch->effectiveTimezone();
                $setting->sold_out = true;
                $setting->sold_out_until = Date::instance(BusinessDay::window(BusinessDay::for(Date::now(), $tz, $cutoff)->toDateString(), $tz, $cutoff)[1]);
            } elseif (! $soldOut) {
                $setting->sold_out = false;
                $setting->sold_out_until = null;
            }

            $setting->save();
        }
    }

    /** @return Collection<int, StockItem> */
    private static function stockItems(): Collection
    {
        return self::$stockItems ??= StockItem::query()->where('active', true)->orderBy('sort')->get()->keyBy('id');
    }

    /** Forget the cached stock items (between tests and requests). */
    public static function flush(): void
    {
        self::$stockItems = null;
    }

    /**
     * Recipe cost of one sold at a size: its own lines, else the lines for every size.
     *
     * @param  array<array-key, array{variant_id?: mixed, stock_item_id?: mixed, qty?: mixed}>  $recipe
     */
    public static function recipeCost(array $recipe, ?int $variantId): ?int
    {
        $lines = collect($recipe)->filter(fn (array $l): bool => filled($l['stock_item_id'] ?? null) && is_numeric($l['qty'] ?? null));
        $own = $variantId === null ? collect() : $lines->filter(fn (array $l): bool => (string) ($l['variant_id'] ?? '') === (string) $variantId);
        $use = $own->isNotEmpty() ? $own : $lines->filter(fn (array $l): bool => ($l['variant_id'] ?? 'all') === 'all');

        if ($use->isEmpty()) {
            return null;
        }

        return (int) $use->sum(fn (array $l): int => self::stockItems()->get((int) $l['stock_item_id'])?->cost((int) $l['qty']) ?? 0);
    }

    /** "$0.68 · 70%", or "—" without a recipe. */
    public static function costLabel(?int $cost, ?int $price): string
    {
        if ($cost === null) {
            return '—';
        }

        if ($price === null || $price <= 0) {
            return MoneyFormatter::usd($cost);
        }

        return MoneyFormatter::usd($cost).' · '.(int) round(($price - $cost) / $price * 100).'%';
    }

    /**
     * @param  array<array-key, array<string, mixed>>  $recipe
     * @param  array<array-key, array<string, mixed>>  $sizes
     */
    private static function costSummary(array $recipe, array $sizes): string
    {
        if ($sizes === []) {
            $cost = self::recipeCost($recipe, null);

            return $cost === null ? '' : __('products.edit.cost_each', ['cost' => MoneyFormatter::usd($cost)]);
        }

        $parts = collect($sizes)->map(function (array $s) use ($recipe): ?string {
            $cost = self::recipeCost($recipe, filled($s['id'] ?? null) ? (int) $s['id'] : null);

            return $cost === null ? null : ($s['name_en'] ?? '').' '.MoneyFormatter::usd($cost);
        })->filter();

        return $parts->isEmpty() ? '' : __('products.edit.cost_each', ['cost' => $parts->join(' · ')]);
    }

    private static function riel(?int $usdCents): string
    {
        $rate = ExchangeRate::current();

        if ($usdCents === null || $rate === null) {
            return '—';
        }

        $user = auth()->user();
        $rounding = $user instanceof User && $user->tenant !== null ? $user->tenant->khrRounding() : KhrRounding::default();

        return MoneyFormatter::khr($rounding->apply(Money::usdCentsToKhr($usdCents, $rate->toRate())));
    }

    private static function basePrice(Get $get): ?int
    {
        $sizes = $get('sizes') ?? [];

        if ($sizes !== []) {
            $prices = array_filter(array_map(fn (array $s): ?int => Money::parseUsd((string) ($s['price'] ?? '')), $sizes), fn (?int $p): bool => $p !== null);

            return $prices === [] ? null : min($prices);
        }

        return Money::parseUsd((string) $get('price_usd_cents'));
    }

    /** "$2.25 / $2.75" at the branch: its own price for the cheapest size, the others add their difference. */
    private static function branchPrices(Get $get, int $branchId): string
    {
        $base = self::basePrice($get);
        $override = Money::parseUsd((string) $get("branches.{$branchId}.price"));
        $sizes = $get('sizes') ?? [];

        if ($base === null) {
            return '';
        }

        $at = $override ?? $base;
        $prices = $sizes === []
            ? [$at]
            : array_map(fn (array $s): int => $at + ((Money::parseUsd((string) ($s['price'] ?? '')) ?? $base) - $base), $sizes);

        $text = implode(' / ', array_map(fn (int $p): string => MoneyFormatter::usd($p), $prices));

        return $override === null ? $text : $text.' · '.__('products.edit.price_override');
    }

    /** "0 · 25 · 50 · 70 · 100% · Required · up to 3". */
    private static function groupSummary(int $groupId): ?string
    {
        $group = ModifierGroup::query()->with('modifiers')->find($groupId);

        if (! $group instanceof ModifierGroup) {
            return null;
        }

        return collect([
            $group->modifiers->take(6)->map(fn (Modifier $m): string => (string) $m->translate('name'))->join(', '),
            $group->required ? __('products.edit.required') : __('products.edit.optional'),
            $group->max_select > 1 ? __('products.edit.up_to', ['n' => $group->max_select]) : null,
        ])->filter()->join(' · ');
    }
}
