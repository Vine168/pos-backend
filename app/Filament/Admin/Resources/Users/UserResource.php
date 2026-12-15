<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Users;

use App\Enums\UserRole;
use App\Filament\Admin\Resources\Users\Pages\ManageUsers;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Tenant;
use App\Models\User;
use BackedEnum;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class UserResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = User::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.users');
    }

    protected static ?int $navigationSort = 70;

    protected static function labelKey(): string
    {
        return 'user';
    }

    protected static function navigationGroupKey(): string
    {
        return 'platform';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('name')->label(Fields::label('name'))->required(),
            TextInput::make('email')->label(Fields::label('email'))->email()->required()->unique(ignoreRecord: true),
            Select::make('role')->label(Fields::label('role'))->options(UserRole::class)->required()->live(),
            Select::make('tenant_id')->label(Fields::label('tenant'))
                ->options(fn (): array => Tenant::query()->orderBy('name')->pluck('name', 'id')->all())
                ->searchable()
                ->required(fn (Get $get): bool => $get('role') !== UserRole::SuperAdmin && $get('role') !== UserRole::SuperAdmin->value)
                ->hidden(fn (Get $get): bool => $get('role') === UserRole::SuperAdmin || $get('role') === UserRole::SuperAdmin->value),
            TextInput::make('password')->label(Fields::label('password'))->password()->revealable()->minLength(10)
                ->required(fn (string $operation): bool => $operation === 'create')
                ->dehydrated(fn (?string $state): bool => filled($state)),
            Toggle::make('active')->label(Fields::label('active'))->default(true),
        ])->columns(2);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->columns([
                TextColumn::make('name')->label(Fields::label('name'))->searchable(),
                TextColumn::make('email')->label(Fields::label('email'))->searchable(),
                TextColumn::make('role')->label(Fields::label('role'))->badge(),
                TextColumn::make('tenant.name')->label(Fields::label('tenant'))->placeholder('—'),
                IconColumn::make('active')->label(Fields::label('active'))->boolean(),
            ])
            ->filters([SelectFilter::make('role')->options(UserRole::class)])
            ->recordActions([EditAction::make()]);
    }

    public static function getPages(): array
    {
        return ['index' => ManageUsers::route('/')];
    }
}
