<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Models\Branch;
use App\Services\Stock\InventoryStats;
use Filament\Actions\Action;
use Filament\Actions\ActionGroup;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;
use Livewire\Attributes\Url;

/**
 * The pages of "Inventory" (BO-Inventory, BO-Stock-Adjust, BO-PO) look at one
 * branch: the one in the URL, else the one picked in the sidebar, else the
 * first. Stock is per branch, so "all branches" is never shown here.
 */
trait InventorySection
{
    #[Url(as: 'branch')]
    public ?int $branchFilter = null;

    private ?Branch $inventoryBranch = null;

    private ?InventoryStats $inventoryStats = null;

    public function branch(): ?Branch
    {
        if ($this->inventoryBranch?->id === $this->branchFilter && $this->inventoryBranch !== null) {
            return $this->inventoryBranch;
        }

        $branch = ($this->branchFilter !== null ? Branch::query()->find($this->branchFilter) : null)
            ?? (($id = OfficeBranch::id()) !== null ? Branch::query()->find($id) : null)
            ?? Branch::query()->orderBy('id')->first();

        $this->branchFilter = $branch?->id;
        $this->inventoryStats = null;

        return $this->inventoryBranch = $branch;
    }

    public function branchId(): int
    {
        return $this->branch()->id ?? 0;
    }

    public function stats(): InventoryStats
    {
        $id = $this->branchId();

        if ($this->inventoryStats?->branchId !== $id) {
            $this->inventoryStats = new InventoryStats($id);
        }

        return $this->inventoryStats;
    }

    public function pickBranch(int $id): void
    {
        if (Branch::query()->whereKey($id)->exists()) {
            $this->branchFilter = $id;
            $this->inventoryBranch = null;
            $this->inventoryStats = null;

            if (method_exists($this, 'resetTable')) {
                $this->resetTable();
            }
        }
    }

    public function getTitle(): string|Htmlable
    {
        return __('office.nav.stock');
    }

    /** "Branch: Toul Kork" with the other branches in a menu; nothing for one branch. */
    protected function branchAction(): ?ActionGroup
    {
        $branches = Branch::query()->orderBy('id')->get();

        if ($branches->count() < 2) {
            return null;
        }

        return ActionGroup::make($branches->map(fn (Branch $b): Action => Action::make('branch_'.$b->id)
            ->label($b->name)
            ->icon($b->id === $this->branchId() ? Heroicon::Check : null)
            ->action(fn () => $this->pickBranch($b->id)))->all())
            ->label(__('inventory.branch_is', ['name' => $this->branch()?->name]))
            ->icon(Heroicon::OutlinedMapPin)
            ->color('gray')
            ->button();
    }
}
