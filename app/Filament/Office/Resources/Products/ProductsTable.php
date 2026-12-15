<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Products;

use App\Filament\Support\Fields;
use App\Filament\Support\OfficeBranch;
use App\Models\Branch;
use App\Models\BranchProduct;
use App\Models\Category;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Money\KhrRounding;
use App\Services\Money\Money;
use App\Services\Money\MoneyFormatter;
use Filament\Actions\BulkAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Facades\DB;

/**
 * The item list of BO-Products: names in both languages, sizes, price in
 * dollars and riel, modifier groups, where it is on sale, and its status.
 */
final class ProductsTable
{
    public const string ON_SALE = 'on_sale';

    public const string SOLD_OUT = 'sold_out';

    public const string HIDDEN = 'hidden';

    public const string DELETED = 'deleted';

    public static function configure(Table $table): Table
    {
        $rate = ExchangeRate::current();
        $user = auth()->user();
        $rounding = $user instanceof User && $user->tenant !== null ? $user->tenant->khrRounding() : KhrRounding::default();
        $branches = Branch::query()->orderBy('name')->get(['id', 'name']);

        return $table
            ->defaultSort('sort')
            ->searchPlaceholder(__('products.search'))
            ->columns([
                ImageColumn::make('image_path')->label('')->disk('public')->square()->size(40)
                    ->defaultImageUrl(null)->extraImgAttributes(['class' => 'pos-thumb']),
                TextColumn::make('name')->label(__('products.item'))
                    ->state(fn (Product $record): string => (string) ($record->translate('name', 'en') ?? $record->translate('name')))
                    ->description(fn (Product $record): ?string => self::otherName($record))
                    ->weight('semibold')
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query->where(fn (Builder $q) => $q
                        ->whereRaw("name->>'en' ilike ?", ['%'.$search.'%'])
                        ->orWhereRaw("name->>'km' ilike ?", ['%'.$search.'%'])
                        ->orWhere('barcode', $search)
                        ->orWhere('sku', $search)
                        ->orWhereHas('variants', fn (Builder $v) => $v->where('barcode', $search)))),
                TextColumn::make('category.name')->label(Fields::label('category'))
                    ->state(fn (Product $record): ?string => $record->category?->translate('name'))
                    ->placeholder('—')
                    ->visibleFrom('sm'),
                TextColumn::make('sizes')->label(__('products.sizes'))
                    ->state(fn (Product $record): string => $record->variants->isEmpty()
                        ? '—'
                        : $record->variants->map(fn ($v): string => (string) $v->translate('name'))->join(' · '))
                    ->visibleFrom('sm'),
                TextColumn::make('price_usd_cents')->label(__('products.price'))
                    ->formatStateUsing(fn (int $state): string => MoneyFormatter::usd($state))
                    ->description(fn (Product $record): ?string => self::riel($record, $rate, $rounding))
                    ->alignEnd()->weight('semibold')->sortable(),
                TextColumn::make('modifiers')->label(Fields::label('modifier_groups'))
                    ->state(fn (Product $record): string => $record->modifierGroups->isEmpty()
                        ? '—'
                        : $record->modifierGroups->map(fn ($g): string => (string) $g->translate('name'))->join(', '))
                    ->wrap()
                    ->visibleFrom('sm'),
                TextColumn::make('branches')->label(__('products.branches'))
                    ->state(fn (Product $record): array => $branches->map(fn (Branch $b): string => (self::onSaleIn($record, $b->id) ? '1:' : '0:').$b->shortName())->all())
                    ->formatStateUsing(fn (string $state): string => substr($state, 2))
                    ->badge()
                    ->color(fn (string $state): string => str_starts_with($state, '1:') ? 'success' : 'gray')
                    ->icon(fn (string $state): Heroicon => str_starts_with($state, '1:') ? Heroicon::Check : Heroicon::XMark)
                    ->listWithLineBreaks()
                    ->visible($branches->count() > 1),
                TextColumn::make('status')->label(__('products.status'))
                    ->state(fn (Product $record): string => self::status($record))
                    ->formatStateUsing(fn (string $state): string => __('products.statuses.'.$state))
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        self::ON_SALE => 'success',
                        self::SOLD_OUT => 'warning',
                        self::DELETED => 'danger',
                        default => 'gray',
                    })
                    ->icon(fn (string $state): Heroicon => match ($state) {
                        self::ON_SALE => Heroicon::OutlinedCheckCircle,
                        self::SOLD_OUT => Heroicon::OutlinedClock,
                        self::DELETED => Heroicon::OutlinedTrash,
                        default => Heroicon::XMark,
                    }),
            ])
            ->filters([
                SelectFilter::make('category_id')->label(Fields::label('category'))
                    ->options(fn (): array => ProductResource::categoryOptions())
                    ->placeholder(__('products.all')),
                SelectFilter::make('branch')->label(__('products.branch'))
                    ->options(fn (): array => $branches->pluck('name', 'id')->all())
                    ->placeholder(__('products.all'))
                    ->query(fn (Builder $query, array $data): Builder => filled($data['value'] ?? null)
                        ? self::whereOnSaleIn($query, (int) $data['value'])
                        : $query),
                SelectFilter::make('status')->label(__('products.status'))
                    ->options([
                        self::ON_SALE => __('products.statuses.on_sale'),
                        self::SOLD_OUT => __('products.statuses.sold_out'),
                        self::HIDDEN => __('products.statuses.hidden'),
                        self::DELETED => __('products.statuses.deleted'),
                    ])
                    ->placeholder(__('products.all'))
                    ->query(fn (Builder $query, array $data): Builder => match ($data['value'] ?? null) {
                        self::HIDDEN => $query->where('active', false),
                        self::DELETED => $query->withoutGlobalScope(SoftDeletingScope::class)->whereNotNull('products.deleted_at'),
                        self::SOLD_OUT => $query->where('active', true)->whereHas('branchSettings', fn (Builder $q) => self::scopeBranch($q)->where('sold_out', true)),
                        self::ON_SALE => $query->where('active', true)->whereDoesntHave('branchSettings', fn (Builder $q) => self::scopeBranch($q)->where('sold_out', true)),
                        default => $query,
                    }),
            ], layout: FiltersLayout::AboveContent)
            ->filtersFormColumns(3)
            ->deferFilters(false)
            ->recordActions([EditAction::make(), DeleteAction::make(), RestoreAction::make()])
            ->toolbarActions([
                BulkAction::make('mark_available')->label(__('products.bulk.available'))->color('gray')
                    ->icon(Heroicon::OutlinedCheckCircle)
                    ->action(fn (Collection $records) => self::markAvailable($records))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('change_price')->label(__('products.bulk.price'))->color('gray')
                    ->icon(Heroicon::OutlinedCurrencyDollar)
                    ->schema([
                        Fields::usd('price_usd_cents')->label(__('products.bulk.new_price'))
                            ->helperText(__('products.bulk.price_help')),
                    ])
                    ->action(fn (Collection $records, array $data) => self::changePrice($records, (int) $data['price_usd_cents']))
                    ->deselectRecordsAfterCompletion(),
                BulkAction::make('move_category')->label(__('products.bulk.move'))->color('gray')
                    ->icon(Heroicon::OutlinedFolderArrowDown)
                    ->schema([
                        Select::make('category_id')->label(Fields::label('category'))
                            ->options(fn (): array => ProductResource::categoryOptions())->required(),
                    ])
                    ->action(function (Collection $records, array $data): void {
                        $category = Category::query()->findOrFail($data['category_id']);
                        foreach ($records as $product) {
                            $product->update(['category_id' => $category->id]);
                        }
                    })
                    ->deselectRecordsAfterCompletion(),
                DeleteBulkAction::make(),
            ]);
    }

    public static function status(Product $product): string
    {
        if ($product->trashed()) {
            return self::DELETED;
        }

        if (! $product->active) {
            return self::HIDDEN;
        }

        $branchId = OfficeBranch::id();
        $soldOut = $product->branchSettings->filter(fn (BranchProduct $s): bool => $s->sold_out && ($branchId === null || $s->branch_id === $branchId));

        return $soldOut->isNotEmpty() ? self::SOLD_OUT : self::ON_SALE;
    }

    /** No row for the branch means the item is on sale there (the POS default). */
    public static function onSaleIn(Product $product, int $branchId): bool
    {
        $setting = $product->branchSettings->firstWhere('branch_id', $branchId);

        return $setting === null || $setting->available;
    }

    /**
     * @param  Builder<Product>  $query
     * @return Builder<Product>
     */
    private static function whereOnSaleIn(Builder $query, int $branchId): Builder
    {
        return $query->whereDoesntHave('branchSettings', fn (Builder $q) => $q->where('branch_id', $branchId)->where('available', false));
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    private static function scopeBranch(Builder $query): Builder
    {
        $branchId = OfficeBranch::id();

        return $branchId === null ? $query : $query->where('branch_id', $branchId);
    }

    /** @param  Collection<int, Product>  $records */
    private static function markAvailable(Collection $records): void
    {
        $branchId = OfficeBranch::id();

        DB::transaction(function () use ($records, $branchId): void {
            foreach ($records as $product) {
                $product->update(['active' => true]);
                $product->branchSettings
                    ->filter(fn (BranchProduct $s): bool => $branchId === null || $s->branch_id === $branchId)
                    ->each(fn (BranchProduct $s) => $s->update(['available' => true, 'sold_out' => false]));
            }
        });
    }

    /**
     * One dollar price for every selected item. A fixed riel price would no
     * longer match, so riel goes back to following the rate. Audited.
     *
     * @param  Collection<int, Product>  $records
     */
    private static function changePrice(Collection $records, int $priceUsdCents): void
    {
        $user = auth()->user();
        $audit = app(AuditLogger::class);

        DB::transaction(function () use ($records, $priceUsdCents, $user, $audit): void {
            foreach ($records as $product) {
                $before = ['price_usd_cents' => $product->price_usd_cents, 'price_khr' => $product->price_khr];
                $product->update(['price_usd_cents' => $priceUsdCents, 'price_khr' => null]);
                $audit->log('product.price_changed', $product, $user instanceof User ? $user : null, [
                    'from' => $before,
                    'to' => ['price_usd_cents' => $priceUsdCents, 'price_khr' => null],
                ]);
            }
        });

        Notification::make()->success()->title(trans_choice('products.bulk.price_done', $records->count(), ['n' => $records->count()]))->send();
    }

    private static function otherName(Product $product): ?string
    {
        $km = $product->translate('name', 'km');
        $en = $product->translate('name', 'en');

        return $km !== null && $km !== $en ? $km : null;
    }

    private static function riel(Product $product, ?ExchangeRate $rate, KhrRounding $rounding): ?string
    {
        if ($product->price_khr !== null) {
            return MoneyFormatter::khr($product->price_khr);
        }

        if ($rate === null) {
            return null;
        }

        return MoneyFormatter::khr($rounding->apply(Money::usdCentsToKhr($product->price_usd_cents, $rate->toRate())));
    }
}
