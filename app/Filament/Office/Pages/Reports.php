<?php

declare(strict_types=1);

namespace App\Filament\Office\Pages;

use App\Filament\Office\Clusters\SalesCluster;
use App\Filament\Support\OfficeBranch;
use App\Models\Branch;
use App\Models\Tenant;
use App\Models\User;
use App\Services\Reports\SalesReport;
use App\Services\Reports\SalesReportCsv;
use App\Services\Reports\ShopDay;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * BO-Reports: one report at a time from the list on the left, for a date
 * range and the branch picked in the sidebar, compared with the period
 * before, with CSV exports.
 */
class Reports extends Page
{
    /** The board's report list, in its order. */
    public const array REPORTS = ['summary', 'items', 'categories', 'staff', 'payments', 'sources', 'shifts', 'refunds', 'tax'];

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 1;

    protected static ?string $cluster = SalesCluster::class;

    protected string $view = 'filament.office.pages.reports';

    #[Url]
    public string $report = 'summary';

    #[Url]
    public ?string $from = null;

    #[Url]
    public ?string $to = null;

    public static function getNavigationLabel(): string
    {
        return __('reports.title');
    }

    public function getTitle(): string
    {
        return __('reports.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        $branch = ($id = OfficeBranch::id()) !== null ? Branch::query()->whereKey($id)->value('name') : null;

        return __('reports.subheading', ['branch' => $branch ?? __('reports.all_branches')]);
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isTenantUser();
    }

    public function mount(): void
    {
        $today = ShopDay::today($this->tenant());
        $this->to = $this->validDate($this->to) ?? $today;
        $this->from = $this->validDate($this->from) ?? CarbonImmutable::parse($this->to)->subDays(6)->toDateString();
        $this->report = in_array($this->report, self::REPORTS, true) ? $this->report : 'summary';
        $this->orderDates();
    }

    public function updatedFrom(): void
    {
        $this->from = $this->validDate($this->from) ?? CarbonImmutable::parse((string) $this->to)->subDays(6)->toDateString();
        $this->orderDates();
    }

    public function updatedTo(): void
    {
        $this->to = $this->validDate($this->to) ?? ShopDay::today($this->tenant());
        $this->orderDates();
    }

    public function show(string $report): void
    {
        $this->report = in_array($report, self::REPORTS, true) ? $report : 'summary';
    }

    public function report(): SalesReport
    {
        return new SalesReport((string) $this->from, (string) $this->to, OfficeBranch::id());
    }

    /** The same number of days just before. */
    public function previous(): SalesReport
    {
        $from = CarbonImmutable::parse((string) $this->from);

        return new SalesReport($from->subDays($this->days())->toDateString(), $from->subDay()->toDateString(), OfficeBranch::id());
    }

    public function days(): int
    {
        return (int) CarbonImmutable::parse((string) $this->from)->diffInDays(CarbonImmutable::parse((string) $this->to)) + 1;
    }

    protected function getHeaderActions(): array
    {
        return [
            ActionGroup::make(array_map(
                fn (string $type): Action => Action::make('export_'.$type)
                    ->label(__('reports.export_'.$type))
                    ->action(fn (): StreamedResponse => SalesReportCsv::download($this->report(), $type)),
                SalesReportCsv::TYPES,
            ))
                ->label(__('reports.export'))
                ->icon(Heroicon::OutlinedArrowDownTray)
                ->color('gray')
                ->button(),
        ];
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        return ['tenant' => $this->tenant()];
    }

    private function orderDates(): void
    {
        $today = ShopDay::today($this->tenant());
        $this->to = min((string) $this->to, $today);
        $this->from = min((string) $this->from, (string) $this->to);

        // At most a year at a time.
        $earliest = CarbonImmutable::parse($this->to)->subYear()->toDateString();
        $this->from = max($this->from, $earliest);
    }

    private function validDate(?string $value): ?string
    {
        if ($value === null || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return null;
        }

        $date = CarbonImmutable::createFromFormat('Y-m-d', $value);

        return $date?->toDateString();
    }

    private function tenant(): Tenant
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->tenant instanceof Tenant, 403);

        return $user->tenant;
    }
}
