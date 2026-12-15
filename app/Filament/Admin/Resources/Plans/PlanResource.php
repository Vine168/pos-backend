<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Plans;

use App\Enums\BillingInterval;
use App\Enums\Module;
use App\Filament\Admin\Resources\Plans\Pages\ManagePlans;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Plan;
use App\Services\Money\MoneyFormatter;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class PlanResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Plan::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    protected static ?int $navigationSort = 30;

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.plans');
    }

    protected static function labelKey(): string
    {
        return 'plan';
    }

    protected static function navigationGroupKey(): string
    {
        return 'platform';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('code')->label(__('office.plans.code'))->required()->alphaDash()->maxLength(32)->unique(ignoreRecord: true),
            Fields::translatable('name'),
            Fields::usd('price_usd_cents')->label(__('office.plans.price')),
            Select::make('interval')->label(__('office.plans.interval'))->options(BillingInterval::class)->default(BillingInterval::Month)->required(),
            CheckboxList::make('modules')->label(Fields::label('modules'))
                ->options(collect(Module::cases())->reject(fn (Module $m): bool => $m === Module::Core)->mapWithKeys(fn (Module $m): array => [$m->value => $m->label()])->all())
                ->dehydrateStateUsing(fn (?array $state): array => array_values(array_unique([Module::Core->value, ...($state ?? [])])))
                ->columns(2),
            TextInput::make('max_branches')->label(__('office.plans.max_branches'))->helperText(__('office.plans.empty_unlimited'))->integer()->minValue(1),
            TextInput::make('max_devices')->label(__('office.plans.max_devices'))->helperText(__('office.plans.empty_unlimited'))->integer()->minValue(1),
            TextInput::make('trial_days')->label(__('office.plans.trial_days'))->integer()->minValue(0)->maxValue(365)->default(0),
            TextInput::make('sort')->label(Fields::label('sort'))->integer()->default(0),
            Toggle::make('active')->label(Fields::label('active'))->helperText(__('office.plans.active_help'))->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort')
            ->heading(__('admin.plans.plans'))
            ->columns([
                Fields::nameColumn()->label(__('admin.plans.plan'))->weight('semibold')
                    ->description(fn (Plan $record): string => $record->code),
                TextColumn::make('price_usd_cents')->label(__('admin.plans.price'))
                    ->formatStateUsing(fn (int $state, Plan $record): string => MoneyFormatter::usdShort($state).' / '.__('admin.interval.'.$record->interval->value)),
                TextColumn::make('max_branches')->label(__('admin.plans.branches'))->placeholder(__('admin.plans.unlimited')),
                TextColumn::make('max_devices')->label(__('admin.plans.devices'))->placeholder(__('admin.plans.unlimited')),
                TextColumn::make('modules')->label(__('admin.plans.includes'))
                    ->state(fn (Plan $record): string => collect($record->moduleValues())->map(fn (string $m): string => Module::from($m)->label())->join(', '))
                    ->wrap(),
                TextColumn::make('subscriptions_count')->counts('subscriptions')->label(__('admin.plans.clients'))->alignEnd(),
                IconColumn::make('active')->label(__('admin.plans.offered'))->boolean(),
            ])
            ->recordActions([EditAction::make()->modalDescription(__('admin.plans.edit_help'))]);
    }

    public static function getPages(): array
    {
        return ['index' => ManagePlans::route('/')];
    }
}
