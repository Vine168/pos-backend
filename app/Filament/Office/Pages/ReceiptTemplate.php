<?php

declare(strict_types=1);

namespace App\Filament\Office\Pages;

use App\Filament\Office\Clusters\SettingsCluster;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\Product;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Actions;
use Filament\Schemas\Components\EmbeddedSchema;
use Filament\Schemas\Components\Form;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Storage;

/**
 * BO-Receipt: what the POS prints after a sale, with a live 58 / 80 mm preview.
 *
 * @property-read Schema $form
 */
class ReceiptTemplate extends Page
{
    protected static string|BackedEnum|null $navigationIcon = null;

    protected static ?int $navigationSort = 11;

    protected static ?string $slug = 'receipt';

    protected static ?string $cluster = SettingsCluster::class;

    /** @var array<string, mixed>|null */
    public ?array $data = [];

    public static function getNavigationLabel(): string
    {
        return __('settings.nav.receipt');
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
        $settings = $this->tenant()->receiptSettings();
        $settings['paper_width'] = (string) $settings['paper_width'];

        $this->form->fill($settings);
    }

    public function form(Schema $schema): Schema
    {
        $vat = (bool) $this->tenant()->vat_registered;

        return $schema->statePath('data')->components([
            Grid::make(['default' => 1, 'lg' => 5])->schema([
                Section::make(__('settings.receipt.title'))->description(__('settings.receipt.desc'))
                    ->columnSpan(['lg' => 3])
                    ->schema([
                        Grid::make(2)->schema([
                            Select::make('paper_width')->label(__('settings.receipt.paper'))->options(['58' => '58 mm', '80' => '80 mm'])->required()->live()->selectablePlaceholder(false),
                            Select::make('language')->label(__('settings.receipt.language'))
                                ->options(['km_en' => __('settings.language.km_en'), 'km' => 'ខ្មែរ', 'en' => 'English'])->required()->live()->selectablePlaceholder(false),
                        ]),
                        Toggle::make('show_logo')->label(__('settings.receipt.show_logo'))->live(),
                        Toggle::make('show_rate')->label(__('settings.receipt.show_rate'))->live(),
                        Toggle::make('show_riel')->label(__('settings.receipt.show_riel'))->live(),
                        Toggle::make('show_vat')->label(__('settings.receipt.show_vat'))->live()
                            ->helperText($vat ? null : __('settings.receipt.show_vat_help'))->disabled(! $vat),
                        Toggle::make('show_modifiers')->label(__('settings.receipt.show_modifiers'))->live(),
                        Textarea::make('footer')->label(__('settings.receipt.footer'))->helperText(__('settings.receipt.footer_help'))
                            ->rows(2)->maxLength(120)->live(debounce: 400)
                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                if (is_string($value) && count(preg_split('/\R/', trim($value)) ?: []) > 2) {
                                    $fail(__('settings.receipt.footer_lines'));
                                }
                            }),
                    ]),
                Section::make(fn (): string => __('settings.receipt.preview', ['width' => $this->data['paper_width'] ?? 58]))
                    ->columnSpan(['lg' => 2])
                    ->afterHeader([
                        Action::make('printTest')->label(__('settings.receipt.print_test'))->color('gray')->size('sm')
                            ->alpineClickHandler('window.print()'),
                    ])
                    ->schema([View::make('pos.office.settings.receipt-preview')->viewData(fn (): array => $this->preview())]),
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
        $receipt = array_intersect_key($data, Tenant::RECEIPT_DEFAULTS);
        $receipt['paper_width'] = (int) $receipt['paper_width'] === 80 ? 80 : 58;
        $receipt['footer'] = filled($receipt['footer'] ?? null) ? trim((string) $receipt['footer']) : null;

        foreach (['show_logo', 'show_rate', 'show_riel', 'show_vat', 'show_modifiers'] as $key) {
            $receipt[$key] = (bool) ($data[$key] ?? $tenant->receiptSettings()[$key]);
        }

        $tenant->update(['receipt' => array_replace($tenant->receipt ?? [], $receipt)]);
        app(AuditLogger::class)->log('settings.receipt_changed', $tenant, auth()->user());

        Notification::make()->title(__('settings.saved'))->success()->send();
    }

    /** @return array<string, mixed> */
    private function preview(): array
    {
        $tenant = $this->tenant();
        $state = array_replace($tenant->receiptSettings(), $this->data ?? []);
        $language = (string) $state['language'];
        $paper = $language === 'en' ? 'en' : 'km';
        $branch = Branch::query()->orderBy('id')->first();
        $rate = ExchangeRate::current()->usd_to_khr ?? (int) config('pos.default_usd_to_khr');

        $lines = Product::query()->where('active', true)->where('price_usd_cents', '>', 0)->orderBy('sort')->orderBy('id')->limit(2)->get()
            ->values()
            ->map(fn (Product $p, int $i): array => [
                'qty' => $i === 0 ? 2 : 1,
                'name' => (string) $p->translate('name', $language === 'en' ? 'en' : ($tenant->preference('names_first') === 'en' ? 'en' : 'km')),
                'second' => $language === 'km_en' ? (string) $p->translate('name', $tenant->preference('names_first') === 'en' ? 'km' : 'en') : null,
                'cents' => $p->price_usd_cents * ($i === 0 ? 2 : 1),
            ])->all();

        if ($lines === []) {
            $lines = [['qty' => 1, 'name' => __('settings.receipt.sample'), 'second' => null, 'cents' => 175]];
        }

        $total = array_sum(array_column($lines, 'cents'));

        return [
            'state' => $state,
            'paper' => $paper,
            'tenant' => $tenant,
            'logo' => $tenant->logo_path !== null ? Storage::disk('public')->url($tenant->logo_path) : null,
            'branch' => $branch,
            'lines' => $lines,
            'total' => $total,
            'riel' => $tenant->khrRounding()->apply((int) round($total * $rate / 100)),
            'rate' => $rate,
            'vat' => $tenant->vat_registered && $tenant->tax_rate_bp > 0 && (bool) $state['show_vat'],
            'footer' => $branch !== null && filled($branch->receipt_footer) ? $branch->receipt_footer : ($state['footer'] ?? null),
        ];
    }

    private function tenant(): Tenant
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->tenant instanceof Tenant, 403);

        return $user->tenant;
    }
}
