<?php

declare(strict_types=1);

namespace App\Livewire\Office;

use App\Filament\Support\OfficeBranch;
use App\Models\Branch;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Sidebar: the shop and which branch the back office shows (BO-Dashboard). */
class ShopSwitcher extends Component
{
    /** Phone header: one line, "Shop · Branch" (BO-Dashboard-Mobile). */
    public bool $compact = false;

    public function select(?int $branchId): void
    {
        OfficeBranch::set($branchId);

        $this->redirect(url()->previous(), navigate: false);
    }

    public function render(): View
    {
        $user = auth()->user();

        return view('pos.office.shop-switcher', [
            'shop' => $user instanceof User ? $user->tenant?->name : null,
            'branches' => Branch::query()->orderBy('name')->get(['id', 'name']),
            'current' => OfficeBranch::id(),
        ]);
    }
}
