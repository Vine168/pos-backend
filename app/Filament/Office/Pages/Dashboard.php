<?php

declare(strict_types=1);

namespace App\Filament\Office\Pages;

use App\Filament\Support\OfficeBranch;
use App\Models\ExchangeRate;
use App\Models\User;
use App\Services\Reports\DashboardSummary;
use App\Services\Reports\SalesReport;
use App\Services\Reports\SalesReportCsv;
use App\Services\Reports\ShopDay;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Back office home (BO-Dashboard): today's sales against the same weekday last
 * week, or 7 / 30 days against the period before, for the branch picked in
 * the sidebar.
 */
class Dashboard extends BaseDashboard
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    protected static ?int $navigationSort = 0;

    protected string $view = 'pos.office.dashboard';

    #[Url]
    public string $period = 'today';

    #[Url]
    public ?string $date = null;

    public static function getNavigationLabel(): string
    {
        return __('office.nav.home');
    }

    public function getTitle(): string|Htmlable
    {
        return $this->isToday() && $this->period === 'today'
            ? __('dashboard.title_today', ['shop' => $this->tenant()->name])
            : __('dashboard.title', ['shop' => $this->tenant()->name]);
    }

    public function mount(): void
    {
        if (! array_key_exists($this->period, DashboardSummary::PERIODS)) {
            $this->period = 'today';
        }

        $this->date = $this->validDate($this->date);
    }

    public function setPeriod(string $period): void
    {
        $this->period = array_key_exists($period, DashboardSummary::PERIODS) ? $period : 'today';
    }

    public function updatedDate(?string $value): void
    {
        $this->date = $this->validDate($value);
    }

    public function export(): StreamedResponse
    {
        $summary = $this->summary();

        return SalesReportCsv::download(new SalesReport($summary->from, $summary->to, OfficeBranch::id()), 'daily');
    }

    public function summary(): DashboardSummary
    {
        return new DashboardSummary($this->tenant(), $this->period, $this->date ?? $this->today(), OfficeBranch::id());
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $summary = $this->summary();

        return [
            'summary' => $summary,
            'kpis' => $summary->kpis(),
            'alerts' => $summary->alerts(),
            'trend' => $summary->trend(),
            'payments' => $summary->payments(),
            'items' => $summary->topItems(),
            'sources' => $summary->bySource(),
            'branches' => OfficeBranch::id() === null ? $summary->branches() : [],
            'telegram' => $summary->telegram(),
            'rate' => ExchangeRate::current(),
            'today' => $this->today(),
            'shop' => $this->tenant(),
        ];
    }

    public function isToday(): bool
    {
        return ($this->date ?? $this->today()) === $this->today();
    }

    private function validDate(?string $value): string
    {
        $today = $this->today();

        if ($value === null || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return $today;
        }

        try {
            $date = CarbonImmutable::createFromFormat('Y-m-d', $value);
        } catch (Throwable) {
            return $today;
        }

        return $date === null || $date->toDateString() > $today ? $today : $date->toDateString();
    }

    private function today(): string
    {
        return ShopDay::today($this->tenant());
    }

    private function tenant(): \App\Models\Tenant
    {
        $user = auth()->user();
        abort_unless($user instanceof User && $user->tenant !== null, 403);

        return $user->tenant;
    }
}
