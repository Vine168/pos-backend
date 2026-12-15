@php
    use App\Enums\SubscriptionInvoiceStatus;
    use App\Enums\SubscriptionStatus;
    use App\Filament\Office\Pages\BusinessSettings;
    use App\Services\Money\MoneyFormatter as M;
    use Filament\Support\Icons\Heroicon as H;

    $subscription = $this->subscription();
    $plans = $this->plans();
    $invoices = $this->invoices();
    $usage = $this->usage();
    $tenant = auth()->user()->tenant;
    $open = $invoices->where('status', SubscriptionInvoiceStatus::Open)->sortBy('due_on');
    $requested = $this->requestedPlanId();
    $date = fn ($d) => $d?->translatedFormat('j M Y');
    $limit = fn (?int $max, string $what) => $max === null ? __('billing.unlimited_'.$what) : trans_choice('billing.n_'.$what, $max, ['n' => $max]);
    $next = $open->first();
    $price = fn (int $cents) => $cents % 100 === 0 ? '$'.number_format(intdiv($cents, 100)) : M::usd($cents);
@endphp

<x-filament-panels::page>
    <div class="pos"><div class="stack" style="gap:16px">
        @if ($tenant->isSuspendedForBilling())
            <div role="alert" class="card card-pad b-danger">{{ __('billing.suspended_banner') }}</div>
        @elseif ($subscription?->status === SubscriptionStatus::PastDue && $next !== null)
            <div role="alert" class="card card-pad b-warning">
                {{ __('billing.past_due_banner', ['date' => $date($next->due_on->copy()->addDays((int) config('billing.grace_days') + 1))]) }}
            </div>
        @endif

        @if ($subscription === null)
            <div class="card card-pad">{{ __('billing.no_subscription') }}</div>
        @endif

        @if ($plans->isNotEmpty())
            <div class="pos-plan-cards">
                @foreach ($plans as $plan)
                    @php $current = $subscription?->plan_id === $plan->id; @endphp
                    <section class="card card-pad stack pos-plan {{ $current ? 'pos-plan-current' : '' }}" style="gap:6px" aria-label="{{ $plan->translate('name') }}">
                        <div class="row between">
                            <h2 class="pos-card-title" style="margin:0">{{ $plan->translate('name') }}</h2>
                            @if ($current)
                                <span class="badge badge-sm b-brand">{{ __('billing.current') }}</span>
                            @endif
                        </div>
                        <p style="margin:0"><span class="num pos-plan-price">{{ $price($plan->price_usd_cents) }}</span> <span class="muted">{{ __('billing.per_'.$plan->interval->value) }}</span></p>
                        <p class="muted" style="margin:0;font-size:13px">
                            {{ __('billing.plan_summary', ['branches' => $limit($plan->max_branches, 'branches'), 'devices' => $limit($plan->max_devices, 'devices')]) }}
                            · {{ collect($plan->moduleValues())->map(fn ($m) => \App\Enums\Module::tryFrom($m)?->label())->filter()->join(', ') }}
                        </p>
                        @if (! $current && $subscription !== null)
                            <div style="margin-top:8px">
                                @if ($requested === $plan->id)
                                    <span class="badge badge-sm b-info"><x-filament::icon :icon="H::OutlinedClock" />{{ __('billing.requested') }}</span>
                                @else
                                    {{ ($this->requestPlanAction)(['plan' => $plan->id]) }}
                                @endif
                            </div>
                        @endif
                    </section>
                @endforeach
            </div>
        @endif

        @if ($subscription !== null)
            <section class="card card-pad stack" style="gap:12px" aria-labelledby="next-title">
                <div>
                    <h2 id="next-title" class="pos-card-title" style="margin:0">{{ __('billing.next_payment') }}</h2>
                    <p class="muted" style="margin:2px 0 0;font-size:13px">
                        {{ $subscription->cancel_at_period_end ? __('billing.cancels', ['date' => $date($subscription->current_period_end)]) : __('billing.next_payment_desc') }}
                    </p>
                </div>
                <dl class="pos-facts">
                    <div>
                        <dt>{{ __('billing.amount') }}</dt>
                        <dd class="num" style="font-weight:600;font-size:16px">{{ M::usd($next?->amount_usd_cents ?? $this->nextAmount()) }}</dd>
                    </div>
                    <div>
                        <dt>{{ $next ? __('billing.due') : __('billing.date') }}</dt>
                        <dd>{{ $date($next?->due_on ?? $subscription->current_period_end) }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('billing.pay_with') }}</dt>
                        <dd>{{ __('billing.pay_with_value') }}</dd>
                    </div>
                    <div>
                        <dt>{{ __('billing.usage') }}</dt>
                        <dd>
                            @foreach (['branches', 'devices'] as $what)
                                {{ $usage[$what]['used'] }} / {{ $usage[$what]['max'] ?? __('billing.unlimited') }} {{ __('billing.'.$what) }}@if (! $loop->last) · @endif
                            @endforeach
                        </dd>
                    </div>
                </dl>
                @if ($next !== null && filled(config('billing.payment_instructions')))
                    <div class="card card-pad b-info" role="note">
                        <strong>{{ __('billing.how_to_pay') }}</strong>
                        <div style="white-space:pre-line;margin-top:4px">{{ config('billing.payment_instructions') }}</div>
                        <p style="margin:6px 0 0;font-size:13px">{{ __('billing.pay_reference', ['number' => $next->number]) }}</p>
                    </div>
                @endif
                <div class="row" style="gap:12px;flex-wrap:wrap">
                    @if ($this->keepAction->isVisible())
                        {{ $this->keepAction }}
                    @endif
                    <a class="link" href="{{ BusinessSettings::getUrl() }}#tax">{{ __('billing.billing_details') }}</a>
                </div>
            </section>
        @endif

        @if (($addons = $this->addons()) !== [])
            <section class="card" aria-labelledby="addons-title">
                <div class="card-pad stack" style="gap:2px;padding-bottom:8px">
                    <h2 id="addons-title" class="pos-card-title" style="margin:0">{{ __('billing.addons.title') }}</h2>
                    <p class="muted" style="margin:0;font-size:13px">{{ __('billing.addons.desc') }}</p>
                </div>
                <ul class="pos-modules" role="list" style="padding:0 20px 16px">
                    @foreach ($addons as $addon)
                        <li class="row between wrap" style="gap:12px">
                            <span class="stack" style="gap:2px">
                                <strong>{{ $addon['module']->label() }}</strong>
                                <span class="muted" style="font-size:13px">{{ __('settings.modules.desc_'.$addon['module']->value) }}</span>
                            </span>
                            <span class="row" style="gap:12px">
                                <span class="num">{{ M::usd($addon['cents']) }} {{ __('billing.per_month') }}</span>
                                @if ($addon['on'])
                                    <span class="badge badge-sm b-success"><x-filament::icon :icon="H::Check" />{{ __('settings.modules.on') }}</span>
                                @endif
                                {{ ($this->addonAction)(['module' => $addon['module']->value, 'on' => ! $addon['on']]) }}
                            </span>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif

        <section class="card" style="overflow-x:auto" aria-labelledby="inv-title">
            <div style="padding:16px 20px">
                <h2 id="inv-title" class="pos-card-title" style="margin:0">{{ __('billing.invoices') }}</h2>
            </div>
            @if ($invoices->isEmpty())
                <p class="muted" style="padding:0 20px 16px;margin:0">{{ __('billing.no_invoices') }}</p>
            @else
                <table class="t" style="min-width:560px">
                    <thead>
                        <tr>
                            <th scope="col">{{ __('billing.invoice') }}</th>
                            <th scope="col">{{ __('billing.date') }}</th>
                            <th scope="col">{{ __('billing.plan') }}</th>
                            <th scope="col" class="r">{{ __('billing.amount') }}</th>
                            <th scope="col">{{ __('billing.status') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($invoices as $invoice)
                            @php
                                $overdue = $invoice->status === SubscriptionInvoiceStatus::Open && $invoice->due_on->isPast();
                                [$class, $icon] = match (true) {
                                    $invoice->status === SubscriptionInvoiceStatus::Paid => ['b-success', H::Check],
                                    $overdue => ['b-danger', H::OutlinedExclamationTriangle],
                                    $invoice->status === SubscriptionInvoiceStatus::Open => ['b-warning', H::OutlinedClock],
                                    default => ['b-neutral', null],
                                };
                            @endphp
                            <tr>
                                <td style="font-weight:600">{{ $invoice->number }}</td>
                                <td>{{ $date($invoice->issued_on) }}</td>
                                <td>{{ $invoice->summary() }}</td>
                                <td class="r num">{{ M::usd($invoice->amount_usd_cents) }}</td>
                                <td>
                                    <span class="badge badge-sm {{ $class }}">@if ($icon)<x-filament::icon :icon="$icon" />@endif{{ $invoice->status->label() }}</span>
                                    @if ($invoice->status === SubscriptionInvoiceStatus::Open)
                                        <span class="muted" style="font-size:13px">{{ __('billing.due') }} {{ $date($invoice->due_on) }}</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            @endif
        </section>

        @if ($subscription !== null && ! $subscription->cancel_at_period_end)
            <div class="row between" style="gap:12px;flex-wrap:wrap">
                <p class="muted" style="margin:0;font-size:13px">{{ __('billing.cancel_note') }}</p>
                {{ $this->cancelAction }}
            </div>
        @endif
    </div></div>
</x-filament-panels::page>
