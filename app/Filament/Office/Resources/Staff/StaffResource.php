<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Staff;

use App\Enums\StaffRole;
use App\Filament\Office\Resources\Staff\Pages\ManageStaff;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Branch;
use App\Models\Staff;
use App\Models\User;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class StaffResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Staff::class;

    protected static ?string $slug = 'staff';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUserGroup;

    protected static ?int $navigationSort = 40;

    /** BO-Staff: only the owner manages staff. */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isOwner() && parent::canAccess();
    }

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
            ->modifyQueryUsing(fn (Builder $query): Builder => $query->with('branch')
                ->withMax('sessions as last_active_at', 'last_activity_at'))
            ->heading(fn (): string => __('staff.list', ['n' => Staff::query()->count()]))
            ->description(__('staff.pin_note'))
            ->defaultSort('name')
            ->columns([
                TextColumn::make('name')->label(Fields::label('name'))->searchable()->sortable()->weight('semibold'),
                TextColumn::make('role')->label(Fields::label('role'))->badge()->color('gray'),
                TextColumn::make('branch.name')->label(Fields::label('branch'))->placeholder(__('staff.all')),
                TextColumn::make('last_active_at')->label(__('staff.last_active'))
                    ->formatStateUsing(fn (mixed $state): string => self::lastActive($state))
                    ->placeholder(__('staff.never'))->sortable(),
                TextColumn::make('status')->label(__('products.status'))->badge()
                    ->state(fn (Staff $record): string => match (true) {
                        ! $record->active => 'inactive',
                        $record->isLocked() => 'locked',
                        default => 'active',
                    })
                    ->formatStateUsing(fn (string $state): string => __('staff.statuses.'.$state))
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'locked' => 'danger',
                        default => 'gray',
                    })
                    ->icon(fn (string $state): Heroicon => match ($state) {
                        'active' => Heroicon::OutlinedCheckCircle,
                        'locked' => Heroicon::OutlinedLockClosed,
                        default => Heroicon::OutlinedMinusCircle,
                    }),
            ])
            ->filters([SelectFilter::make('role')->label(Fields::label('role'))->options(StaffRole::class)])
            ->recordActions([EditAction::make(), DeleteAction::make()]);
    }

    /** "Today 15:02", "Yesterday", "12 Dec" in the shop's time zone. */
    private static function lastActive(mixed $state): string
    {
        if (blank($state)) {
            return __('staff.never');
        }

        $user = auth()->user();
        $tz = $user instanceof User && $user->tenant !== null ? $user->tenant->timezone : config('app.timezone');
        $at = Carbon::parse((string) $state, 'UTC')->timezone($tz);
        $today = Carbon::now($tz)->startOfDay();

        return match (true) {
            $at->greaterThanOrEqualTo($today) => __('staff.today_at', ['time' => $at->format('H:i')]),
            $at->greaterThanOrEqualTo($today->copy()->subDay()) => __('staff.yesterday'),
            default => $at->translatedFormat('j M'),
        };
    }

    public static function getPages(): array
    {
        return ['index' => ManageStaff::route('/')];
    }
}
