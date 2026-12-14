{{-- BO-Dashboard sidebar footer: initial, name, role, language, sign out. --}}
<div class="pos pos-sidebar-footer">
    <span class="pos-avatar" aria-hidden="true">{{ mb_strtoupper(mb_substr($user->name, 0, 1)) }}</span>
    <span class="stack grow" style="line-height:1.25;gap:0;min-width:0">
        <span class="pos-ellipsis" style="font-size:14px;font-weight:600">{{ $user->name }}</span>
        <span class="muted" style="font-size:12px">{{ $user->role->label() }}</span>
    </span>
    <span class="pos-langs" role="group" aria-label="{{ __('onboarding.lang.switch') }}">
        @foreach (['km' => 'ខ្មែរ', 'en' => 'EN'] as $loc => $name)
            @if (! $loop->first)<span aria-hidden="true">|</span>@endif
            <button type="button" lang="{{ $loc }}" aria-pressed="{{ app()->getLocale() === $loc ? 'true' : 'false' }}" wire:click="setLocale('{{ $loc }}')">{{ $name }}</button>
        @endforeach
    </span>
    <form method="POST" action="{{ filament()->getLogoutUrl() }}">
        @csrf
        <button type="submit" class="pos-icon-btn" title="{{ __('filament-panels::layout.actions.logout.label') }}" aria-label="{{ __('filament-panels::layout.actions.logout.label') }}">
            <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowRightOnRectangle" class="pos-ic18" />
        </button>
    </form>
</div>
