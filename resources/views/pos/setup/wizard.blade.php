@php($steps = $this->steps())
<div class="pos wiz" lang="{{ app()->getLocale() }}">
    <aside class="wiz-steps">
        @include('pos.partials.brand', ['small' => true])
        <div class="stack g6">
            <span style="font-weight:600;font-size:16px">{{ $this->shopTitle() }}</span>
            <div class="wiz-progress" role="progressbar" aria-valuenow="{{ $this->progressPercent() }}" aria-valuemin="0" aria-valuemax="100"><div style="width:{{ $this->progressPercent() }}%"></div></div>
            <span class="muted small">{{ $step === 'qr' ? __('onboarding.wizard.almost') : __('onboarding.wizard.left', ['minutes' => $this->minutesLeft()]) }}</span>
        </div>
        <ol>
            @foreach ($steps as $i => $s)
                <li @class(['done' => $s['state'] === 'done']) @if ($s['state'] === 'now') aria-current="step" @endif>
                    <button type="button" @if ($s['reachable']) wire:click="goTo('{{ $s['key'] }}')" @else disabled @endif>
                        <span class="dot num">
                            @if ($s['state'] === 'done')
                                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::Check" />
                            @else
                                {{ $i + 1 }}
                            @endif
                        </span>
                        <span class="stack">
                            <span class="name">{{ $s['name'] }}</span>
                            <span class="sub">{{ $s['sub'] }}</span>
                        </span>
                    </button>
                </li>
            @endforeach
        </ol>
        <div class="grow"></div>
        @include('pos.partials.lang')
        @if ($url = $this->supportUrl())
            <a href="{{ $url }}" target="_blank" rel="noopener" class="small">{{ __('onboarding.wizard.help') }}</a>
        @endif
        <form method="POST" action="{{ filament()->getLogoutUrl() }}">
            @csrf
            <button type="submit" class="link small">{{ __('onboarding.wizard.sign_out') }}</button>
        </form>
    </aside>

    <form class="wiz-main" wire:submit="continue">
        <div class="stack g6">
            <span class="muted" style="font-size:14px">{{ __('onboarding.wizard.step_of', ['n' => $this->stepNumber(), 'total' => count($steps)]) }}</span>
            <h1>{{ __('onboarding.'.$step.'.title') }}</h1>
            <span class="lead">{{ __('onboarding.'.$step.'.lead') }}</span>
        </div>

        @include('pos.setup.steps.'.$step)

        @if ($notice)
            <div class="banner banner-info" role="status"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedInformationCircle" />{{ $notice }}</div>
        @endif

        <div class="wiz-foot">
            @if ($step !== 'type')
                <button type="button" class="btn btn-secondary" wire:click="back"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::ArrowLeft" />{{ __('onboarding.wizard.back') }}</button>
            @else
                <span></span>
            @endif
            <div class="row g12">
                @unless (in_array($step, ['type', 'shop'], true))
                    <button type="button" class="btn btn-ghost" wire:click="skip">{{ __('onboarding.wizard.skip') }}</button>
                @endunless
                <button type="submit" class="btn btn-primary" style="min-width:160px" wire:loading.attr="disabled" wire:target="continue,logo">
                    {{ $step === 'qr' ? __('onboarding.wizard.finish') : __('onboarding.wizard.continue') }}
                    @unless ($step === 'qr') <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::ArrowRight" /> @endunless
                </button>
            </div>
        </div>
    </form>

    @if ($step === 'currency')
        @php($p = $this->currencyPreview())
        <aside class="wiz-aside">
            <span class="eyebrow">{{ __('onboarding.currency.preview') }}</span>
            <div class="tile" style="height:120px">
                <span class="stack">
                    <span style="font-weight:600">{{ __('onboarding.currency.sample_item') }}</span>
                    <span class="km muted" style="font-size:12px">{{ __('onboarding.currency.sample_item_km') }}</span>
                </span>
                <span class="num row g6" style="align-items:baseline">
                    @if ($currency === 'usd')
                        <span style="font-weight:600">{{ $p['price'] }}</span><span class="muted small">{{ $p['riel'] }}</span>
                    @else
                        <span style="font-weight:600">{{ $p['riel'] }}</span><span class="muted small">{{ $p['price'] }}</span>
                    @endif
                </span>
            </div>
            <div class="card num stack g6" style="padding:14px;font-size:14px">
                <span class="muted" style="font-size:12px;font-weight:600">{{ __('onboarding.currency.change_example') }}</span>
                <span>{{ __('onboarding.currency.change_line', ['total' => $p['total'], 'paid' => $p['paid']]) }}</span>
                <span style="font-size:22px;font-weight:700;color:var(--color-success-text)">{{ $p['change'] }}</span>
                @if ($p['mix'])
                    <span class="muted small">{{ __('onboarding.currency.or_mix', ['mix' => $p['mix']]) }}</span>
                @endif
            </div>
            <span class="muted small" style="line-height:1.5">{{ __('onboarding.currency.receipt_note', ['rate' => $p['rate']]) }}</span>
        </aside>
    @endif
</div>
