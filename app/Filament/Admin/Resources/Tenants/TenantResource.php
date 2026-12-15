<?php

declare(strict_types=1);

namespace App\Filament\Admin\Resources\Tenants;

use App\Actions\Billing\ChangePlan;
use App\Actions\Billing\ExtendTrial;
use App\Actions\Billing\StartSubscription;
use App\Enums\BusinessType;
use App\Enums\Module;
use App\Enums\SubscriptionStatus;
use App\Enums\SuspensionReason;
use App\Filament\Admin\Resources\Tenants\Pages\CreateTenant;
use App\Filament\Admin\Resources\Tenants\Pages\EditTenant;
use App\Filament\Admin\Resources\Tenants\Pages\ListTenants;
use App\Filament\Admin\Resources\Tenants\Pages\ViewTenant;
use App\Filament\Support\Fields;
use App\Filament\Support\TranslatedLabels;
use App\Models\Plan;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Admin\ClientHealth;
use App\Services\Money\MoneyFormatter;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Actions\EditAction;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Str;

class TenantResource extends Resource
{
    use TranslatedLabels;

    protected static ?string $model = Tenant::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBuildingOffice2;

    public static function getNavigationLabel(): string
    {
        return __('admin.nav.clients');
    }

    public static function getModelLabel(): string
    {
        return __('admin.clients.client');
    }

    public static function getPluralModelLabel(): string
    {
        return __('admin.clients.title');
    }

    protected static ?int $navigationSort = 10;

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
            ->modifyQueryUsing(fn ($query) => $query->with('subscription.plan'))
            ->defaultSort('name')
            ->searchPlaceholder(__('admin.clients.search'))
            ->recordUrl(fn (Tenant $record): string => self::getUrl('view', ['record' => $record]))
            ->columns([
                TextColumn::make('name')->label(__('admin.clients.client'))
                    ->description(fn (Tenant $record): string => $record->business_type->getLabel())
                    ->weight('semibold')
                    ->searchable(query: fn ($query, string $search) => $query->where(fn ($q) => $q
                        ->where('name', 'ilike', '%'.$search.'%')
                        ->orWhere('slug', 'ilike', '%'.$search.'%')
                        ->orWhereHas('users', fn ($u) => $u->where('phone', 'like', '%'.preg_replace('/\D+/', '', $search).'%')->whereRaw("? <> ''", [preg_replace('/\D+/', '', $search)]))))
                    ->sortable(),
                TextColumn::make('plan')->label(__('admin.clients.plan'))
                    ->state(fn (Tenant $record): string => match (true) {
                        $record->subscription === null => '—',
                        $record->subscription->status === SubscriptionStatus::Trialing => __('admin.clients.trial'),
                        default => (string) $record->subscription->plan->translate('name'),
                    }),
                TextColumn::make('branches_devices')->label(__('admin.clients.branches_devices'))
                    ->state(fn (Tenant $record, ListTenants $livewire): string => $livewire->health()->branches($record).' · '.$livewire->health()->devices($record)),
                TextColumn::make('mrr')->label('MRR')
                    ->state(fn (Tenant $record): string => MoneyFormatter::usdShort(ClientHealth::mrr($record->subscription, $record->addon_modules)))
                    ->alignEnd(),
                TextColumn::make('last_sync')->label(__('admin.clients.last_sync'))
                    ->state(fn (Tenant $record, ListTenants $livewire): string => self::ago($livewire->health()->lastSync($record)))
                    ->color('gray'),
                TextColumn::make('health')->label(__('admin.clients.health'))
                    ->state(fn (Tenant $record, ListTenants $livewire): string => $livewire->health()->health($record)['label'])
                    ->badge()
                    ->color(fn (Tenant $record, ListTenants $livewire): string => $livewire->health()->health($record)['color'])
                    ->icon(fn (Tenant $record, ListTenants $livewire): Heroicon => ClientHealth::icon($livewire->health()->health($record)['key'])),
            ])
            ->recordActions([
                ActionGroup::make([
                    Action::make('open')->label(__('admin.clients.open'))->icon(Heroicon::OutlinedEye)
                        ->url(fn (Tenant $record): string => self::getUrl('view', ['record' => $record])),
                    EditAction::make(),
                    ...self::accountActions(),
                ]),
            ]);
    }

    /** "Just now", "2 min ago", "26 h ago", "3 Dec". */
    public static function ago(?\Carbon\CarbonInterface $at): string
    {
        if ($at === null) {
            return '—';
        }

        $minutes = (int) $at->diffInMinutes(now());

        return match (true) {
            $minutes < 1 => __('admin.ago.now'),
            $minutes < 60 => __('admin.ago.minutes', ['n' => $minutes]),
            $minutes < 48 * 60 => __('admin.ago.hours', ['n' => intdiv($minutes, 60)]),
            default => $at->copy()->setTimezone('Asia/Phnom_Penh')->translatedFormat('j M'),
        };
    }

    /** @return list<Action> */
    public static function accountActions(): array
    {
        return [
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
            Action::make('extendTrial')->label(__('admin.extend.trial'))->icon(Heroicon::OutlinedGift)->color('gray')
                ->visible(fn (Tenant $record): bool => $record->subscription?->status === SubscriptionStatus::Trialing)
                ->modalDescription(fn (Tenant $record): string => __('admin.extend.trial_help', ['date' => $record->subscription?->trial_ends_at?->translatedFormat('j M Y') ?? '—']))
                ->schema(self::extendFields())
                ->action(function (Tenant $record, array $data): void {
                    /** @var User $admin */
                    $admin = auth()->user();
                    $subscription = app(ExtendTrial::class)->handle($record->subscription, (int) $data['days'], (string) $data['reason'], $admin);
                    Notification::make()->success()->title(__('admin.extend.trial_done', ['date' => $subscription->trial_ends_at?->translatedFormat('j M Y')]))->send();
                }),
            Action::make('cancelAtPeriodEnd')->label(fn (Tenant $record): string => $record->subscription?->cancel_at_period_end ? __('office.tenants.keep') : __('office.tenants.cancel_at_period_end'))
                ->icon(Heroicon::OutlinedCalendarDays)->color('gray')->requiresConfirmation()
                ->visible(fn (Tenant $record): bool => $record->subscription !== null && $record->subscription->status !== SubscriptionStatus::Cancelled)
                ->action(fn (Tenant $record) => $record->subscription?->update(['cancel_at_period_end' => ! $record->subscription->cancel_at_period_end])),
        ];
    }

    /**
     * Days (1–30) and a reason, for Extend trial and Extend due date.
     *
     * @return list<Select|TextInput>
     */
    public static function extendFields(): array
    {
        return [
            Select::make('days')->label(__('admin.extend.days'))->options(collect([3, 7, 14, 30])->mapWithKeys(fn (int $d): array => [$d => trans_choice('admin.extend.n_days', $d, ['n' => $d])])->all())->default(7)->required(),
            TextInput::make('reason')->label(__('admin.extend.reason'))->helperText(__('admin.extend.reason_help'))->required()->maxLength(255),
        ];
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
            'view' => ViewTenant::route('/{record}'),
            'edit' => EditTenant::route('/{record}/edit'),
        ];
    }
}
