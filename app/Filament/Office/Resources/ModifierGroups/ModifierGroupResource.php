<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\ModifierGroups;

use App\Filament\Office\Resources\ModifierGroups\Pages\CreateModifierGroup;
use App\Filament\Office\Resources\ModifierGroups\Pages\EditModifierGroup;
use App\Filament\Office\Resources\ModifierGroups\Pages\ListModifierGroups;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\ModifierGroup;
use BackedEnum;
use Closure;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Repeater\TableColumn;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class ModifierGroupResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = ModifierGroup::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?int $navigationSort = 3;

    /** The count shows on the section tab (BO-Products). */
    public static function getNavigationBadge(): ?string
    {
        return (string) static::getModel()::query()->count();
    }

    protected static function labelKey(): string
    {
        return 'modifier_group';
    }

    protected static function navigationGroupKey(): string
    {
        return 'menu';
    }

    /** "Customer must pick" choices and the min / max / required they stand for. */
    public const array PICK = [
        'one' => [1, 1, true],
        'up_to_one' => [0, 1, false],
        'many' => [0, null, false],
        'required_many' => [1, null, true],
    ];

    public static function pickOf(int $min, int $max, bool $required): string
    {
        return match (true) {
            $max === 1 && ($required || $min > 0) => 'one',
            $max === 1 => 'up_to_one',
            $required || $min > 0 => 'required_many',
            default => 'many',
        };
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpan(['default' => 3, 'lg' => 2])
                ->heading(fn (?ModifierGroup $record): string => $record === null ? __('products.structure.new_group') : __('products.structure.group', ['name' => $record->translate('name')]))
                ->description(fn (?ModifierGroup $record): ?string => $record === null ? null : trans_choice('products.structure.used_by', $n = $record->products()->count(), ['n' => $n]))
                ->schema([
                    Grid::make(2)->schema([
                        TextInput::make('name.en')->label(__('products.structure.group_name'))->required()->maxLength(255),
                        TextInput::make('name.km')->label(__('products.structure.group_name_km'))->maxLength(255),
                    ]),
                    Grid::make(2)->schema([
                        Select::make('pick')->label(__('products.structure.must_pick'))
                            ->options(collect(array_keys(self::PICK))->mapWithKeys(fn (string $k): array => [$k => __('products.structure.picks.'.$k)])->all())
                            ->default('one')->selectablePlaceholder(false)->live()->dehydrated(false)
                            ->afterStateHydrated(fn (Select $component, ?ModifierGroup $record) => $component->state($record === null ? 'one' : self::pickOf($record->min_select, $record->max_select, $record->required))),
                        TextInput::make('max_select')->label(__('products.structure.up_to'))
                            ->integer()->minValue(2)->maxValue(20)->default(3)->required()
                            ->visible(fn (Get $get): bool => in_array($get('pick'), ['many', 'required_many'], true)),
                    ]),
                    Repeater::make('modifiers')->label(__('products.structure.options'))
                        ->relationship('modifiers')
                        ->orderColumn('sort')
                        ->table([
                            TableColumn::make(__('products.structure.option')),
                            TableColumn::make(__('products.structure.option_km')),
                            TableColumn::make(__('products.structure.extra_price'))->width('150px'),
                            TableColumn::make(__('products.structure.default'))->width('90px'),
                        ])
                        ->schema([
                            TextInput::make('name.en')->required()->maxLength(255),
                            TextInput::make('name.km')->maxLength(255),
                            Fields::usd('price_usd_cents')->hiddenLabel()->prefix('+$')->default('0.00'),
                            Toggle::make('is_default')->hiddenLabel()->inline(false),
                        ])
                        ->minItems(1)
                        ->addActionLabel(__('products.structure.add_option'))
                        ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            $defaults = collect(is_array($value) ? $value : [])->filter(fn (mixed $m): bool => is_array($m) && ! empty($m['is_default']))->count();
                            $max = in_array($get('pick'), ['one', 'up_to_one'], true) ? 1 : (int) $get('max_select');
                            if ($max > 0 && $defaults > $max) {
                                $fail(trans_choice('products.structure.too_many_defaults', $max, ['n' => $max]));
                            }
                        }),
                ]),
            View::make('pos.office.menu.structure-side')->columnSpan(['default' => 3, 'lg' => 1]),
        ])->columns(3);
    }

    /**
     * The min / max / required columns from "Customer must pick".
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function applyPick(array $data, string $pick): array
    {
        [$min, $max, $required] = self::PICK[$pick] ?? self::PICK['one'];

        return ['min_select' => $min, 'max_select' => $max ?? max(2, (int) ($data['max_select'] ?? 2)), 'required' => $required] + $data;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->reorderable('sort')
            ->columns([
                Fields::nameColumn()->weight('semibold')
                    ->description(fn (ModifierGroup $record): ?string => ($km = $record->name['km'] ?? null) !== ($record->name['en'] ?? null) ? $km : null),
                TextColumn::make('modifiers_count')->counts('modifiers')->label(__('products.structure.options'))
                    ->formatStateUsing(fn (int $state): string => trans_choice('products.structure.options_count', $state, ['n' => $state])),
                TextColumn::make('rule')->label(__('products.structure.must_pick'))
                    ->state(fn (ModifierGroup $record): string => self::ruleLabel($record)),
                TextColumn::make('products_count')->counts('products')->label(__('products.structure.used_by_col'))
                    ->formatStateUsing(fn (int $state): string => trans_choice('products.structure.items_count', $state, ['n' => $state])),
            ])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function ruleLabel(ModifierGroup $group): string
    {
        $pick = self::pickOf($group->min_select, $group->max_select, $group->required);

        return in_array($pick, ['many', 'required_many'], true)
            ? __('products.structure.picks.'.$pick).' · '.__('products.edit.up_to', ['n' => $group->max_select])
            : __('products.structure.picks.'.$pick);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getPages(): array
    {
        return [
            'index' => ListModifierGroups::route('/'),
            'create' => CreateModifierGroup::route('/create'),
            'edit' => EditModifierGroup::route('/{record}/edit'),
        ];
    }
}
