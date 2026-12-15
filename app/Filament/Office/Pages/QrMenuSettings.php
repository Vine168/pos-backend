<?php

declare(strict_types=1);

namespace App\Filament\Office\Pages;

use App\Enums\Module;
use App\Filament\Office\Clusters\SettingsCluster;
use App\Filament\Office\Resources\Branches\BranchResource;
use App\Filament\Office\Resources\Products\ProductResource;
use App\Filament\Office\Resources\QrCodes\QrCodeResource;
use App\Models\Branch;
use App\Models\Order;
use App\Models\Product;
use App\Models\QrCode;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\QrMenu\QrOrdering;
use App\Services\Time\OpeningHours;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\CheckboxList;
use Filament\Forms\Components\ColorPicker;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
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
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * BO-QR-Settings: how the QR menu takes orders, per branch, with a live preview.
 *
 * @property-read Schema $form
 */
class QrMenuSettings extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?int $navigationSort = 18;

    protected static ?string $slug = 'qr-menu';

    protected static ?string $cluster = SettingsCluster::class;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('settings.nav.qr');
    }

    /**
     * The codes list belongs to this item in the settings menu.
     *
     * @param  array<mixed>  $urlParameters
     */
    public static function getNavigationItems(array $urlParameters = []): array
    {
        return [
            NavigationItem::make(static::getNavigationLabel())
                ->url(static::getUrl($urlParameters))
                ->sort(static::getNavigationSort())
                ->isActiveWhen(fn (): bool => request()->routeIs(static::getRouteName(), QrCodeResource::getRouteBaseName().'.*')),
        ];
    }

    public function getTitle(): string
    {
        return __('settings.qr.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        return $this->tenant()->name;
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isOwner() && $user->tenant?->hasModule(Module::QrMenu) === true;
    }

    protected function getHeaderActions(): array
    {
        return [Action::make('codes')->label(__('settings.qr.codes'))->color('gray')->url(QrCodeResource::getUrl())];
    }

    public function mount(): void
    {
        $settings = QrOrdering::settings($this->tenant());

        $this->form->fill([
            ...$settings,
            'languages' => array_values(array_diff($settings['languages'], ['km'])),
            'auto_reject_minutes' => (string) ($settings['auto_reject_minutes'] ?? '0'),
            'stop_before_close' => (string) $settings['stop_before_close'],
            'branches' => Branch::query()->orderBy('name')->get()
                ->mapWithKeys(fn (Branch $b): array => ['b'.$b->id => $b->qr_ordering && QrCode::query()->where('branch_id', $b->id)->exists()])
                ->all(),
        ]);
    }

    public function form(Schema $schema): Schema
    {
        $branches = Branch::query()->with('tenant')->orderBy('name')->get();

        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'lg' => 5])->schema([
                Grid::make(1)->columnSpan(['lg' => 3])->schema([
                    Section::make(__('settings.qr.by_branch'))->description(__('settings.qr.by_branch_desc'))
                        ->schema($branches->map(fn (Branch $b): Toggle => Toggle::make('branches.b'.$b->id)
                            ->label($b->name)
                            ->helperText($this->branchLine($b)))->all()),
                    Section::make(__('settings.qr.payment'))->schema([
                        Radio::make('pay_mode')->hiddenLabel()
                            ->options(['now' => __('settings.qr.pay_now'), 'counter' => __('settings.qr.pay_counter')])
                            ->descriptions(['now' => __('settings.qr.pay_now_desc'), 'counter' => __('settings.qr.pay_counter_desc')])
                            // KHQR is not live: paying by QR before the order goes through cannot be offered yet.
                            ->disableOptionWhen(fn (string $value): bool => $value === 'now')
                            ->required(),
                    ]),
                    Section::make(__('settings.qr.accepting'))->schema([
                        Radio::make('accept_mode')->hiddenLabel()
                            ->options(['manual' => __('settings.qr.manual'), 'auto' => __('settings.qr.auto')])
                            ->descriptions(['manual' => __('settings.qr.manual_desc'), 'auto' => __('settings.qr.auto_desc')])
                            ->required()->live(),
                        Select::make('auto_reject_minutes')->label(__('settings.qr.auto_reject'))->helperText(__('settings.qr.auto_reject_help'))
                            ->options(['0' => __('settings.qr.auto_reject_off')] + collect([5, 10, 15])->mapWithKeys(fn (int $n): array => [(string) $n => __('settings.qr.after_minutes', ['n' => $n])])->all())
                            ->selectablePlaceholder(false)
                            ->visible(fn (Get $get): bool => $get('accept_mode') === 'manual'),
                    ]),
                    Section::make(__('settings.qr.hours'))->schema([
                        Text::make(__('settings.qr.ordering_hours'))->weight('semibold'),
                        ...$branches->map(fn (Branch $b): Text => Text::make($b->name.': '.$this->hoursLine($b))->color('gray'))->all(),
                        Actions::make([Action::make('changeHours')->label(__('settings.qr.change_hours'))->link()->url(BranchResource::getUrl())]),
                        Select::make('stop_before_close')->label(__('settings.qr.stop_before'))
                            ->options(['0' => __('settings.qr.at_close')] + collect([15, 30, 60])->mapWithKeys(fn (int $n): array => [(string) $n => __('settings.qr.before_close', ['n' => $n])])->all())
                            ->selectablePlaceholder(false),
                        CheckboxList::make('languages')->label(__('settings.qr.languages'))
                            // Khmer is always on; only the other two are a choice.
                            ->options(['en' => 'English', 'zh' => '中文'])
                            ->helperText(__('settings.qr.km_always'))
                            ->columns(3)->live(),
                        Text::make(fn (Get $get): string => $this->missingChinese())
                            ->color('warning')
                            ->visible(fn (Get $get): bool => in_array('zh', (array) $get('languages'), true) && $this->missingChinese() !== ''),
                        Actions::make([Action::make('fillChinese')->label(__('settings.qr.fill_in'))->link()->url(ProductResource::getUrl())])
                            ->visible(fn (Get $get): bool => in_array('zh', (array) $get('languages'), true) && $this->missingChinese() !== ''),
                    ]),
                    Section::make(__('settings.qr.look'))->description(__('settings.qr.look_desc'))->schema([
                        View::make('pos.office.settings.qr-logo')->viewData(fn (): array => [
                            'logo' => $this->tenant()->logo_path !== null ? Storage::disk('public')->url($this->tenant()->logo_path) : null,
                            'url' => BusinessSettings::getUrl().'#business',
                        ]),
                        ColorPicker::make('accent')->label(__('settings.qr.accent'))->regex('/^#[0-9A-Fa-f]{6}$/')->live()
                            ->helperText(function (Get $get): ?string {
                                $accent = (string) $get('accent');
                                if (! preg_match('/^#[0-9A-Fa-f]{6}$/', $accent)) {
                                    return null;
                                }
                                $used = QrOrdering::usableAccent($accent);

                                return strcasecmp($used, $accent) !== 0 ? __('settings.qr.accent_dark', ['color' => strtoupper($accent), 'used' => $used]) : null;
                            }),
                    ]),
                ]),
                Section::make(__('settings.qr.preview'))->columnSpan(['lg' => 2])
                    ->schema([View::make('pos.office.settings.qr-preview')->viewData(fn (): array => ['qr' => $this->previewCode()])]),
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

        $data = $this->form->getState();
        $tenant = $this->tenant();
        $minutes = (int) ($data['auto_reject_minutes'] ?? 0);

        DB::transaction(function () use ($data, $tenant, $minutes): void {
            $tenant->update(['qr_settings' => array_replace($tenant->qr_settings ?? [], [
                'pay_mode' => 'counter',
                'accept_mode' => $data['accept_mode'] === 'auto' ? 'auto' : 'manual',
                'auto_reject_minutes' => $data['accept_mode'] === 'manual' && in_array($minutes, [5, 10, 15], true) ? $minutes : null,
                'stop_before_close' => in_array((int) $data['stop_before_close'], [0, 15, 30, 60], true) ? (int) $data['stop_before_close'] : 0,
                'languages' => array_values(array_unique(['km', ...array_intersect(QrOrdering::LANGUAGES, (array) ($data['languages'] ?? []))])),
                'accent' => filled($data['accent'] ?? null) ? strtoupper((string) $data['accent']) : null,
            ])]);

            foreach (Branch::query()->get() as $branch) {
                $on = (bool) ($data['branches']['b'.$branch->id] ?? false);
                $branch->forceFill(['qr_ordering' => $on])->save();

                // "Turn on to create its codes": a branch's first code is its counter code.
                if ($on && ! QrCode::query()->where('branch_id', $branch->id)->exists()) {
                    QrCode::query()->create(['branch_id' => $branch->id, 'kind' => QrCode::KIND_COUNTER, 'label' => __('settings.qr_codes.counter_label')]);
                }
            }

            app(AuditLogger::class)->log('settings.qr_changed', $tenant, auth()->user());
        });

        Notification::make()->title(__('settings.qr.saved'))->success()->send();
    }

    private function branchLine(Branch $branch): string
    {
        $codes = QrCode::query()->where('branch_id', $branch->id)->where('active', true)->count();

        if ($codes === 0) {
            return __('settings.qr.not_set_up');
        }

        $orders = Order::query()->where('branch_id', $branch->id)->where('source', 'qr')->where('business_date', QrCodeResource::businessDate($branch))->count();

        return __('settings.qr.branch_line', [
            'codes' => trans_choice('settings.qr.n_codes', $codes, ['n' => $codes]),
            'orders' => trans_choice('settings.qr.n_orders', $orders, ['n' => $orders]),
        ]);
    }

    private function hoursLine(Branch $branch): string
    {
        $hours = $branch->hours();

        if ($hours->isUnset()) {
            return __('settings.qr.always_open');
        }

        $label = $hours->label(OpeningHours::dayOf(Date::now()->setTimezone($branch->effectiveTimezone())));

        return $label === null ? __('settings.qr.closed_today') : __('settings.qr.same_as_branch', ['hours' => $label]);
    }

    private function missingChinese(): string
    {
        $total = Product::query()->where('active', true)->where('show_on_qr_menu', true)->count();
        $missing = Product::query()->where('active', true)->where('show_on_qr_menu', true)
            ->where(fn ($q) => $q->whereNull('name->zh')->orWhere('name->zh', ''))->count();

        return $missing === 0 ? '' : __('settings.qr.missing_zh', ['missing' => $missing, 'total' => $total]);
    }

    private function previewCode(): ?QrCode
    {
        return QrCode::query()->where('active', true)->orderByRaw("case when kind = 'table' then 0 else 1 end")->orderBy('id')->first();
    }

    private function tenant(): Tenant
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->tenant instanceof Tenant, 403);

        return $user->tenant;
    }
}
