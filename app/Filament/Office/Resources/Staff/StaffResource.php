<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Staff;

use App\Enums\StaffRole;
use App\Filament\Office\Resources\Staff\Pages\ManageStaff;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Branch;
use App\Models\Staff;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class StaffResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Staff::class;

    protected static ?string $slug = 'staff';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 40;

    public static function getNavigationLabel(): string
    {
        return __('office.nav.staff');
    }

    protected static function labelKey(): string
    {
        return 'staff';
    }

    protected static function navigationGroupKey(): string
    {
        return 'staff';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(Fields::label('name'))->required()->maxLength(255),
            Select::make('role')->label(Fields::label('role'))->options(StaffRole::class)->default(StaffRole::Cashier)->required(),
            Select::make('branch_id')->label(Fields::label('branch'))
                ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all())
                ->placeholder(Fields::label('all_branches')),
            TextInput::make('pin')->label(Fields::label('pin'))
                ->password()->revealable()
                ->regex('/^\d{4,6}$/')
                ->required(fn (string $operation): bool => $operation === 'create')
                ->helperText(fn (string $operation): ?string => $operation === 'edit' ? Fields::label('pin_hint') : null)
                ->dehydrated(fn (?string $state): bool => filled($state)),
            Toggle::make('active')->label(Fields::label('active'))->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(Fields::label('name'))->searchable()->sortable(),
                TextColumn::make('role')->label(Fields::label('role'))->badge(),
                TextColumn::make('branch.name')->label(Fields::label('branch'))->placeholder(Fields::label('all_branches')),
                IconColumn::make('active')->label(Fields::label('active'))->boolean(),
            ])
            ->filters([SelectFilter::make('role')->label(Fields::label('role'))->options(StaffRole::class)])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageStaff::route('/')];
    }
}
