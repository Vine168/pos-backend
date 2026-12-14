<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Products;

use App\Filament\Office\Resources\Products\Pages\CreateProduct;
use App\Filament\Office\Resources\Products\Pages\EditProduct;
use App\Filament\Office\Resources\Products\Pages\ListProducts;
use App\Filament\Office\Resources\Products\RelationManagers\BranchSettingsRelationManager;
use App\Filament\Office\Resources\Products\RelationManagers\VariantsRelationManager;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Category;
use App\Models\ModifierGroup;
use App\Models\Product;
use App\Services\Tenancy\TenantContext;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Filters\TrashedFilter;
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
        return $schema->components([
            Section::make()->schema([
                Fields::translatable('name'),
                Fields::translatable('description', required: false, textarea: true),
                Select::make('category_id')->label(Fields::label('category'))->options(fn (): array => self::categoryOptions())->searchable(),
                Select::make('modifierGroups')->label(Fields::label('modifier_groups'))
                    ->relationship('modifierGroups', 'id')
                    ->getOptionLabelFromRecordUsing(fn (ModifierGroup $record): string => (string) $record->translate('name'))
                    ->multiple()->preload(),
            ])->columnSpan(2),
            Section::make()->schema([
                Fields::usd('price_usd_cents'),
                Fields::khr('price_khr'),
                TextInput::make('sku')->label(Fields::label('sku'))->maxLength(64),
                TextInput::make('barcode')->label(Fields::label('barcode'))->maxLength(64),
                FileUpload::make('image_path')->label(Fields::label('image_path'))
                    ->image()->disk('public')->maxSize(2048)
                    ->directory(fn (): string => 'products/'.app(TenantContext::class)->idOrFail()),
                TextInput::make('sort')->label(Fields::label('sort'))->integer()->default(0),
                Toggle::make('active')->label(Fields::label('active'))->default(true),
                Toggle::make('show_on_qr_menu')->label(Fields::label('show_on_qr_menu'))->default(true),
                Toggle::make('track_stock')->label(Fields::label('track_stock')),
            ])->columnSpan(1),
        ])->columns(3);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->columns([
                ImageColumn::make('image_path')->label('')->disk('public')->square()->size(40),
                Fields::nameColumn(),
                TextColumn::make('category.name')->label(Fields::label('category'))
                    ->state(fn (Product $record): ?string => $record->category?->translate('name')),
                Fields::usdColumn('price_usd_cents'),
                IconColumn::make('active')->label(Fields::label('active'))->boolean(),
            ])
            ->filters([
                SelectFilter::make('category_id')->label(Fields::label('category'))->options(fn (): array => self::categoryOptions()),
                TernaryFilter::make('active')->label(Fields::label('active')),
                TrashedFilter::make(),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make(), RestoreAction::make()]);
    }

    public static function getRelations(): array
    {
        return [VariantsRelationManager::class, BranchSettingsRelationManager::class];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()->with('category');
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
