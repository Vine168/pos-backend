<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Categories;

use App\Filament\Office\Resources\Categories\Pages\ManageCategories;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Category;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Actions\RestoreAction;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\TrashedFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\SoftDeletingScope;

class CategoryResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Category::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 2;

    /** The count shows on the section tab (BO-Products). */
    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::query()->count();
    }

    protected static function labelKey(): string
    {
        return 'category';
    }

    protected static function navigationGroupKey(): string
    {
        return 'menu';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Fields::translatable('name'),
            TextInput::make('sort')->label(Fields::label('sort'))->integer()->default(0)->required(),
            Toggle::make('active')->label(Fields::label('active'))->default(true),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->description(__('products.structure.drag_note'))
            ->columns([
                Fields::nameColumn(),
                TextColumn::make('products_count')->counts('products')->label(__('office.resources.product.plural')),
                IconColumn::make('active')->label(Fields::label('active'))->boolean(),
            ])
            ->filters([TrashedFilter::make()])
            ->recordActions([EditAction::make(), DeleteAction::make(), RestoreAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageCategories::route('/')];
    }

    public static function getRecordRouteBindingEloquentQuery(): Builder
    {
        return parent::getRecordRouteBindingEloquentQuery()->withoutGlobalScopes([SoftDeletingScope::class]);
    }
}
