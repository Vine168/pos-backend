{{-- BO-Dashboard sidebar: shop name and the branch the back office shows. --}}
<div class="pos pos-switcher">
    <x-filament::dropdown placement="bottom-start" width="xs">
        <x-slot name="trigger">
            @php $branchName = $current ? $branches->firstWhere('id', $current)?->name : __('office.shell.all'); @endphp
            @if ($compact)
            <button type="button" class="btn btn-ghost btn-sm pos-switcher-compact" aria-label="{{ __('office.shell.branch') }}">
                <span class="pos-ellipsis">{{ $shop }} · {{ $branchName }}</span>
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::ChevronDown" class="pos-ic16" />
            </button>
            @else
            <button type="button" class="btn btn-secondary btn-sm pos-switcher-btn" aria-label="{{ __('office.shell.branch') }}">
                <span class="stack" style="align-items:flex-start;line-height:1.25;gap:0;min-width:0">
                    <span class="pos-ellipsis" style="font-weight:600">{{ $shop }}</span>
                    <span class="muted pos-ellipsis" style="font-size:12px;font-weight:500">
                        {{ $current ? $branches->firstWhere('id', $current)?->name : __('office.shell.all_branches', ['count' => $branches->count()]) }}
                    </span>
                </span>
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::ChevronDown" class="pos-ic16" />
            </button>
            @endif
        </x-slot>

        <x-filament::dropdown.list>
            <x-filament::dropdown.list.item tag="button" wire:click="select(null)" :color="$current === null ? 'primary' : 'gray'"
                :icon="$current === null ? \Filament\Support\Icons\Heroicon::Check : null">
                {{ __('office.shell.all_branches', ['count' => $branches->count()]) }}
            </x-filament::dropdown.list.item>
            @foreach ($branches as $branch)
                <x-filament::dropdown.list.item tag="button" wire:click="select({{ $branch->id }})" :color="$current === $branch->id ? 'primary' : 'gray'"
                    :icon="$current === $branch->id ? \Filament\Support\Icons\Heroicon::Check : null">
                    {{ $branch->name }}
                </x-filament::dropdown.list.item>
            @endforeach
        </x-filament::dropdown.list>
    </x-filament::dropdown>
</div>
