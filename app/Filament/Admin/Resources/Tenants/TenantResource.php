<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Tenants;

use App\Actions\Billing\ChangePlan;
use App\Actions\Billing\StartSubscription;
use App\Enums\BusinessType;
use App\Enums\Module;
use App\Enums\SubscriptionStatus;
use App\Enums\SuspensionReason;
use App\Enums\TenantStatus;
use App\Filament\Admin\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Admin\Resources\Tenants\Pages\EditTenant;
use App\Filament\Admin\Resources\Tenants\Pages\ListTenants;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Plan;
use App\Models\Tenant;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class TenantResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Tenant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    protected static function labelKey(): string
    {
        return 'tenant';
    }

    protected static function navigationGroupKey(): string
    {
        return 'platform';
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->schema([
                TextInput::make('name')->label(Fields::label('name'))->required()->maxLength(255)
                    ->live(onBlur: true)
                    ->afterStateUpdated(fn (string $operation, ?string $state, callable $set) => $operation === 'create' ? $set('slug', Str::slug((string) $state)) : null),
                TextInput::make('slug')->label(Fields::label('slug'))->required()->alphaDash()->maxLength(64)->unique(ignoreRecord: true),
                Select::make('business_type')->label(Fields::label('business_type'))->options(BusinessType::class)->default(BusinessType::Cafe)->required(),
                CheckboxList::make('modules')->label(Fields::label('modules'))
                    ->options(collect(Module::cases())->reject(fn (Module $m): bool => $m === Module::Core)->mapWithKeys(fn (Module $m): array => [$m->value => $m->label()])->all())
                    ->columns(2),
            ])->columns(2),
            Section::make(__('office.tenants.owner'))->schema([
                TextInput::make('owner_name')->label(Fields::label('owner_name'))->required(),
                TextInput::make('owner_email')->label(Fields::label('owner_email'))->email()->required()->unique('users', 'email'),
                TextInput::make('owner_password')->label(Fields::label('owner_password'))->password()->revealable()->minLength(10)->required(),
            ])->columns(3)->visibleOn('create'),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')->label(Fields::label('name'))->searchable()->sortable(),
                TextColumn::make('slug')->label(Fields::label('slug'))->searchable(),
                TextColumn::make('business_type')->label(Fields::label('business_type'))->badge(),
                TextColumn::make('status')->label(Fields::label('status'))->badge()
                    ->color(fn (TenantStatus $state): string => $state === TenantStatus::Active ? 'success' : 'danger'),
                TextColumn::make('subscription.plan.code')->label(__('billing.plan'))->placeholder('—'),
                TextColumn::make('subscription.status')->label(__('office.tenants.subscription'))->badge()->placeholder('—'),
                TextColumn::make('branches_count')->counts('branches')->label(Fields::label('branches_count')),
                TextColumn::make('created_at')->label(Fields::label('created_at'))->date()->sortable(),
            ])
            ->filters([SelectFilter::make('status')->options(TenantStatus::class)])
            ->recordActions([
                EditAction::make(),
                Action::make('suspend')->label(__('office.tenants.suspend'))->color('danger')->icon(Heroicon::OutlinedPauseCircle)
                    ->requiresConfirmation()
                    ->visible(fn (Tenant $record): bool => $record->isActive())
                    ->action(fn (Tenant $record) => $record->suspend(SuspensionReason::Manual)),
                Action::make('activate')->label(__('office.tenants.activate'))->color('success')->icon(Heroicon::OutlinedPlayCircle)
                    ->visible(fn (Tenant $record): bool => ! $record->isActive())
                    ->action(fn (Tenant $record) => $record->reactivate()),
                Action::make('subscribe')->label(__('office.tenants.subscribe'))->icon(Heroicon::OutlinedCreditCard)
                    ->visible(fn (Tenant $record): bool => $record->subscription === null)
                    ->schema([self::planSelect()])
                    ->action(fn (Tenant $record, array $data) => app(StartSubscription::class)->handle($record, Plan::query()->findOrFail($data['plan_id']))),
                Action::make('changePlan')->label(__('office.tenants.change_plan'))->icon(Heroicon::OutlinedArrowsUpDown)
                    ->visible(fn (Tenant $record): bool => $record->subscription !== null && $record->subscription->status !== SubscriptionStatus::Cancelled)
                    ->modalDescription(__('office.tenants.change_plan_help'))
                    ->schema([self::planSelect()])
                    ->fillForm(fn (Tenant $record): array => ['plan_id' => $record->subscription?->plan_id])
                    ->action(fn (Tenant $record, array $data) => app(ChangePlan::class)->handle($record->subscription, Plan::query()->findOrFail($data['plan_id']))),
                Action::make('cancelAtPeriodEnd')->label(fn (Tenant $record): string => $record->subscription?->cancel_at_period_end ? __('office.tenants.keep') : __('office.tenants.cancel_at_period_end'))
                    ->icon(Heroicon::OutlinedCalendarDays)->color('gray')->requiresConfirmation()
                    ->visible(fn (Tenant $record): bool => $record->subscription !== null && $record->subscription->status !== SubscriptionStatus::Cancelled)
                    ->action(fn (Tenant $record) => $record->subscription?->update(['cancel_at_period_end' => ! $record->subscription->cancel_at_period_end])),
            ]);
    }

    private static function planSelect(): Select
    {
        return Select::make('plan_id')->label(__('billing.plan'))
            ->options(fn () => Plan::query()->where('active', true)->orderBy('sort')->get()->mapWithKeys(fn (Plan $p): array => [$p->id => $p->translate('name').' ('.$p->code.')']))
            ->required();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTenants::route('/'),
            'create' => CreateTenant::route('/create'),
            'edit' => EditTenant::route('/{record}/edit'),
        ];
    }
}
