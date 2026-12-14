{{-- 6 code boxes bound to $wire.code, with resend (countdown) and "Send by Telegram". --}}
@props(['resendAction' => 'sendCode', 'telegram' => false])
<div class="otp-box" wire:key="otp-{{ $this->sentTo }}">
    <span class="label num">{{ __('onboarding.otp.enter', ['phone' => $this->displayPhone()]) }}</span>
    <div class="otp-digits" x-data="{
            d: ['', '', '', '', '', ''],
            sync() { $wire.code = this.d.join('') },
            put(i, v) {
                const digits = v.replace(/\D/g, '').split('');
                if (digits.length > 1) { digits.slice(0, 6 - i).forEach((x, k) => this.d[i + k] = x); this.sync(); return }
                this.d[i] = digits[0] ?? ''; this.sync();
                if (this.d[i] && i < 5) $root.children[i + 1].focus();
            },
        }" x-init="$nextTick(() => $root.children[0].focus())">
        @for ($i = 0; $i < 6; $i++)
            <input class="num" inputmode="numeric" autocomplete="{{ $i === 0 ? 'one-time-code' : 'off' }}" maxlength="6"
                aria-label="{{ __('onboarding.otp.digit', ['n' => $i + 1]) }}"
                x-bind:value="d[{{ $i }}]"
                x-on:input="put({{ $i }}, $event.target.value); $event.target.value = d[{{ $i }}]"
                x-on:keydown.backspace="if (! d[{{ $i }}] && {{ $i }} > 0) { $root.children[{{ $i - 1 }}].focus() }">
        @endfor
    </div>
    @error('code') <span class="error" role="alert">{{ $message }}</span> @enderror
    <span class="help num" x-data="{ left: {{ $this->resendIn() }}, init() { const t = setInterval(() => { if (this.left > 0) this.left--; else clearInterval(t) }, 1000) } }">
        {{ __('onboarding.otp.didnt_get') }}
        <button type="button" class="link" x-bind:disabled="left > 0" wire:click="{{ $resendAction }}('sms')">
            <span x-show="left > 0" x-text="@js(__('onboarding.otp.resend_in', ['time' => '__T__'])).replace('__T__', Math.floor(left / 60) + ':' + String(left % 60).padStart(2, '0'))"></span>
            <span x-show="left <= 0">{{ __('onboarding.otp.resend') }}</span>
        </button>
        @if ($telegram)
            · <button type="button" class="link" x-bind:disabled="left > 0" wire:click="{{ $resendAction }}('telegram')">{{ __('onboarding.otp.by_telegram') }}</button>
        @endif
    </span>
</div>
