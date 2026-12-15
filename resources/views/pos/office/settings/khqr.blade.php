@php
    use App\Enums\KhqrMethod;
    /** @var array{method?: string, account_id?: string, merchant_name?: string, currencies?: list<string>, expiry_minutes?: int}|null $khqr */
    /** @var \Illuminate\Support\Carbon|null $last */
    /** @var string|null $payway merchant id of the connected ABA PayWay account */
    /** @var bool $paywayOffered */
    $account = (string) ($khqr['account_id'] ?? '');
    $masked = mb_strlen($account) > 4 ? str_repeat('•', 3).' '.mb_substr($account, -4) : $account;
@endphp

<div class="pos">
    @if ($khqr !== null || $payway !== null)
        <dl class="pos-facts">
            @if ($paywayOffered || $payway !== null)
                <div>
                    <dt>{{ __('settings.khqr.payway_title') }}</dt>
                    <dd>
                        @if ($payway !== null)
                            <strong>{{ __('settings.khqr.payway_connected') }}</strong><br><span class="muted">{{ __('settings.khqr.merchant_id') }} · {{ $payway }}</span>
                        @else
                            <span class="muted">{{ __('settings.khqr.payway_not_connected') }}</span>
                        @endif
                    </dd>
                </div>
            @endif
            <div>
                <dt>{{ __('settings.khqr.account') }}</dt>
                <dd><strong>{{ $khqr['merchant_name'] ?? '' }}</strong><br><span class="muted">{{ KhqrMethod::tryFrom($khqr['method'] ?? '')?->label() }} · {{ $masked }}</span></dd>
            </div>
            <div>
                <dt>{{ __('settings.khqr.currencies') }}</dt>
                <dd>{{ collect($khqr['currencies'] ?? [])->map(fn ($c) => strtoupper($c))->join(' · ') }}</dd>
            </div>
            <div>
                <dt>{{ __('settings.khqr.expires') }}</dt>
                <dd>{{ __('settings.khqr.minutes', ['n' => $khqr['expiry_minutes'] ?? 5]) }}</dd>
            </div>
            <div>
                <dt>{{ __('settings.khqr.last') }}</dt>
                <dd>{{ $last?->translatedFormat('j M H:i') ?? __('settings.khqr.never') }}</dd>
            </div>
        </dl>
    @endif
    <p class="help" style="margin:12px 0">{{ $payway !== null ? __('settings.khqr.live') : ($paywayOffered ? __('settings.khqr.connect_hint') : __('onboarding.khqr.not_live')) }}</p>
    <div class="row" style="gap:16px">
        @if ($paywayOffered || $payway !== null)
            {{ $this->paywayAction }}
        @endif
        {{ $this->khqrAction }}
        @if ($payway !== null)
            {{ $this->paywayDisconnectAction }}
        @endif
        @if ($khqr !== null)
            {{ $this->khqrDisconnectAction }}
        @endif
    </div>
</div>
