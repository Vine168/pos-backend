<aside class="auth-aside">
    @include('pos.partials.brand')
    <div class="grow"></div>
    <h2>{{ __('onboarding.pitch.title') }}</h2>
    <div class="points">
        @foreach (['khqr', 'currency', 'offline', 'telegram'] as $point)
            <span><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedCheckCircle" />{{ __('onboarding.pitch.'.$point) }}</span>
        @endforeach
    </div>
    @if ($price = $this->priceLine())
        <span class="price">{{ $price }}</span>
    @endif
</aside>
