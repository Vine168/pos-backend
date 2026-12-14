{{-- Khmer / English switch; the page's Livewire component handles setLocale(). --}}
<div class="seg seg-sm" role="tablist" aria-label="{{ __('onboarding.lang.switch') }}">
    @foreach (['km', 'en'] as $loc)
        <button type="button" role="tab" lang="{{ $loc }}" aria-selected="{{ app()->getLocale() === $loc ? 'true' : 'false' }}" wire:click="setLocale('{{ $loc }}')">{{ __('onboarding.lang.'.$loc) }}</button>
    @endforeach
</div>
