<?php

declare(strict_types=1);

namespace App\Livewire\Office;

use App\Models\User;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/** Sidebar footer: who is signed in, their language and sign out (BO-Dashboard). */
class SidebarFooter extends Component
{
    public function setLocale(string $locale): void
    {
        $user = auth()->user();

        if (! $user instanceof User || ! in_array($locale, ['km', 'en'], true)) {
            return;
        }

        $user->forceFill(['locale' => $locale])->save();

        $this->redirect(url()->previous(), navigate: false);
    }

    public function render(): View
    {
        return view('pos.office.sidebar-footer', ['user' => auth()->user()]);
    }
}
