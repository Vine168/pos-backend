<?php

declare(strict_types=1);

namespace App\Actions\Inventory;

use App\Enums\StockAdjustmentReason;
use App\Enums\StockItemMovementType;
use App\Models\Branch;
use App\Models\StockAdjustment;
use App\Models\StockItem;
use App\Models\User;
use App\Services\Stock\InventoryLedger;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Saves one adjustment (BO-Stock-Adjust). Each line is a change in base
 * units: received adds, waste / staff use / move take away, a count sets the
 * quantity to what was counted. A move also adds the stock at the other
 * branch, so it is worth $0 overall.
 */
final readonly class AdjustStock
{
    public function __construct(private InventoryLedger $ledger) {}

    /**
     * @param  list<array{stock_item_id: int, qty: int}>  $lines  qty: amount moved (always positive), or the counted quantity
     */
    public function handle(int $branchId, StockAdjustmentReason $reason, array $lines, ?User $user, ?string $note = null, ?int $toBranchId = null): StockAdjustment
    {
        if ($lines === []) {
            throw new InvalidArgumentException('An adjustment needs at least one item.');
        }

        if ($reason === StockAdjustmentReason::Transfer && ($toBranchId === null || $toBranchId === $branchId || ! Branch::query()->whereKey($toBranchId)->exists())) {
            throw new InvalidArgumentException('Pick another branch to move the stock to.');
        }

        return DB::transaction(function () use ($branchId, $reason, $lines, $user, $note, $toBranchId): StockAdjustment {
            $adjustment = StockAdjustment::query()->create([
                'branch_id' => $branchId,
                'reason' => $reason,
                'to_branch_id' => $reason === StockAdjustmentReason::Transfer ? $toBranchId : null,
                'note' => $note,
                'user_id' => $user?->id,
            ]);
            $details = ['stock_adjustment_id' => $adjustment->id, 'user_id' => $user?->id];
            $value = 0;

            $items = StockItem::query()->whereKey(array_column($lines, 'stock_item_id'))->get()->keyBy('id');
            usort($lines, fn (array $a, array $b): int => $a['stock_item_id'] <=> $b['stock_item_id']);

            foreach ($lines as $line) {
                $item = $items->get($line['stock_item_id']) ?? throw new InvalidArgumentException('Unknown stock item.');
                $qty = abs($line['qty']);

                $movement = match ($reason) {
                    StockAdjustmentReason::Received => $this->ledger->move($branchId, $item, $qty, StockItemMovementType::Received, $details),
                    StockAdjustmentReason::Waste => $this->ledger->move($branchId, $item, -$qty, StockItemMovementType::Waste, $details),
                    StockAdjustmentReason::StaffUse => $this->ledger->move($branchId, $item, -$qty, StockItemMovementType::StaffUse, $details),
                    StockAdjustmentReason::Count => $this->ledger->count($branchId, $item, $line['qty'], $details),
                    StockAdjustmentReason::Transfer => $this->ledger->move($branchId, $item, -$qty, StockItemMovementType::TransferOut, $details),
                };
                $value += $movement->value_usd_cents;

                if ($reason === StockAdjustmentReason::Transfer && $toBranchId !== null) {
                    $value += $this->ledger->move($toBranchId, $item, $qty, StockItemMovementType::TransferIn, $details)->value_usd_cents;
                }
            }

            $adjustment->update(['value_usd_cents' => $value]);

            return $adjustment;
        });
    }
}
