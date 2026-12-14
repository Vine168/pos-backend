<?php

declare(strict_types=1);

namespace App\Filament\Office\Pages;

use App\Actions\Inventory\AdjustStock;
use App\Enums\StockAdjustmentReason;
use App\Enums\StockItemMovementType;
use App\Filament\Office\Clusters\StockCluster;
use App\Filament\Support\InventorySection;
use App\Models\Branch;
use App\Models\StockAdjustment;
use App\Models\StockItem;
use App\Models\StockItemLevel;
use App\Models\StockItemMovement;
use App\Models\User;
use App\Services\Money\MoneyFormatter;
use BackedEnum;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Collection;
use InvalidArgumentException;
use Livewire\Attributes\Url;

/**
 * BO-Stock-Adjust: one adjustment at a time for the branch (a delivery that
 * came without a PO, waste, a count, a move to another branch, staff use),
 * then the latest adjustments.
 */
class StockAdjustments extends Page implements HasTable
{
    use InteractsWithTable;
    use InventorySection;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedAdjustmentsHorizontal;

    protected static ?int $navigationSort = 2;

    protected static ?string $cluster = StockCluster::class;

    protected static ?string $slug = 'adjustments';

    protected string $view = 'pos.office.inventory.adjust';

    #[Url]
    public string $reason = 'waste';

    /** @var list<array{item: int, qty: string}> qty in display units (L, kg, pcs): the change, or what was counted */
    public array $lines = [];

    public ?int $addItem = null;

    public ?int $toBranch = null;

    public string $note = '';

    public static function getNavigationLabel(): string
    {
        return __('inventory.tabs.adjustments');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->isTenantUser();
    }

    public function mount(): void
    {
        if (StockAdjustmentReason::tryFrom($this->reason) === null) {
            $this->reason = StockAdjustmentReason::Waste->value;
        }

        $item = request()->integer('item');

        if ($item > 0 && StockItem::query()->whereKey($item)->exists()) {
            $this->lines[] = ['item' => $item, 'qty' => ''];
        }
    }

    public function getSubheading(): ?string
    {
        return $this->branch()?->name;
    }

    protected function getHeaderActions(): array
    {
        return array_values(array_filter([$this->branchAction()]));
    }

    public function setReason(string $reason): void
    {
        if (StockAdjustmentReason::tryFrom($reason) !== null) {
            $this->reason = $reason;
            $this->resetErrorBag();
        }
    }

    public function updatedAddItem(?int $id): void
    {
        if ($id !== null && StockItem::query()->whereKey($id)->exists() && ! in_array($id, array_column($this->lines, 'item'), true)) {
            $this->lines[] = ['item' => $id, 'qty' => ''];
        }

        $this->addItem = null;
    }

    public function removeLine(int $index): void
    {
        unset($this->lines[$index]);
        $this->lines = array_values($this->lines);
    }

    public function step(int $index, int $by): void
    {
        if (! isset($this->lines[$index])) {
            return;
        }

        $value = max(0, (float) $this->lines[$index]['qty'] + $by);
        $this->lines[$index]['qty'] = rtrim(rtrim(number_format($value, 3, '.', ''), '0'), '.');
    }

    /** @return Collection<int, StockItem> */
    public function stockItems(): Collection
    {
        return StockItem::query()->where('active', true)->orderBy('sort')->orderBy('id')->get();
    }

    /** @return array<int, int> item => qty on hand at the branch */
    public function onHand(): array
    {
        return StockItemLevel::query()
            ->where('branch_id', $this->branchId())
            ->whereIn('stock_item_id', array_column($this->lines, 'item'))
            ->pluck('qty', 'stock_item_id')
            ->all();
    }

    /**
     * Each line with the item, what is on hand, the change and what is left,
     * in base units.
     *
     * @return list<array{item: StockItem, on_hand: int, change: int, after: int}>
     */
    public function preview(): array
    {
        $reason = StockAdjustmentReason::from($this->reason);
        $items = StockItem::query()->whereKey(array_column($this->lines, 'item'))->get()->keyBy('id');
        $onHand = $this->onHand();
        $rows = [];

        foreach ($this->lines as $line) {
            $item = $items->get($line['item']);

            if (! $item instanceof StockItem) {
                continue;
            }

            $now = (int) ($onHand[$item->id] ?? 0);
            $qty = is_numeric($line['qty']) ? $item->unit->toBase(abs((float) $line['qty'])) : 0;
            $change = match ($reason) {
                StockAdjustmentReason::Received => $qty,
                StockAdjustmentReason::Count => is_numeric($line['qty']) ? $qty - $now : 0,
                default => -$qty,
            };
            $rows[] = ['item' => $item, 'on_hand' => $now, 'change' => $change, 'after' => $now + $change];
        }

        return $rows;
    }

    /** Stock value the adjustment adds (+) or writes off (−); a move nets to $0. */
    public function previewValue(): int
    {
        if ($this->reason === StockAdjustmentReason::Transfer->value) {
            return 0;
        }

        return array_sum(array_map(fn (array $r): int => $r['item']->cost($r['change']), $this->preview()));
    }

    /** @return Collection<int, Branch> */
    public function otherBranches(): Collection
    {
        return Branch::query()->whereKeyNot($this->branchId())->orderBy('id')->get();
    }

    public function save(AdjustStock $adjust): void
    {
        $reason = StockAdjustmentReason::from($this->reason);
        $lines = [];

        foreach ($this->preview() as $row) {
            $qty = $reason === StockAdjustmentReason::Count ? $row['after'] : abs($row['change']);

            if ($reason !== StockAdjustmentReason::Count && $qty === 0) {
                continue;
            }

            $lines[] = ['stock_item_id' => $row['item']->id, 'qty' => $qty];
        }

        foreach ($this->lines as $i => $line) {
            if ($reason === StockAdjustmentReason::Count && ! is_numeric($line['qty'])) {
                $this->addError("lines.$i.qty", __('inventory.adjust.count_required'));

                return;
            }
        }

        if ($lines === []) {
            $this->addError('lines', __('inventory.adjust.no_lines'));

            return;
        }

        if ($reason === StockAdjustmentReason::Transfer && $this->toBranch === null) {
            $this->addError('toBranch', __('inventory.adjust.pick_branch'));

            return;
        }

        $user = auth()->user();

        try {
            $adjust->handle($this->branchId(), $reason, $lines, $user instanceof User ? $user : null, trim($this->note) ?: null, $this->toBranch);
        } catch (InvalidArgumentException) {
            $this->addError('toBranch', __('inventory.adjust.pick_branch'));

            return;
        }

        $this->lines = [];
        $this->note = '';
        $this->toBranch = null;
        $this->resetErrorBag();

        Notification::make()->success()->title(__('inventory.adjust.saved'))->send();
    }

    public function table(Table $table): Table
    {
        return $table
            ->query(fn () => StockAdjustment::query()
                ->where('branch_id', $this->branchId())
                ->with(['user', 'toBranch', 'movements' => fn ($q) => $q->where('branch_id', $this->branchId())->with('stockItem')]))
            ->heading(__('inventory.adjust.recent'))
            ->defaultSort('created_at', 'desc')
            ->paginated([10, 25, 50])
            ->columns([
                TextColumn::make('created_at')->label(__('inventory.adjust.when'))
                    ->formatStateUsing(fn (StockAdjustment $record): string => $record->created_at->timezone($this->branch()?->effectiveTimezone() ?? config('app.timezone'))->translatedFormat('j M H:i')),
                TextColumn::make('reason')->label(__('inventory.adjust.reason'))->badge()->color('gray'),
                TextColumn::make('items')->label(__('inventory.adjust.items'))
                    ->state(fn (StockAdjustment $record): string => $record->movements
                        ->map(fn (StockItemMovement $m): string => $m->stockItem->translate('name').' '.self::signed($m))
                        ->join(', ').($record->toBranch ? ' → '.$record->toBranch->shortName() : ''))
                    ->wrap(),
                TextColumn::make('user.name')->label(__('inventory.adjust.by'))->placeholder('—'),
                TextColumn::make('value_usd_cents')->label(__('inventory.adjust.value'))->alignEnd()
                    ->formatStateUsing(fn (int $state): string => ($state > 0 ? '+' : ($state < 0 ? "\u{2212}" : '')).MoneyFormatter::usd(abs($state)))
                    ->color(fn (int $state): ?string => $state < 0 ? 'danger' : null),
            ]);
    }

    /** "+5 kg", "−12" (a count shows the difference). */
    private static function signed(StockItemMovement $m): string
    {
        $text = $m->stockItem->format(abs($m->qty_change));

        if ($m->type === StockItemMovementType::Count && $m->stockItem->unit->factor() === 1) {
            $text = number_format(abs($m->qty_change));
        }

        return ($m->qty_change >= 0 ? '+' : "\u{2212}").$text;
    }
}
