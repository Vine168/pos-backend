<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Products;

use App\Filament\Office\Resources\Products\Pages\CreateProduct;
use App\Filament\Office\Resources\Products\Pages\EditProduct;
use App\Filament\Office\Resources\Products\Pages\ImportProducts;
use App\Filament\Office\Resources\Products\Pages\ListProducts;
use App\Filament\Support\TranslatedLabels;
use App\Models\Category;
use App\Models\Product;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class ProductResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedSquares2x2;

    protected static ?int $navigationSort = 1;

    /** The count shows on the section tab (BO-Products). */
    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::query()->count();
    }

    protected static function labelKey(): string
    {
        return 'product';
    }

    protected static function navigationGroupKey(): string
    {
        return 'menu';
    }

    /** @return array<int, string> */
    public static function categoryOptions(): array
    {
        return Category::query()->orderBy('sort')->get()
            ->mapWithKeys(fn (Category $c): array => [$c->id => (string) $c->translate('name')])->all();
    }

    public static function form(Schema $schema): Schema
    {
        return ProductForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return ProductsTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'import' => ImportProducts::route('/import'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with(['category', 'variants', 'modifierGroups', 'branchSettings']);
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
