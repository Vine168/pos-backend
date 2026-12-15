<?php

declare(strict_types=1);

namespace App\Filament\Office\Resources\QrCodes\Pages;

use App\Filament\Office\Pages\QrMenuSettings;
use App\Filament\Office\Resources\QrCodes\QrCodeResource;
use App\Filament\Support\Fields;
use App\Filament\Support\OfficeBranch;
use App\Models\Branch;
use App\Models\DiningTable;
use App\Models\QrCode;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\ManageRecords;
use Filament\Schemas\Components\Utilities\Get;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\DB;

/** BO-QR-Codes. */
class ManageQrCodes extends ManageRecords
{
    protected static string $resource = QrCodeResource::class;

    public function getTitle(): string|Htmlable
    {
        return __('settings.qr_codes.title');
    }

    public function getSubheading(): string|Htmlable|null
    {
        $branch = ($id = $this->branchId()) !== null ? Branch::query()->find($id) : null;
        $active = QrCode::query()->where('active', true)->when($branch !== null, fn ($q) => $q->where('branch_id', $branch?->id))->count();

        return ($branch->name ?? __('settings.qr_codes.all_branches')).' · '.trans_choice('settings.qr_codes.n_active', $active, ['n' => $active]);
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('settings')->label(__('settings.qr.title'))->color('gray')->link()->url(QrMenuSettings::getUrl())
                ->visible(fn (): bool => QrMenuSettings::canAccess()),
            Action::make('addCounter')
                ->label(__('settings.qr_codes.add_counter'))
                ->color('gray')
                ->schema([
                    $this->branchField(),
                    TextInput::make('label')->label(__('settings.qr_codes.name'))->default(__('settings.qr_codes.counter_label'))->required()->maxLength(64),
                ])
                ->action(function (array $data): void {
                    QrCode::query()->create(['branch_id' => (int) $data['branch_id'], 'kind' => QrCode::KIND_COUNTER, 'label' => $data['label']]);
                    Notification::make()->success()->title(trans_choice('settings.qr_codes.added', 1, ['n' => 1]))->send();
                }),
            Action::make('addTables')
                ->label(__('settings.qr_codes.add_tables'))
                ->modalDescription(__('settings.qr_codes.add_tables_help'))
                ->schema([
                    $this->branchField()->live(),
                    TextInput::make('from')->label(__('settings.qr_codes.from'))->integer()->minValue(1)->maxValue(999)->required()
                        ->default(fn (Get $get): int => $this->nextTableNumber((int) $get('branch_id'))),
                    TextInput::make('to')->label(__('settings.qr_codes.to'))->integer()->minValue(1)->maxValue(999)->required()
                        ->gte('from')
                        ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                            if ((int) $value - (int) $get('from') >= 100) {
                                $fail(__('settings.qr_codes.too_many'));
                            }
                        }),
                ])
                ->action(function (array $data): void {
                    $count = $this->addTables((int) $data['branch_id'], (int) $data['from'], (int) $data['to']);
                    Notification::make()->success()->title(trans_choice('settings.qr_codes.added', $count, ['n' => $count]))->send();
                }),
        ];
    }

    /** "Table 1" … "Table N"; skips names the branch already has; links a dining table of the same name. */
    private function addTables(int $branchId, int $from, int $to): int
    {
        $tables = DiningTable::query()->where('branch_id', $branchId)->get()
            ->keyBy(fn (DiningTable $t): string => mb_strtolower((string) $t->name));

        return DB::transaction(function () use ($branchId, $from, $to, $tables): int {
            $count = 0;
            foreach (range($from, $to) as $n) {
                $label = __('settings.qr_codes.table_n', ['n' => $n]);
                if (QrCode::query()->where('branch_id', $branchId)->where('kind', QrCode::KIND_TABLE)->where('label', $label)->exists()) {
                    continue;
                }
                $table = $tables->get(mb_strtolower($label)) ?? $tables->get((string) $n);
                QrCode::query()->create(['branch_id' => $branchId, 'kind' => QrCode::KIND_TABLE, 'label' => $label, 'table_id' => $table?->id]);
                $count++;
            }

            return $count;
        });
    }

    private function branchId(): ?int
    {
        $filtered = $this->tableFilters['branch_id']['value'] ?? null;

        return filled($filtered) ? (int) $filtered : OfficeBranch::id();
    }

    private function branchField(): Select
    {
        return Select::make('branch_id')->label(Fields::label('branch'))
            ->options(fn () => Branch::query()->orderBy('name')->pluck('name', 'id'))
            ->default(fn () => $this->branchId() ?? Branch::query()->orderBy('name')->value('id'))
            ->required();
    }

    private function nextTableNumber(int $branchId): int
    {
        $numbers = QrCode::query()->where('branch_id', $branchId)->where('kind', QrCode::KIND_TABLE)->pluck('label')
            ->map(fn (?string $label): int => (int) preg_replace('/\D+/', '', (string) $label));

        return (int) ($numbers->max() ?? 0) + 1;
    }
}
