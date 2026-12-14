@php($types = ['cafe' => \Filament\Support\Icons\Heroicon::OutlinedBeaker, 'restaurant' => \Filament\Support\Icons\Heroicon::OutlinedBuildingStorefront, 'minimart' => \Filament\Support\Icons\Heroicon::OutlinedShoppingBag, 'other' => \Filament\Support\Icons\Heroicon::OutlinedSquares2x2])
<div class="grid2" role="radiogroup" aria-label="{{ __('onboarding.type.title') }}" style="gap:16px">
    @foreach ($types as $key => $icon)
        <button type="button" role="radio" aria-checked="{{ $businessType === $key ? 'true' : 'false' }}" class="choice choice-big" wire:click="$set('businessType', '{{ $key }}')">
            <span class="row between" style="width:100%">
                <span class="icon-box"><x-filament::icon :icon="$icon" /></span>
                @if ($businessType === $key)
                    <span class="tick"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::Check" /></span>
                @endif
            </span>
            <span class="t1">{{ __('onboarding.type.'.$key.'.name') }}</span>
            <span class="t2 muted">{{ __('onboarding.type.'.$key.'.desc') }}</span>
            <span class="row g6 wrap">
                @foreach (__('onboarding.type.'.$key.'.tags') as $tag)
                    <span @class(['badge badge-sm', 'b-brand' => $businessType === $key, 'b-neutral' => $businessType !== $key])>{{ $tag }}</span>
                @endforeach
            </span>
        </button>
    @endforeach
</div>
