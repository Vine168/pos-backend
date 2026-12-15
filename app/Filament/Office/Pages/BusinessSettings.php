<?php

declare(strict_types=1);

namespace App\Filament\Office\Pages;

use App\Actions\Onboarding\SaveKhqrSettings;
use App\Actions\Payments\ConnectPayWay;
use App\Enums\BusinessType;
use App\Enums\Currency;
use App\Enums\KhqrMethod;
use App\Enums\RoundingMode;
use App\Filament\Office\Clusters\SettingsCluster;
use App\Filament\Office\Resources\ExchangeRates\ExchangeRateResource;
use App\Filament\Support\Fields;
use App\Models\Branch;
use App\Models\Device;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\TelegramSetting;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Money\ExchangeRate as Rate;
use App\Services\Money\KhrRounding;
use App\Services\Money\MoneyFormatter;
use App\Services\Telegram\TelegramClient;
use BackedEnum;
use DateTimeZone;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Navigation\NavigationItem;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\On;
use RuntimeException;

/**
 * BO-Settings / BO-Settings-More: the owner's shop settings on one page, a
 * section per topic; the settings menu jumps to each section. Modules are
 * read-only: they come with the plan.
 *
 * @property-read Schema $form
 */
class BusinessSettings extends Page
{
    /** Sections of this page, in menu order, with their place among the other settings pages. */
    public const array SECTIONS = ['business' => 10, 'tax' => 12, 'currency' => 13, 'payments' => 14, 'telegram' => 15, 'language' => 16, 'modules' => 17];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;

    protected static ?int $navigationSort = 10;

    protected static ?string $slug = 'business';

    protected static ?string $cluster = SettingsCluster::class;

    protected string $view = 'pos.office.settings.page';

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('settings.title');
    }

    /**
     * @param  array<mixed>  $urlParameters
     * @return array<NavigationItem>
     */
    public static function getNavigationItems(array $urlParameters = []): array
    {
        $url = static::getUrl($urlParameters);

        return array_map(
            fn (string $section, int $sort): NavigationItem => NavigationItem::make(__('settings.nav.'.$section))
                ->url($url.'#'.$section)
                ->sort($sort)
                ->extraAttributes(['data-section' => $section])
                ->isActiveWhen(fn (): bool => $section === 'business' && request()->routeIs(static::getRouteName())),
            array_keys(self::SECTIONS),
            self::SECTIONS,
        );
    }

    public function getTitle(): string
    {
        return __('settings.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->tenant()->name;
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isOwner();
    }

    public function mount(): void
    {
        $tenant = $this->tenant();

        $this->form->fill([
            ...$tenant->attributesToArray(),
            'logo' => $tenant->logo_path,
            'service_on' => $tenant->service_charge_bp > 0,
            'tax_inclusive' => $tenant->tax_inclusive ? '1' : '0',
            'rate' => $this->currentRate()->usd_to_khr ?? (int) config('pos.default_usd_to_khr'),
            'office_locale' => $tenant->preference('office_locale') ?? $tenant->locale,
            'names_first' => $tenant->preference('names_first'),
            'receipt_language' => $tenant->receiptSettings()['language'],
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->model($this->tenant())
            ->statePath('data')
            ->components([
                $this->businessSection(),
                $this->taxSection(),
                $this->currencySection(),
                Section::make(__('settings.khqr.title'))->id('payments')
                    ->description(__('settings.khqr.desc'))
                    ->afterHeader([$this->khqrBadge()])
                    ->schema([View::make('pos.office.settings.khqr')->viewData(fn (): array => $this->khqrData())]),
                $this->telegramSection(),
                Section::make(__('settings.language.title'))->id('language')
                    ->description(__('settings.language.desc'))
                    ->schema([
                        Select::make('locale')->label(__('settings.language.pos'))->options(['km' => 'ខ្មែរ', 'en' => 'English'])->required()->selectablePlaceholder(false),
                        Select::make('office_locale')->label(__('settings.language.office'))->options(['km' => 'ខ្មែរ', 'en' => 'English'])->required()->selectablePlaceholder(false),
                        Select::make('receipt_language')->label(__('settings.language.receipts'))
                            ->options(['km_en' => __('settings.language.km_en'), 'km' => 'ខ្មែរ', 'en' => 'English'])->required()->selectablePlaceholder(false),
                        Select::make('names_first')->label(__('settings.language.names_first'))->options(['km' => 'ខ្មែរ', 'en' => 'English'])->required()->selectablePlaceholder(false),
                    ])->columns(['default' => 1, 'md' => 2, 'xl' => 4]),
                Section::make(__('settings.modules.title'))->id('modules')
                    ->description(__('settings.modules.desc'))
                    ->schema([View::make('pos.office.settings.modules')->viewData(fn (): array => [
                        'modules' => $this->tenant()->modules,
                        'addons' => $this->tenant()->addon_modules,
                        'prices' => app(\App\Services\Billing\ModuleAddons::class)->prices(),
                        'owner' => auth()->user()?->isOwner() ?? false,
                    ])]),
            ]);
    }

    private function businessSection(): Section
    {
        return Section::make(__('settings.business.title'))->id('business')
            ->description(__('settings.business.desc'))
            ->schema([
                TextInput::make('name')->label(Fields::label('name'))->required()->maxLength(255),
                TextInput::make('name_km')->label(__('settings.business.name_km'))->maxLength(255),
                Select::make('business_type')->label(Fields::label('business_type'))->options(BusinessType::class)->required(),
                Select::make('timezone')->label(Fields::label('timezone'))
                    ->options(fn (): array => array_combine(DateTimeZone::listIdentifiers(), DateTimeZone::listIdentifiers()))
                    ->searchable()->required(),
                FileUpload::make('logo')->label(__('settings.business.logo'))->helperText(__('settings.business.logo_help'))
                    ->image()->avatar()->disk('public')->directory('logos')->visibility('public')
                    ->acceptedFileTypes(['image/png', 'image/jpeg'])->maxSize(2048),
                Fields::percent('cashier_discount_limit_bp', 'cashier_discount_limit'),
            ])->columns(2);
    }

    private function taxSection(): Section
    {
        $vat = fn (Get $get): bool => (bool) $get('vat_registered');

        return Section::make(__('settings.tax.title'))->id('tax')
            ->description(__('settings.tax.desc'))
            ->schema([
                Toggle::make('vat_registered')->label(__('settings.tax.charge'))->live(),
                Grid::make(['default' => 1, 'md' => 3])->visible($vat)->schema([
                    Fields::percent('tax_rate_bp', 'tax_rate')->label(__('settings.tax.rate')),
                    Select::make('tax_inclusive')->label(__('settings.tax.prices'))
                        ->options(['1' => __('settings.tax.include'), '0' => __('settings.tax.exclude')])->required()->selectablePlaceholder(false),
                    TextInput::make('vat_tin')->label(Fields::label('vat_tin'))->maxLength(32)->regex('/^[A-Za-z0-9\-]+$/')->placeholder('K001-123456789'),
                ]),
                Grid::make(['default' => 1, 'md' => 2])->visible($vat)->schema([
                    Fields::translatable('legal_name', required: false),
                    Textarea::make('tax_address')->label(Fields::label('tax_address'))->rows(2)->maxLength(500),
                ]),
                Toggle::make('service_on')->label(__('settings.tax.service'))->helperText(__('settings.tax.service_help'))->live()->dehydrated(false),
                Grid::make(['default' => 1, 'md' => 3])->visible(fn (Get $get): bool => (bool) $get('service_on'))->schema([
                    Fields::percent('service_charge_bp', 'service_charge')->label(__('settings.tax.service_rate')),
                ]),
            ]);
    }

    private function currencySection(): Section
    {
        return Section::make(__('settings.currency.title'))->id('currency')
            ->description(__('settings.currency.desc'))
            ->schema([
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    TextInput::make('rate')->label(__('settings.currency.rate'))
                        ->prefix('$1 = ៛')->integer()->minValue(1000)->maxValue(10000)->required()
                        ->live(debounce: 400)
                        ->helperText(fn (Get $get): ?string => $this->rateNote((int) $get('rate')))
                        ->hintAction(Action::make('rateHistory')->label(__('settings.currency.history'))->link()->url(ExchangeRateResource::getUrl())),
                    Select::make('khr_rounding_unit')->label(Fields::label('khr_rounding_unit'))
                        ->options([1 => '៛1', 100 => '៛100', 500 => '៛500', 1000 => '៛1,000'])->required()->live()->selectablePlaceholder(false),
                    Select::make('khr_rounding_mode')->label(Fields::label('khr_rounding_mode'))->options(RoundingMode::class)->required()->live()->selectablePlaceholder(false),
                ]),
                Text::make(fn (Get $get): string => $this->ratePreview($get))->color('info'),
                Grid::make(['default' => 1, 'md' => 3])->schema([
                    Select::make('default_currency')->label(Fields::label('default_currency'))->options(Currency::class)->required()->selectablePlaceholder(false),
                    Toggle::make('change_khr_first')->label(__('settings.currency.change_khr_first'))->inline(false),
                ]),
            ]);
    }

    private function telegramSection(): Section
    {
        return Section::make(__('settings.telegram.title'))->id('telegram')
            ->description(__('settings.telegram.desc'))
            ->schema([
                Repeater::make('telegramSettings')->hiddenLabel()
                    ->relationship()
                    ->addActionLabel(__('settings.telegram.add'))
                    ->defaultItems(0)
                    ->reorderable(false)
                    ->itemLabel(fn (array $state): string => (Branch::query()->find($state['branch_id'] ?? null)->name ?? '').' · '.($state['chat_id'] ?? ''))
                    ->extraItemActions([
                        Action::make('sendTest')->label(__('office.telegram.send_test'))->icon(Heroicon::OutlinedPaperAirplane)
                            ->action(fn (array $arguments, Repeater $component) => $this->sendTest($component->getRawItemState($arguments['item']))),
                    ])
                    ->schema([
                        Grid::make(['default' => 1, 'md' => 3])->schema([
                            Select::make('branch_id')->label(Fields::label('branch'))
                                ->options(fn (): array => Branch::query()->orderBy('name')->pluck('name', 'id')->all())
                                ->required()->distinct(),
                            TextInput::make('chat_id')->label(__('settings.telegram.recipient'))
                                ->helperText(__('office.telegram.chat_id_hint'))
                                ->required()->maxLength(64)->regex('/^(-?\d+|@[A-Za-z0-9_]{5,})$/'),
                            TimePicker::make('daily_summary_time')->label(__('settings.telegram.send_at'))->seconds(false)->required()->default('21:00'),
                        ]),
                        Text::make(__('settings.telegram.always'))->color('gray'),
                        CheckboxList::make('include')->hiddenLabel()
                            ->options([
                                'comparison' => __('settings.telegram.comparison'),
                                'low_stock' => __('settings.telegram.low_stock'),
                                'variances' => __('settings.telegram.variances'),
                                'refunds' => __('settings.telegram.refunds'),
                            ])
                            ->descriptions(['variances' => __('settings.telegram.variances_help')])
                            ->formatStateUsing(fn (mixed $state): array => is_array($state) ? $state : TelegramSetting::PARTS)
                            ->columns(2),
                        Toggle::make('enabled')->label(Fields::label('enabled'))->default(true),
                    ]),
            ]);
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            Form::make([EmbeddedSchema::make('form')])
                ->id('form')
                ->livewireSubmitHandler('save')
                ->footer([
                    Actions::make([
                        Action::make('save')->label(__('filament-panels::resources/pages/edit-record.form.actions.save.label'))->submit('save'),
                        Action::make('discard')->label(__('products.edit.discard'))->color('gray')->action(fn () => $this->mount()),
                    ])->sticky(),
                ]),
        ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        $tenant = $this->tenant();
        $data = $this->form->getState();
        $user = auth()->user();

        $rateChanged = null;
        DB::transaction(function () use ($tenant, $data, $user, &$rateChanged): void {
            $vat = (bool) ($data['vat_registered'] ?? false);
            $logo = $data['logo'] ?? null;

            if ($tenant->logo_path !== null && $tenant->logo_path !== $logo) {
                Storage::disk('public')->delete($tenant->logo_path);
            }

            $tenant->update([
                'name' => $data['name'],
                'name_km' => $data['name_km'] ?? null,
                'business_type' => $data['business_type'],
                'timezone' => $data['timezone'],
                'logo_path' => is_string($logo) ? $logo : null,
                'cashier_discount_limit_bp' => $data['cashier_discount_limit_bp'],
                'vat_registered' => $vat,
                'tax_rate_bp' => $vat ? $data['tax_rate_bp'] : 0,
                'tax_inclusive' => $vat ? (bool) (int) $data['tax_inclusive'] : $tenant->tax_inclusive,
                'vat_tin' => $vat ? ($data['vat_tin'] ?? null) : $tenant->vat_tin,
                'legal_name' => $vat ? ($data['legal_name'] ?? null) : $tenant->legal_name,
                'tax_address' => $vat ? ($data['tax_address'] ?? null) : $tenant->tax_address,
                'service_charge_bp' => ($this->data['service_on'] ?? false) ? $data['service_charge_bp'] : 0,
                'khr_rounding_unit' => $data['khr_rounding_unit'],
                'khr_rounding_mode' => $data['khr_rounding_mode'],
                'default_currency' => $data['default_currency'],
                'change_khr_first' => (bool) ($data['change_khr_first'] ?? false),
                'locale' => $data['locale'],
                'preferences' => array_replace($tenant->preferences ?? [], [
                    'office_locale' => $data['office_locale'],
                    'names_first' => $data['names_first'],
                ]),
                'receipt' => array_replace($tenant->receipt ?? [], ['language' => $data['receipt_language']]),
            ]);

            $rate = (int) $data['rate'];
            $before = $this->currentRate()?->usd_to_khr;
            if ($rate !== $before) {
                ExchangeRate::query()->create(['usd_to_khr' => $rate, 'effective_from' => Date::now(), 'created_by' => $user?->getAuthIdentifier()]);
                $rateChanged = ['rate' => $rate, 'before' => $before];
            }

            $this->form->model($tenant)->saveRelationships();
            app(AuditLogger::class)->log('settings.changed', $tenant, $user);
        });

        if ($rateChanged !== null) {
            $this->rateSavedToast($rateChanged['rate'], $rateChanged['before']);

            return;
        }

        Notification::make()->title(__('settings.saved'))->success()->send();
    }

    /** BO-States "Saved · toast with undo": the new rate, how many registers have it, and Undo. */
    private function rateSavedToast(int $rate, ?int $before): void
    {
        $devices = Device::query()->whereNull('revoked_at')->whereNotNull('paired_at')->get();
        $online = $devices->filter(fn (Device $d): bool => $d->isOnline())->count();

        Notification::make()
            ->title(__('settings.currency.saved_title', ['rate' => number_format($rate)]))
            ->body($devices->isEmpty() ? __('settings.currency.saved_no_devices') : __('settings.currency.saved_devices', [
                'online' => $online, 'total' => $devices->count(), 'offline' => $devices->count() - $online,
            ]))
            ->success()
            ->persistent()
            ->actions($before === null ? [] : [
                Action::make('undoRate')->label(__('settings.currency.undo'))->link()
                    ->dispatch('undo-rate', ['rate' => $rate, 'before' => $before])
                    ->close(),
            ])
            ->send();
    }

    /** Undo puts the previous rate back as a new rate, so the history stays complete. */
    #[On('undo-rate')]
    public function undoRate(int $rate, int $before): void
    {
        abort_unless(static::canAccess(), 403);

        if ($this->currentRate()?->usd_to_khr !== $rate || $before < 1000) {
            return;
        }

        ExchangeRate::query()->create(['usd_to_khr' => $before, 'effective_from' => Date::now(), 'created_by' => auth()->id()]);
        $this->data['rate'] = $before;
        Notification::make()->title(__('settings.currency.undone', ['rate' => number_format($before)]))->success()->send();
    }

    public function khqrAction(): Action
    {
        $khqr = $this->tenant()->khqr;

        return Action::make('khqr')
            ->label($khqr === null ? __('settings.khqr.set_up') : __('settings.khqr.change'))
            ->color('gray')->size('sm')
            ->modalHeading(__('settings.khqr.title'))
            ->modalDescription(config('payments.khqr_gateway') === 'payway' ? __('settings.khqr.connect_hint') : __('onboarding.khqr.not_live'))
            ->fillForm(fn (): array => [
                'method' => $khqr['method'] ?? KhqrMethod::Bakong->value,
                'account_id' => $khqr['account_id'] ?? '',
                'merchant_name' => $khqr['merchant_name'] ?? $this->tenant()->name,
                'currencies' => $khqr['currencies'] ?? ['usd', 'khr'],
                'expiry' => (string) ($khqr['expiry_minutes'] ?? 5),
            ])
            ->schema([
                Select::make('method')->label(__('onboarding.khqr.title'))->options(KhqrMethod::class)->required()->selectablePlaceholder(false),
                TextInput::make('account_id')->label(__('onboarding.khqr.account_id'))->helperText(__('onboarding.khqr.account_help'))->required()->maxLength(64),
                TextInput::make('merchant_name')->label(__('onboarding.khqr.merchant_name'))->helperText(__('onboarding.khqr.merchant_help'))->required()->maxLength(25),
                CheckboxList::make('currencies')->label(__('onboarding.khqr.accept_in'))->options(['usd' => 'USD ($)', 'khr' => 'KHR (៛)'])->required()->columns(2),
                Select::make('expiry')->label(__('onboarding.khqr.expires'))
                    ->options(array_combine(array_map('strval', SaveKhqrSettings::EXPIRY_MINUTES), array_map(fn (int $m): string => __('settings.khqr.minutes', ['n' => $m]), SaveKhqrSettings::EXPIRY_MINUTES)))
                    ->required()->selectablePlaceholder(false),
            ])
            ->action(function (array $data): void {
                app(SaveKhqrSettings::class)->handle(
                    $this->tenant(),
                    $data['method'] instanceof KhqrMethod ? $data['method'] : KhqrMethod::from((string) $data['method']),
                    (string) $data['account_id'],
                    (string) $data['merchant_name'],
                    array_values((array) $data['currencies']),
                    (int) $data['expiry'],
                );
                Notification::make()->title(__('settings.khqr.saved'))->success()->send();
            });
    }

    /** The shop's own ABA PayWay account: what makes KHQR live. */
    public function paywayAction(): Action
    {
        $connected = $this->tenant()->payway_credentials !== null;

        return Action::make('payway')
            ->label($connected ? __('settings.khqr.payway_change') : __('settings.khqr.connect'))
            ->color($connected ? 'gray' : 'primary')->size('sm')
            ->modalHeading(__('settings.khqr.payway_title'))
            ->modalDescription(__('settings.khqr.connect_body'))
            ->modalSubmitActionLabel(__('settings.khqr.connect_submit'))
            ->fillForm(fn (): array => ['merchant_id' => $this->tenant()->payway_credentials['merchant_id'] ?? '', 'api_key' => ''])
            ->schema([
                TextInput::make('merchant_id')->label(__('settings.khqr.merchant_id'))->helperText(__('settings.khqr.merchant_id_help'))
                    ->required()->maxLength(32)->regex('/^[A-Za-z0-9_.-]+$/'),
                TextInput::make('api_key')->label(__('settings.khqr.api_key'))
                    ->helperText($connected ? __('settings.khqr.api_key_keep') : __('settings.khqr.api_key_help'))
                    ->password()->revealable()->required(! $connected)->maxLength(255),
            ])
            ->action(function (array $data, Action $action): void {
                $error = app(ConnectPayWay::class)->handle($this->tenant(), (string) $data['merchant_id'], (string) ($data['api_key'] ?? ''));

                if ($error !== null) {
                    Notification::make()->title(__('settings.khqr.test_failed'))->body($error)->danger()->send();
                    $action->halt();
                }

                Notification::make()->title(__('settings.khqr.connected_toast'))->success()->send();
            });
    }

    public function paywayDisconnectAction(): Action
    {
        return Action::make('paywayDisconnect')
            ->label(__('settings.khqr.payway_disconnect'))
            ->color('danger')->link()
            ->requiresConfirmation()
            ->modalHeading(__('settings.khqr.payway_disconnect'))
            ->modalDescription(__('settings.khqr.payway_disconnect_body'))
            ->visible(fn (): bool => $this->tenant()->payway_credentials !== null)
            ->action(function (): void {
                app(ConnectPayWay::class)->disconnect($this->tenant());
                Notification::make()->title(__('settings.khqr.payway_disconnected'))->success()->send();
            });
    }

    public function khqrDisconnectAction(): Action
    {
        return Action::make('khqrDisconnect')
            ->label(__('settings.khqr.disconnect'))
            ->color('danger')->link()
            ->requiresConfirmation()
            ->modalHeading(__('settings.khqr.disconnect'))
            ->modalDescription(__('settings.khqr.disconnect_body'))
            ->visible(fn (): bool => $this->tenant()->khqr !== null)
            ->action(function (): void {
                $tenant = $this->tenant();
                $tenant->update(['khqr' => null, 'payway_credentials' => null]);
                app(AuditLogger::class)->log('khqr.disconnected', $tenant, auth()->user());
                Notification::make()->title(__('settings.khqr.disconnected'))->success()->send();
            });
    }

    private function khqrBadge(): Text
    {
        if ($this->tenant()->payway_credentials !== null) {
            return Text::make(__('settings.khqr.payway_connected'))->badge()->color('success')->icon(Heroicon::CheckCircle);
        }

        $set = $this->tenant()->khqr !== null;

        return Text::make($set ? __('settings.khqr.saved') : __('settings.khqr.not_set'))
            ->badge()->color($set ? 'info' : 'gray')->icon($set ? Heroicon::Check : null);
    }

    /** @return array<string, mixed> */
    private function khqrData(): array
    {
        $last = DB::table('payments')
            ->where('tenant_id', $this->tenant()->id)
            ->where('method', 'khqr')
            ->where('status', 'confirmed')
            ->max('confirmed_at');

        return [
            'khqr' => $this->tenant()->khqr,
            'last' => $last !== null ? Date::parse($last)->setTimezone($this->tenant()->timezone) : null,
            'payway' => $this->tenant()->payway_credentials['merchant_id'] ?? null,
            'paywayOffered' => config('payments.khqr_gateway') === 'payway',
        ];
    }

    /** @param  array<string, mixed>|null  $state */
    private function sendTest(?array $state): void
    {
        $branch = Branch::query()->find($state['branch_id'] ?? null);
        $chat = (string) ($state['chat_id'] ?? '');

        if ($branch === null || $chat === '') {
            return;
        }

        try {
            app(TelegramClient::class)->sendMessage($chat, e(__('telegram.test_message', [
                'shop' => $this->tenant()->name,
                'branch' => $branch->name,
            ], $this->tenant()->locale)));

            Notification::make()->success()->title(__('office.telegram.test_sent'))->send();
        } catch (RuntimeException) {
            Notification::make()->danger()->title(__('office.telegram.test_failed'))->send();
        }
    }

    private function currentRate(): ?ExchangeRate
    {
        return ExchangeRate::query()->with('creator:id,name')
            ->where('effective_from', '<=', Date::now())
            ->orderByDesc('effective_from')->orderByDesc('id')
            ->first();
    }

    private function rateNote(int $rate): ?string
    {
        $current = $this->currentRate();

        if ($current === null) {
            return null;
        }

        $date = $current->effective_from->setTimezone($this->tenant()->timezone)->translatedFormat('j M');
        $by = $current->creator === null
            ? __('settings.currency.set_on', ['date' => $date])
            : __('settings.currency.set_by', ['name' => $current->creator->name, 'date' => $date]);

        return $rate !== $current->usd_to_khr
            ? __('settings.currency.was', ['rate' => number_format($current->usd_to_khr), 'by' => $by])
            : $by;
    }

    /** "Iced Latte will show $2.25 · ៛9,100 (was ៛9,000)" for an item priced in dollars only. */
    private function ratePreview(Get $get): string
    {
        $item = Product::query()->where('active', true)->whereNull('price_khr')->where('price_usd_cents', '>', 0)->orderBy('sort')->orderBy('id')->first();
        $rate = (int) $get('rate');

        if ($item === null || $rate < 1000) {
            return __('settings.currency.preview_note');
        }

        $mode = $get('khr_rounding_mode');
        $rounding = new KhrRounding((int) $get('khr_rounding_unit'), $mode instanceof RoundingMode ? $mode : (RoundingMode::tryFrom((string) $mode) ?? RoundingMode::HalfUp));
        $now = MoneyFormatter::dual($item->price_usd_cents, Rate::of($rate), $rounding);
        $current = $this->currentRate()?->usd_to_khr;
        $name = (string) $item->translate('name');

        $line = $current !== null && $current !== $rate
            ? __('settings.currency.preview', ['item' => $name, 'price' => $now, 'before' => MoneyFormatter::khr($rounding->apply((int) round($item->price_usd_cents * $current / 100)))])
            : __('settings.currency.preview_same', ['item' => $name, 'price' => $now]);

        return $line.' '.__('settings.currency.preview_note');
    }

    private function tenant(): Tenant
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->tenant instanceof Tenant, 403);

        return $user->tenant;
    }
}
