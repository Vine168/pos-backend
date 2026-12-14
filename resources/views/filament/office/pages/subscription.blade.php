@php
    use App\Enums\SubscriptionInvoiceStatus;
    use App\Enums\SubscriptionStatus;
    use App\Services\Money\MoneyFormatter;

    $subscription = $this->subscription();
    $invoices = $this->invoices();
    $usage = $this->usage();
    $tenant = auth()->user()->tenant;
    $open = $invoices->where('status', SubscriptionInvoiceStatus::Open);
    $instructions = config('billing.payment_instructions');
    $date = fn ($d) => $d?->translatedFormat('j M Y');
    $cell = 'padding: .5rem .75rem; border-bottom: 1px solid rgb(229 231 235);';
@endphp

<x-filament-panels::page>
    @if ($tenant->isSuspendedForBilling())
        <div role="alert" style="padding: 1rem; border-radius: .75rem; background: rgb(254 242 242); color: rgb(153 27 27);">
            {{ __('billing.suspended_banner') }}
        </div>
    @elseif ($subscription?->status === SubscriptionStatus::PastDue && $open->isNotEmpty())
        <div role="alert" style="padding: 1rem; border-radius: .75rem; background: rgb(255 251 235); color: rgb(146 64 14);">
            {{ __('billing.past_due_banner', ['date' => $date($open->min('due_on')->copy()->addDays((int) config('billing.grace_days') + 1))]) }}
        </div>
    @endif

    <x-filament::section :heading="__('billing.plan')">
        @if ($subscription === null)
            <p>{{ __('billing.no_subscription') }}</p>
        @else
            <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(11rem, 1fr)); gap: 1rem;">
                <div>
                    <div style="font-size: .875rem; opacity: .7;">{{ __('billing.plan') }}</div>
                    <div style="font-size: 1.25rem; font-weight: 600;">{{ $subscription->plan->translate('name') }}</div>
                </div>
                <div>
                    <div style="font-size: .875rem; opacity: .7;">{{ __('billing.status') }}</div>
                    <x-filament::badge :color="match ($subscription->status) { SubscriptionStatus::Active, SubscriptionStatus::Trialing => 'success', SubscriptionStatus::PastDue => 'warning', default => 'danger' }">
                        {{ $subscription->status->label() }}
                    </x-filament::badge>
                </div>
                <div>
                    <div style="font-size: .875rem; opacity: .7;">{{ __('billing.price') }}</div>
                    <div>{{ MoneyFormatter::usd($subscription->plan->price_usd_cents) }} · {{ $subscription->plan->interval->label() }}</div>
                </div>
                <div>
                    <div style="font-size: .875rem; opacity: .7;">{{ $subscription->status === SubscriptionStatus::Trialing ? __('billing.trial_ends') : __('billing.period') }}</div>
                    <div>{{ $date($subscription->current_period_start) }} – {{ $date($subscription->current_period_end->copy()->subDay()) }}</div>
                </div>
            </div>
            @if ($subscription->cancel_at_period_end)
                <p style="margin-top: .75rem;">{{ __('billing.cancels', ['date' => $date($subscription->current_period_end)]) }}</p>
            @endif

            <div style="margin-top: 1rem; font-size: .875rem; opacity: .7;">{{ __('billing.usage') }}</div>
            <div>
                @foreach (['branches', 'devices'] as $what)
                    {{ $usage[$what]['used'] }} / {{ $usage[$what]['max'] ?? __('billing.unlimited') }} {{ __('billing.'.$what) }}@if (! $loop->last) · @endif
                @endforeach
            </div>
        @endif
    </x-filament::section>

    @if ($open->isNotEmpty() && filled($instructions))
        <x-filament::section :heading="__('billing.how_to_pay')">
            <div style="white-space: pre-line;">{{ $instructions }}</div>
            <p style="margin-top: .5rem; font-size: .875rem; opacity: .7;">{{ __('billing.pay_reference', ['number' => $open->first()->number]) }}</p>
        </x-filament::section>
    @endif

    <x-filament::section :heading="__('billing.invoices')">
        @if ($invoices->isEmpty())
            <p>{{ __('billing.no_invoices') }}</p>
        @else
            <div style="overflow-x: auto;">
                <table style="width: 100%; border-collapse: collapse; font-size: .875rem;">
                    <thead>
                        <tr style="text-align: left;">
                            <th style="{{ $cell }}">{{ __('billing.number') }}</th>
                            <th style="{{ $cell }}">{{ __('billing.period') }}</th>
                            <th style="{{ $cell }} text-align: right;">{{ __('billing.amount') }}</th>
                            <th style="{{ $cell }}">{{ __('billing.due') }}</th>
                            <th style="{{ $cell }}">{{ __('billing.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            <tr>
                                <td style="{{ $cell }}">{{ $invoice->number }}</td>
                                <td style="{{ $cell }}">{{ $date($invoice->period_start) }} – {{ $date($invoice->period_end->copy()->subDay()) }}</td>
                                <td style="{{ $cell }} text-align: right; font-variant-numeric: tabular-nums;">{{ MoneyFormatter::usd($invoice->amount_usd_cents) }}</td>
                                <td style="{{ $cell }}">{{ $date($invoice->due_on) }}</td>
                                <td style="{{ $cell }}">
                                    <x-filament::badge :color="match ($invoice->status) { SubscriptionInvoiceStatus::Paid => 'success', SubscriptionInvoiceStatus::Open => ($invoice->due_on->isPast() ? 'danger' : 'warning'), default => 'gray' }">
                                        {{ $invoice->status->label() }}
                                    </x-filament::badge>
                                    @if ($invoice->paid_at)
                                        <span style="opacity: .7;">{{ __('billing.paid_on') }} {{ $date($invoice->paid_at->timezone('Asia/Phnom_Penh')) }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </x-filament::section>
</x-filament-panels::page>
