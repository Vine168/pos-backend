<?php

declare(strict_types=1);

namespace App\Filament\Office\Pages;

use App\Models\Branch;
use App\Models\User;
use App\Services\Reports\SalesReport;
use App\Services\Reports\SalesReportCsv;
use App\Services\Reports\ShopDay;
use BackedEnum;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Pages\Page;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sales reports for a date range and branch, with CSV exports.
 *
 * @property-read Schema $form
 */
class Reports extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    protected static ?int $navigationSort = 20;

    protected string $view = 'filament.office.pages.reports';

    /** @var array{from?: string|null, to?: string|null, branch_id?: int|string|null} */
    public array $filters = [];

    public static function getNavigationGroup(): ?string
    {
        return __('office.nav.reports');
    }

    public static function getNavigationLabel(): string
    {
        return __('reports.title');
    }

    public function getTitle(): string
    {
        return __('reports.title');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isTenantUser();
    }

    public function mount(): void
    {
        $user = auth()->user();
        $today = $user instanceof User && $user->tenant !== null ? ShopDay::today($user->tenant) : CarbonImmutable::today()->toDateString();

        $this->form->fill([
            'from' => CarbonImmutable::parse($today)->subDays(6)->toDateString(),
            'to' => $today,
            'branch_id' => null,
        ]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('filters')
            ->components([
                Grid::make(3)->schema([
                    DatePicker::make('from')->label(__('reports.from'))->required()->live(),
                    DatePicker::make('to')->label(__('reports.to'))->required()->live(),
                    Select::make('branch_id')->label(__('reports.branch'))
                        ->placeholder(__('reports.all_branches'))
                        ->options(fn () => Branch::query()->orderBy('name')->pluck('name', 'id'))
                        ->live(),
                ]),
            ]);
    }

    public function report(): SalesReport
    {
        $from = (string) ($this->filters['from'] ?? CarbonImmutable::today()->toDateString());
        $to = (string) ($this->filters['to'] ?? $from);

        if ($to < $from) {
            [$from, $to] = [$to, $from];
        }

        $branch = $this->filters['branch_id'] ?? null;

        return new SalesReport(substr($from, 0, 10), substr($to, 0, 10), $branch !== null && $branch !== '' ? (int) $branch : null);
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
                ->button(),
        ];
    }
}
