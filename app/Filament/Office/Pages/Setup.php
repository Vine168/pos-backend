<?php

declare(strict_types=1);

namespace App\Filament\Office\Pages;

use App\Actions\Onboarding\AddStarterProducts;
use App\Actions\Onboarding\ChooseBusinessType;
use App\Actions\Onboarding\SaveCurrencySettings;
use App\Actions\Onboarding\SaveKhqrSettings;
use App\Actions\Onboarding\SavePrinter;
use App\Actions\Onboarding\SaveShopDetails;
use App\Actions\Onboarding\SetUpQrMenu;
use App\Enums\BusinessType;
use App\Enums\Currency;
use App\Enums\KhqrMethod;
use App\Enums\Module;
use App\Enums\PrinterConnection;
use App\Enums\PrinterRole;
use App\Enums\QrAcceptMode;
use App\Enums\QrPayMode;
use App\Models\Branch;
use App\Models\ExchangeRate;
use App\Models\Printer;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Money\ExchangeRate as Rate;
use App\Services\Money\KhrRounding;
use App\Services\Money\Money;
use App\Services\Money\MoneyFormatter;
use App\Services\Onboarding\SampleMenus;
use App\Services\Onboarding\SetupWizard;
use Filament\Facades\Filament;
use Filament\Pages\Page;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The 7-step setup wizard a self-signed-up owner goes through (ONB-Type … ONB-QR).
 * Each step saves through its own action; optional steps can be skipped.
 */
class Setup extends Page
{
    use WithFileUploads;

    protected static string $layout = 'filament-panels::components.layout.base';

    protected string $view = 'pos.setup.wizard';

    protected static ?string $slug = 'setup';

    protected static bool $shouldRegisterNavigation = false;

    public string $step = 'type';

    // 1 · Business type
    public string $businessType = 'cafe';

    // 2 · Shop details
    public string $shopName = '';

    public string $shopNameKm = '';

    public string $branchName = '';

    public string $shopPhone = '';

    public string $address = '';

    public string $province = 'phnom_penh';

    public bool $vat = false;

    /** @var TemporaryUploadedFile|null */
    public $logo = null;

    // 3 · Currency & rate
    public string $currency = 'usd';

    public string $rate = '4000';

    public int $rounding = 100;

    public bool $changeKhrFirst = true;

    // 4 · KHQR
    public string $khqrMethod = 'bakong';

    public string $accountId = '';

    public string $merchantName = '';

    /** @var list<string> */
    public array $khqrCurrencies = ['usd', 'khr'];

    public int $expiry = 5;

    // 5 · Products
    public string $productMode = 'sample';

    /** @var array<string, bool> */
    public array $keep = [];

    /** @var array<string, string> dollars as typed, e.g. "2.25" */
    public array $prices = [];

    public bool $showAll = false;

    // 6 · Printer
    public bool $addingPrinter = false;

    public string $printerName = '';

    public string $printerIp = '';

    public int $paperWidth = 80;

    public string $printerRole = 'receipts';

    public bool $autoPrint = true;

    // 7 · QR menu
    public bool $qrOn = true;

    public string $payMode = 'counter';

    public string $acceptMode = 'manual';

    public int $tableCount = 10;

    public bool $counterQr = true;

    public ?string $notice = null;

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isOwner();
    }

    public function getTitle(): string|Htmlable
    {
        return __('onboarding.wizard.title');
    }

    public function mount(): void
    {
        $tenant = $this->tenant();
        if (! SetupWizard::needsSetup($tenant)) {
            $this->redirect(Filament::getUrl());

            return;
        }

        $this->step = SetupWizard::currentStep($tenant);
        $this->fillFromTenant($tenant);
    }

    public function setLocale(string $locale): void
    {
        if (in_array($locale, ['km', 'en'], true)) {
            /** @var User $user */
            $user = auth()->user();
            $user->update(['locale' => $locale]);
            session(['pos.locale' => $locale]);
        }

        $this->redirect(static::getUrl());
    }

    public function goTo(string $step): void
    {
        $tenant = $this->tenant();
        $index = array_search($step, SetupWizard::STEPS, true);
        $current = array_search(SetupWizard::currentStep($tenant), SetupWizard::STEPS, true);

        // Any step already reached can be revisited.
        if ($index !== false && $index <= $current) {
            $this->step = $step;
            $this->notice = null;
            $this->resetValidation();
        }
    }

    public function back(): void
    {
        $index = (int) array_search($this->step, SetupWizard::STEPS, true);
        if ($index > 0) {
            $this->step = SetupWizard::STEPS[$index - 1];
            $this->notice = null;
            $this->resetValidation();
        }
    }

    public function skip(): void
    {
        if (in_array($this->step, ['type', 'shop'], true)) {
            return;
        }

        $tenant = $this->tenant();
        if (! SetupWizard::isDone($tenant, $this->step)) {
            SetupWizard::skip($tenant, $this->step);
        }
        $this->advance();
    }

    public function continue(): void
    {
        $this->notice = null;
        $tenant = $this->tenant();

        $saved = match ($this->step) {
            'type' => $this->saveType($tenant),
            'shop' => $this->saveShop($tenant),
            'currency' => $this->saveCurrency($tenant),
            'khqr' => $this->saveKhqr($tenant),
            'products' => $this->saveProducts($tenant),
            'printer' => $this->savePrinterStep($tenant),
            'qr' => $this->saveQr($tenant),
            default => false,
        };

        if ($saved) {
            $this->advance();
        }
    }

    public function addPrinter(SavePrinter $save): void
    {
        $this->validate([
            'printerName' => ['required', 'string', 'max:64'],
            'printerIp' => ['required', 'ip'],
            'paperWidth' => ['required', 'in:58,80'],
            'printerRole' => ['required', 'in:receipts,kitchen,both'],
        ], attributes: ['printerName' => __('onboarding.printer.name'), 'printerIp' => __('onboarding.printer.ip')]);

        $save->handle($this->firstBranch(), $this->printerName, PrinterConnection::Wifi, $this->printerIp, $this->paperWidth, PrinterRole::from($this->printerRole), $this->autoPrint);

        $this->reset('printerName', 'printerIp', 'addingPrinter');
    }

    public function removePrinter(int $id): void
    {
        Printer::query()->whereKey($id)->delete();
    }

    // ----- view data -----

    /** @return list<array{key: string, name: string, sub: string, state: string, reachable: bool}> */
    public function steps(): array
    {
        $tenant = $this->tenant();
        $current = SetupWizard::currentStep($tenant);

        return array_map(function (string $step) use ($tenant, $current): array {
            $done = SetupWizard::isDone($tenant, $step);
            $state = $step === $this->step ? 'now' : ($done ? 'done' : (SetupWizard::isSkipped($tenant, $step) ? 'skipped' : 'todo'));

            return [
                'key' => $step,
                'name' => __('onboarding.wizard.steps.'.$step),
                'sub' => $this->stepSummary($tenant, $step, $state),
                'state' => $state,
                'reachable' => array_search($step, SetupWizard::STEPS, true) <= array_search($current, SetupWizard::STEPS, true),
            ];
        }, SetupWizard::STEPS);
    }

    public function progressPercent(): int
    {
        $tenant = $this->tenant();
        $finished = count(array_filter(SetupWizard::STEPS, fn (string $s): bool => SetupWizard::isDone($tenant, $s) || SetupWizard::isSkipped($tenant, $s)));

        return (int) round($finished / count(SetupWizard::STEPS) * 100);
    }

    public function minutesLeft(): int
    {
        $index = (int) array_search($this->step, SetupWizard::STEPS, true);

        return max(1, count(SetupWizard::STEPS) - $index);
    }

    public function stepNumber(): int
    {
        return (int) array_search($this->step, SetupWizard::STEPS, true) + 1;
    }

    public function shopTitle(): string
    {
        $tenant = $this->tenant();

        return SetupWizard::isDone($tenant, 'shop')
            ? __('onboarding.wizard.title_named', ['name' => $tenant->name])
            : __('onboarding.wizard.title');
    }

    public function logoUrl(): ?string
    {
        if ($this->logo instanceof TemporaryUploadedFile && $this->logo->isPreviewable()) {
            return $this->logo->temporaryUrl();
        }
        $path = $this->tenant()->logo_path;

        return $path !== null ? Storage::disk('public')->url($path) : null;
    }

    /** @return array{price: string, riel: string, total: string, paid: string, change: string, mix: ?string, rate: string} */
    public function currencyPreview(): array
    {
        $rate = Rate::of(max(1, (int) preg_replace('/\D/', '', $this->rate)));
        $rounding = new KhrRounding(in_array($this->rounding, SaveCurrencySettings::ROUNDING_UNITS, true) ? $this->rounding : 100);
        $changeCents = 1000 - 825;
        $changeKhr = $rounding->apply(Money::usdCentsToKhr($changeCents, $rate));
        $dollars = intdiv($changeCents, 100);
        $restKhr = $rounding->apply(Money::usdCentsToKhr($changeCents % 100, $rate));

        return [
            'price' => MoneyFormatter::usd(225),
            'riel' => MoneyFormatter::khr($rounding->apply(Money::usdCentsToKhr(225, $rate))),
            'total' => MoneyFormatter::usd(825),
            'paid' => MoneyFormatter::usd(1000),
            'change' => $this->changeKhrFirst ? MoneyFormatter::khr($changeKhr) : MoneyFormatter::usd($changeCents),
            'mix' => $dollars > 0 && $restKhr > 0 ? '$'.$dollars.' + '.MoneyFormatter::khr($restKhr) : null,
            'rate' => number_format($rate->khrPerUsd),
        ];
    }

    /** @return list<array{key: string, name: array{en: string, km: string}, category: string, price_usd_cents: int, sizes: bool, groups: list<string>}> */
    public function sampleItems(): array
    {
        return SampleMenus::items($this->tenant()->business_type);
    }

    /** @return array<string, array{en: string, km: string}> */
    public function sampleCategories(): array
    {
        return SampleMenus::categories($this->tenant()->business_type);
    }

    public function rielFor(string $key): string
    {
        $cents = $this->centsFrom($this->prices[$key] ?? '');
        $tenant = $this->tenant();

        return $cents === null ? '—' : MoneyFormatter::khr($tenant->khrRounding()->apply(Money::usdCentsToKhr($cents, Rate::of($this->currentRate()))));
    }

    /** @return Collection<int, Printer> */
    public function printers(): Collection
    {
        return Printer::query()->orderBy('id')->get();
    }

    public function firstBranch(): Branch
    {
        return Branch::query()->oldest('id')->firstOrFail();
    }

    public function productsAdded(): ?int
    {
        return $this->tenant()->onboarding['products_added'] ?? null;
    }

    public function isCafe(): bool
    {
        return in_array($this->tenant()->business_type, [BusinessType::Cafe, BusinessType::BubbleTea], true);
    }

    public function supportUrl(): ?string
    {
        $url = config('pos.support_url');

        return is_string($url) && $url !== '' ? $url : null;
    }

    public function qrAllowed(): bool
    {
        return SetupWizard::planAllows($this->tenant(), Module::QrMenu);
    }

    // ----- saving -----

    private function saveType(Tenant $tenant): bool
    {
        $this->validate(['businessType' => ['required', 'in:cafe,restaurant,minimart,other']]);
        app(ChooseBusinessType::class)->handle($tenant, BusinessType::from($this->businessType));
        $this->fillProducts($tenant->refresh());

        return true;
    }

    private function saveShop(Tenant $tenant): bool
    {
        $this->validate([
            'shopName' => ['required', 'string', 'max:120'],
            'shopNameKm' => ['nullable', 'string', 'max:120'],
            'branchName' => ['required', 'string', 'max:120'],
            'shopPhone' => ['nullable', 'string', 'max:32'],
            'address' => ['nullable', 'string', 'max:255'],
            'province' => ['nullable', 'string', 'in:'.implode(',', array_keys((array) trans('provinces')))],
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg', 'max:2048'],
        ], attributes: [
            'shopName' => __('onboarding.shop.name_en'), 'branchName' => __('onboarding.shop.branch'),
            'shopPhone' => __('onboarding.shop.phone'), 'logo' => __('onboarding.shop.logo'),
        ]);

        app(SaveShopDetails::class)->handle($tenant, [
            'name' => trim($this->shopName),
            'name_km' => trim($this->shopNameKm) !== '' ? trim($this->shopNameKm) : null,
            'branch_name' => trim($this->branchName),
            'phone' => trim($this->shopPhone) !== '' ? trim($this->shopPhone) : null,
            'address' => trim($this->address) !== '' ? trim($this->address) : null,
            'province' => $this->province !== '' ? $this->province : null,
            'vat_registered' => $this->vat,
        ], $this->logo instanceof TemporaryUploadedFile ? $this->logo : null);
        $this->logo = null;

        return true;
    }

    private function saveCurrency(Tenant $tenant): bool
    {
        $this->rate = (string) preg_replace('/\D/', '', $this->rate);
        $this->validate([
            'currency' => ['required', 'in:usd,khr'],
            'rate' => ['required', 'integer', 'between:1000,10000'],
            'rounding' => ['required', 'in:100,500,1000'],
        ], ['rate.*' => __('onboarding.validation.rate')]);

        app(SaveCurrencySettings::class)->handle($tenant, Currency::from($this->currency), (int) $this->rate, $this->rounding, $this->changeKhrFirst);

        return true;
    }

    private function saveKhqr(Tenant $tenant): bool
    {
        $this->validate([
            'khqrMethod' => ['required', 'in:bakong,bank,gateway'],
            'accountId' => ['required', 'string', 'max:64'],
            'merchantName' => ['required', 'string', 'max:64'],
            'khqrCurrencies' => ['required', 'array', 'min:1'],
            'khqrCurrencies.*' => ['in:usd,khr'],
            'expiry' => ['required', 'in:'.implode(',', SaveKhqrSettings::EXPIRY_MINUTES)],
        ], attributes: ['accountId' => __('onboarding.khqr.account_id'), 'merchantName' => __('onboarding.khqr.merchant_name'), 'khqrCurrencies' => __('onboarding.khqr.accept_in')]);

        app(SaveKhqrSettings::class)->handle($tenant, KhqrMethod::from($this->khqrMethod), $this->accountId, $this->merchantName, $this->khqrCurrencies, $this->expiry);

        return true;
    }

    private function saveProducts(Tenant $tenant): bool
    {
        if ($this->productMode !== 'sample' || ($tenant->onboarding['products_added'] ?? null) !== null || $this->sampleItems() === []) {
            SetupWizard::complete($tenant, 'products');

            return true;
        }

        $selected = [];
        foreach ($this->sampleItems() as $item) {
            if (! ($this->keep[$item['key']] ?? false)) {
                continue;
            }
            $cents = $this->centsFrom($this->prices[$item['key']] ?? '');
            if ($cents === null || $cents <= 0 || $cents > 1_000_000) {
                $this->addError('prices.'.$item['key'], __('validation.numeric', ['attribute' => $item['name'][app()->getLocale()] ?? $item['name']['en']]));

                return false;
            }
            $selected[$item['key']] = $cents;
        }

        $count = app(AddStarterProducts::class)->handle($tenant, $selected);
        $this->notice = __('onboarding.products.added', ['count' => $count]);

        return true;
    }

    private function savePrinterStep(Tenant $tenant): bool
    {
        Printer::query()->exists() ? SetupWizard::complete($tenant, 'printer') : SetupWizard::skip($tenant, 'printer');

        return true;
    }

    private function saveQr(Tenant $tenant): bool
    {
        if (! $this->qrOn) {
            SetupWizard::skip($tenant, 'qr');

            return true;
        }

        $this->validate([
            'payMode' => ['required', 'in:counter'],
            'acceptMode' => ['required', 'in:manual,auto'],
            'tableCount' => ['required', 'integer', 'between:0,'.SetUpQrMenu::MAX_TABLES],
        ], attributes: ['tableCount' => __('onboarding.qr.table_count')]);

        try {
            app(SetUpQrMenu::class)->handle($tenant, QrPayMode::from($this->payMode), QrAcceptMode::from($this->acceptMode), $this->tableCount, $this->counterQr);
        } catch (InvalidArgumentException) {
            $this->notice = __('onboarding.qr.plan');

            return false;
        }

        return true;
    }

    private function advance(): void
    {
        $tenant = $this->tenant()->refresh();
        $index = (int) array_search($this->step, SetupWizard::STEPS, true);

        if ($index >= count(SetupWizard::STEPS) - 1) {
            SetupWizard::finish($tenant);
            $this->redirect(Filament::getUrl());

            return;
        }

        $this->step = SetupWizard::STEPS[$index + 1];
        $this->resetValidation();
    }

    private function tenant(): Tenant
    {
        /** @var User $user */
        $user = auth()->user();

        return $user->tenant()->firstOrFail();
    }

    private function currentRate(): int
    {
        return (int) (ExchangeRate::query()->latest('effective_from')->latest('id')->value('usd_to_khr') ?? config('pos.default_usd_to_khr'));
    }

    private function centsFrom(string $dollars): ?int
    {
        $dollars = trim(str_replace(['$', ','], '', $dollars));
        if (preg_match('/^\d{1,5}(\.\d{1,2})?$/', $dollars) !== 1) {
            return null;
        }
        [$whole, $fraction] = array_pad(explode('.', $dollars), 2, '');

        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }

    private function fillFromTenant(Tenant $tenant): void
    {
        $branch = $this->firstBranch();

        $this->businessType = match ($tenant->business_type) {
            BusinessType::BubbleTea => 'cafe',
            default => $tenant->business_type->value,
        };
        $this->shopName = SetupWizard::isDone($tenant, 'shop') ? $tenant->name : '';
        $this->shopNameKm = (string) $tenant->name_km;
        $this->branchName = SetupWizard::isDone($tenant, 'shop') ? $branch->name : '';
        $this->shopPhone = (string) $branch->phone;
        $this->address = (string) $branch->address;
        $this->province = $branch->province ?? 'phnom_penh';
        $this->vat = $tenant->vat_registered;

        $this->currency = $tenant->default_currency->value;
        $this->rate = (string) $this->currentRate();
        $this->rounding = in_array($tenant->khr_rounding_unit, SaveCurrencySettings::ROUNDING_UNITS, true) ? $tenant->khr_rounding_unit : 100;
        $this->changeKhrFirst = $tenant->change_khr_first;

        $khqr = $tenant->khqr ?? [];
        $this->khqrMethod = $khqr['method'] ?? 'bakong';
        $this->accountId = $khqr['account_id'] ?? '';
        $this->merchantName = $khqr['merchant_name'] ?? '';
        $this->khqrCurrencies = $khqr['currencies'] ?? ['usd', 'khr'];
        $this->expiry = $khqr['expiry_minutes'] ?? 5;

        $qr = $tenant->qr_settings ?? [];
        $this->acceptMode = $qr['accept_mode'] ?? 'manual';

        $this->fillProducts($tenant);
    }

    private function fillProducts(Tenant $tenant): void
    {
        $this->keep = [];
        $this->prices = [];
        foreach (SampleMenus::items($tenant->business_type) as $item) {
            $this->keep[$item['key']] = true;
            $this->prices[$item['key']] = number_format($item['price_usd_cents'] / 100, 2, '.', '');
        }
    }

    private function stepSummary(Tenant $tenant, string $step, string $state): string
    {
        if ($state === 'now') {
            return __('onboarding.wizard.status.now');
        }
        if ($state === 'skipped') {
            return __('onboarding.wizard.status.skipped');
        }
        if ($state === 'todo') {
            return match ($step) {
                'printer', 'qr' => __('onboarding.wizard.status.optional'),
                'khqr' => __('onboarding.wizard.summary.khqr_todo'),
                default => __('onboarding.wizard.status.todo'),
            };
        }

        return match ($step) {
            'type' => __('onboarding.type.summary.'.$tenant->business_type->value),
            'shop' => $tenant->name.', '.$this->firstBranch()->name,
            'currency' => __('onboarding.currency.summary', ['rate' => number_format($this->currentRate())]),
            'khqr' => __('onboarding.khqr.summary', ['name' => $tenant->khqr['merchant_name'] ?? '']),
            'products' => __('onboarding.wizard.summary.products_added', ['count' => $tenant->onboarding['products_added'] ?? 0]),
            'printer' => trans_choice('onboarding.wizard.summary.printers', Printer::query()->count()),
            'qr' => __('onboarding.wizard.summary.qr_on', ['branch' => $this->firstBranch()->name]),
            default => '',
        };
    }
}
