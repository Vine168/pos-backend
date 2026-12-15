<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\Branches\Pages;

use App\Enums\OrderStatus;
use App\Filament\Office\Resources\Branches\BranchResource;
use App\Filament\Office\Widgets\BranchDevices;
use App\Filament\Office\Widgets\BranchPrinters;
use App\Filament\Support\OfficeBranch;
use App\Models\Branch;
use App\Models\Device;
use App\Models\Order;
use App\Models\Printer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\PlanLimits;
use App\Services\Time\BusinessDay;
use App\Services\Time\OpeningHours;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\TimePicker;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Text;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

/** BO-Branches: a card per branch, then the devices and printers. */
class ManageBranches extends ManageRecords
{
    protected static string $resource = BranchResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('office.nav.branches');
    }

    public function getSubheading(): string|Htmlable|null
    {
        $branches = Branch::query()->count();
        $devices = Device::query()->whereNull('revoked_at')->count();
        $printers = Printer::query()->count();

        return __('branches.summary', [
            'branches' => trans_choice('branches.branches', $branches, ['n' => $branches]),
            'devices' => trans_choice('branches.devices', $devices, ['n' => $devices]),
            'printers' => trans_choice('branches.printers', $printers, ['n' => $printers]),
        ]);
    }

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label(__('branches.add_branch'))->icon(Heroicon::Plus)->before(function (CreateAction $action): void {
                $user = auth()->user();

                if ($user instanceof User && $user->tenant !== null && ! PlanLimits::canAddBranch($user->tenant)) {
                    Notification::make()->danger()
                        ->title(__('errors.plan_limit_reached', ['what' => __('billing.branches')]))
                        ->send();
                    $action->halt();
                }
            }),
        ];
    }

    public function content(Schema $schema): Schema
    {
        return $schema->components([
            View::make('pos.office.branches.cards')->viewData(fn (): array => ['cards' => $this->cards()]),
            Livewire::make(BranchDevices::class)->key('branch-devices'),
            Livewire::make(BranchPrinters::class)->key('branch-printers'),
            View::make('pos.office.partials.action-modals'),
        ]);
    }

    /**
     * What each card shows: sync state, address and today's hours, how many
     * devices and printers, and today's sales (the branch's business day).
     *
     * @return list<array{branch: Branch, online: int, offline: int, devices: int, printers: int, sales: int, hours: string|null, closed: bool}>
     */
    public function cards(): array
    {
        $branches = Branch::query()
            ->with('tenant:id,timezone')
            ->withCount(['printers', 'devices' => fn (Builder $q) => $q->whereNull('revoked_at')])
            ->when(OfficeBranch::id() !== null, fn (Builder $q) => $q->whereKey(OfficeBranch::id()))
            ->orderBy('name')
            ->get();

        $devices = Device::query()->whereNull('revoked_at')->whereNotNull('paired_at')->get()->groupBy('branch_id');

        return $branches->map(function (Branch $branch) use ($devices): array {
            $tz = $branch->effectiveTimezone();
            $cutoff = substr((string) $branch->business_day_cutoff, 0, 5) ?: '04:00';
            $date = BusinessDay::for(Date::now(), $tz, $cutoff)->toDateString();
            $paired = $devices->get($branch->id) ?? collect();
            $online = $paired->filter(fn (Device $d): bool => $d->isOnline())->count();
            $hours = $branch->hours();
            $today = OpeningHours::dayOf(Date::now()->setTimezone($tz));

            return [
                'branch' => $branch,
                'online' => $online,
                'offline' => $paired->count() - $online,
                'devices' => (int) $branch->getAttribute('devices_count'),
                'printers' => (int) $branch->getAttribute('printers_count'),
                'sales' => (int) Order::query()
                    ->where('branch_id', $branch->id)
                    ->where('business_date', $date)
                    ->whereIn('status', [OrderStatus::Paid, OrderStatus::Refunded])
                    ->sum(DB::raw('total_usd_cents - refunded_usd_cents')),
                'hours' => $hours->isUnset() ? null : $hours->label($today),
                'closed' => ! $hours->isUnset() && $hours->on($today) === null,
            ];
        })->values()->all();
    }

    public function editBranchAction(): EditAction
    {
        return EditAction::make('editBranch')
            ->label(__('branches.card.edit'))
            ->record(fn (array $arguments): ?Branch => Branch::query()->find($arguments['branch'] ?? null))
            ->schema(BranchResource::fields())
            ->modalHeading(fn (?Branch $record): string => $record->name ?? '')
            ->color('gray')
            ->size('sm');
    }

    public function branchHoursAction(): Action
    {
        $rows = [];
        foreach (OpeningHours::DAYS as $day) {
            $rows[] = Grid::make(3)->schema([
                Toggle::make("days.$day.on")->label(__('branches.hours.days.'.$day))->inline(false)->live(),
                TimePicker::make("days.$day.open")->label(__('branches.hours.opens'))->seconds(false)
                    ->visible(fn (Get $get): bool => (bool) $get("days.$day.on"))->required(fn (Get $get): bool => (bool) $get("days.$day.on")),
                TimePicker::make("days.$day.close")->label(__('branches.hours.closes'))->seconds(false)
                    ->visible(fn (Get $get): bool => (bool) $get("days.$day.on"))->required(fn (Get $get): bool => (bool) $get("days.$day.on")),
            ])->visible(fn (Get $get): bool => (bool) $get('limited'));
        }

        return Action::make('branchHours')
            ->label(__('branches.card.hours'))
            ->link()
            ->record(fn (array $arguments): ?Branch => Branch::query()->find($arguments['branch'] ?? null))
            ->modalHeading(fn (?Branch $record): string => __('branches.hours.title', ['branch' => $record->name ?? '']))
            ->modalWidth('lg')
            ->modalSubmitActionLabel(__('filament-actions::edit.single.modal.actions.save.label'))
            ->fillForm(function (?Branch $record): array {
                $hours = $record?->hours() ?? new OpeningHours(null);
                $days = [];
                foreach (OpeningHours::DAYS as $day) {
                    $slot = $hours->on($day);
                    $days[$day] = $hours->isUnset()
                        ? ['on' => true, 'open' => '07:00', 'close' => '21:00']
                        : ['on' => $slot !== null, 'open' => $slot['open'] ?? '07:00', 'close' => $slot['close'] ?? '21:00'];
                }

                return ['limited' => ! $hours->isUnset(), 'days' => $days];
            })
            ->schema([
                Toggle::make('limited')->label(__('branches.hours.use'))->helperText(__('branches.hours.use_help'))->live(),
                ...$rows,
                Text::make(__('branches.hours.overnight'))->color('gray')->visible(fn (Get $get): bool => (bool) $get('limited')),
            ])
            ->action(function (array $data, ?Branch $record): void {
                if ($record === null) {
                    return;
                }

                $hours = null;
                if ($data['limited'] ?? false) {
                    $hours = [];
                    foreach (OpeningHours::DAYS as $day) {
                        $slot = $data['days'][$day] ?? [];
                        $hours[$day] = ($slot['on'] ?? false) && filled($slot['open'] ?? null) && filled($slot['close'] ?? null)
                            ? ['open' => substr((string) $slot['open'], 0, 5), 'close' => substr((string) $slot['close'], 0, 5)]
                            : null;
                    }
                }

                $record->forceFill(['opening_hours' => $hours])->save();
                app(AuditLogger::class)->log('branch.hours_changed', $record, auth()->user(), ['opening_hours' => $hours], $record->id);

                Notification::make()->success()->title(__('branches.hours.saved'))->send();
            });
    }
}
