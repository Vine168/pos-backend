{{-- Admin-Client --}}
@php
    use App\Enums\Module;
    use App\Enums\SubscriptionInvoiceStatus as InvoiceStatus;
    use App\Enums\SubscriptionStatus;
    use App\Filament\Admin\Resources\Tenants\TenantResource;
    use App\Services\Admin\ClientHealth;
    use App\Services\Money\MoneyFormatter as M;
    use Filament\Support\Icons\Heroicon as H;

    $subscription = $tenant->subscription;
    $plan = $subscription?->plan;
    $tz = 'Asia/Phnom_Penh';
    $healthBadge = ['success' => 'b-success', 'info' => 'b-info', 'gray' => 'b-neutral', 'warning' => 'b-warning', 'danger' => 'b-danger'][$health['color']];
    $phone = $owner?->phone ? substr($owner->phone, 0, -6).' ••• '.substr($owner->phone, -3) : null;
@endphp

<x-filament-panels::page>
    <div class="pos">
        <div class="stack" style="gap:20px">
            <div class="row wrap" style="gap:8px">
                <span class="badge {{ $tenant->isActive() ? 'b-success' : 'b-danger' }}">
                    <x-filament::icon :icon="$tenant->isActive() ? H::CheckCircle : H::PauseCircle" />{{ $tenant->status->getLabel() }}
                </span>
                <span class="badge {{ $healthBadge }}"><x-filament::icon :icon="ClientHealth::icon($health['key'])" />{{ $health['label'] }}</span>
            </div>

            <div class="pos-admin-kpis">
                <div class="card pos-kpi">
                    <span class="pos-kpi-label">{{ __('admin.client.plan') }}</span>
                    <span class="pos-kpi-value">{{ $plan ? $plan->translate('name') : '—' }}</span>
                    <span class="num muted">
                        @if ($subscription === null)
                            {{ __('admin.client.no_subscription') }}
                        @elseif ($subscription->status === SubscriptionStatus::Trialing)
                            {{ trans_choice('admin.health.trial', $d = ClientHealth::trialDaysLeft($subscription), ['n' => $d]) }}
                        @else
                            {{ M::usdShort($plan->price_usd_cents) }} / {{ __('admin.interval.'.$plan->interval->value) }} · {{ $subscription->status->getLabel() }}
                        @endif
                    </span>
                </div>
                <div class="card pos-kpi">
                    <span class="pos-kpi-label">{{ __('admin.client.sales_30') }}</span>
                    <span class="num pos-kpi-value">{{ M::usdShort($sales) }}</span>
                    <span class="num muted">{{ trans_choice('admin.n_orders', $orders, ['n' => number_format($orders)]) }}@if ($khqrShare !== null) · {{ __('admin.client.khqr_share', ['n' => $khqrShare]) }}@endif</span>
                </div>
                <div class="card pos-kpi">
                    <span class="pos-kpi-label">{{ __('admin.clients.branches_devices') }}</span>
                    <span class="num pos-kpi-value">{{ $branches }} · {{ $devices->count() }}</span>
                    <span class="muted @if ($offline > 0) pos-down @endif">{{ $offline > 0 ? trans_choice('admin.client.offline', $offline, ['n' => $offline]) : __('admin.client.all_online') }}</span>
                </div>
                <div class="card pos-kpi">
                    <span class="pos-kpi-label">{{ __('admin.client.since') }}</span>
                    <span class="pos-kpi-value">{{ $tenant->created_at?->setTimezone($tz)->translatedFormat('M Y') }}</span>
                    <span class="muted">{{ collect([$owner ? __('admin.client.owner', ['name' => $owner->name]) : null, $phone])->filter()->join(' · ') }}</span>
                </div>
            </div>

            <section class="card" style="overflow-x:auto">
                <h3 class="pos-card-title card-pad" style="margin:0">{{ __('admin.client.devices') }}</h3>
                @if ($devices->isEmpty())
                    <p class="muted card-pad" style="margin:0;padding-top:0">{{ __('admin.client.no_devices') }}</p>
                @else
                    <table class="t">
                        <thead><tr><th>{{ __('admin.client.device') }}</th><th>{{ __('admin.client.branch') }}</th><th>{{ __('admin.client.hardware') }}</th><th>{{ __('admin.clients.last_sync') }}</th><th>{{ __('admin.client.status') }}</th><th>{{ __('admin.sync_errors.last') }}</th><th><span class="sr-only">{{ __('admin.resync.one') }}</span></th></tr></thead>
                        <tbody>
                            @foreach ($devices as $device)
                                <tr>
                                    <td><b>{{ $device->name }}</b></td>
                                    <td>{{ $device->branch->name ?? '—' }}</td>
                                    <td class="muted">{{ $device->hardware() ?? '—' }}</td>
                                    <td class="num">{{ TenantResource::ago($device->last_seen_at) }}</td>
                                    <td>
                                        @if ($device->isOnline())
                                            <span class="badge badge-sm b-success"><x-filament::icon :icon="H::CheckCircle" />{{ __('admin.client.online') }}</span>
                                        @else
                                            <span class="badge badge-sm {{ ClientHealth::isStale($device) ? 'b-danger' : 'b-warning' }}"><x-filament::icon :icon="H::SignalSlash" />{{ __('admin.client.offline_one') }}</span>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($error = $device->latestSyncError)
                                            <span class="stack" style="gap:0">
                                                <span class="badge badge-sm b-danger"><x-filament::icon :icon="H::ExclamationTriangle" />{{ $error->code }}</span>
                                                <span class="muted" style="font-size:13px">{{ TenantResource::ago($error->created_at) }}</span>
                                            </span>
                                        @else
                                            <span class="muted">—</span>
                                        @endif
                                    </td>
                                    <td class="r">
                                        <button type="button" class="btn btn-secondary btn-sm" wire:click="resyncDevice({{ $device->id }})" wire:loading.attr="disabled" wire:target="resyncDevice({{ $device->id }})">
                                            <x-filament::icon :icon="H::OutlinedArrowPath" />{{ __('admin.resync.one') }}
                                        </button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                @endif
            </section>

            @if ($syncErrors->isNotEmpty())
                <section class="card" style="overflow-x:auto">
                    <div class="card-pad stack" style="gap:2px">
                        <h3 class="pos-card-title" style="margin:0">{{ __('admin.sync_errors.title') }}</h3>
                        <span class="muted" style="font-size:14px">{{ __('admin.sync_errors.help', ['days' => \App\Models\SyncError::KEEP_DAYS]) }}</span>
                    </div>
                    <table class="t">
                        <thead><tr><th>{{ __('admin.sync_errors.when') }}</th><th>{{ __('admin.client.device') }}</th><th>{{ __('admin.sync_errors.op') }}</th><th>{{ __('admin.sync_errors.code') }}</th><th>{{ __('admin.sync_errors.message') }}</th></tr></thead>
                        <tbody>
                            @foreach ($syncErrors as $error)
                                <tr>
                                    <td class="num">{{ $error->created_at->timezone($tz)->translatedFormat('j M H:i') }}</td>
                                    <td>{{ $error->device->name ?? '—' }}</td>
                                    <td class="muted">{{ $error->op }}@if ($error->ref) <span class="num">· {{ \Illuminate\Support\Str::limit($error->ref, 8, '') }}</span>@endif</td>
                                    <td><span class="badge badge-sm b-danger"><x-filament::icon :icon="H::ExclamationTriangle" />{{ $error->code }}</span></td>
                                    <td class="muted">{{ $error->message }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </section>
            @endif

            <div class="pos-admin-two">
                <section class="card" style="overflow-x:auto">
                    <div class="card-pad stack" style="gap:2px">
                        <h3 class="pos-card-title" style="margin:0">{{ __('admin.client.invoices') }}</h3>
                        @if ($subscription)
                            <span class="muted" style="font-size:14px">{{ $subscription->cancel_at_period_end
                                ? __('admin.client.ends_on', ['date' => $subscription->current_period_end->translatedFormat('j M')])
                                : __('admin.client.renews_on', ['date' => $subscription->current_period_end->translatedFormat('j M')]) }}</span>
                        @endif
                    </div>
                    @if ($invoices->isEmpty())
                        <p class="muted card-pad" style="margin:0;padding-top:0">{{ __('admin.client.no_invoices') }}</p>
                    @else
                        <table class="t num">
                            <thead><tr><th>{{ __('admin.invoices.invoice') }}</th><th>{{ __('admin.invoices.issued') }}</th><th class="r">{{ __('admin.invoices.amount') }}</th><th>{{ __('admin.client.status') }}</th></tr></thead>
                            <tbody>
                                @foreach ($invoices as $invoice)
                                    <tr>
                                        <td>{{ $invoice->number }}</td>
                                        <td>{{ $invoice->issued_on->translatedFormat('j M Y') }}</td>
                                        <td class="r">{{ M::usd($invoice->amount_usd_cents) }}</td>
                                        <td>
                                            @php $overdue = $invoice->status === InvoiceStatus::Open && $invoice->due_on->isPast(); @endphp
                                            <span class="badge badge-sm {{ match (true) { $invoice->status === InvoiceStatus::Paid => 'b-success', $overdue => 'b-danger', $invoice->status === InvoiceStatus::Open => 'b-warning', default => 'b-neutral' } }}">{{ $overdue ? __('admin.invoices.overdue') : $invoice->status->getLabel() }}</span>
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>

                <section class="card card-pad stack" style="gap:10px">
                    <div class="row between">
                        <h3 class="pos-card-title" style="margin:0">{{ __('admin.client.modules') }}</h3>
                        <a class="link" href="{{ TenantResource::getUrl('edit', ['record' => $tenant]) }}">{{ __('admin.client.change_modules') }}</a>
                    </div>
                    <span class="muted" style="font-size:14px">{{ __('admin.client.modules_help') }}</span>
                    <ul class="pos-modules">
                        @foreach (Module::cases() as $module)
                            @php $on = $tenant->hasModule($module); @endphp
                            <li class="row between">
                                <span class="stack"><b>{{ $module->label() }}</b><span class="muted" style="font-size:13px">{{ __('settings.modules.desc_'.$module->value) }}</span></span>
                                <span class="badge badge-sm {{ $on ? 'b-success' : 'b-neutral' }}">{{ $on ? __('admin.client.on') : __('admin.client.off') }}</span>
                            </li>
                        @endforeach
                    </ul>
                </section>
            </div>

            <div class="pos-admin-two">
                <section class="card" style="overflow-x:auto">
                    <h3 class="pos-card-title card-pad" style="margin:0">{{ __('admin.client.activity') }}</h3>
                    @if ($activity->isEmpty())
                        <p class="muted card-pad" style="margin:0;padding-top:0">{{ __('admin.client.no_activity') }}</p>
                    @else
                        <table class="t">
                            <tbody>
                                @foreach ($activity as $log)
                                    <tr>
                                        <td class="num muted" style="white-space:nowrap">{{ $log->created_at?->setTimezone($tz)->translatedFormat('j M H:i') }}</td>
                                        <td><code>{{ $log->action }}</code></td>
                                        <td class="muted">{{ $log->actor?->getAttribute('name') ?? '—' }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>

                <section class="card" style="overflow-x:auto">
                    <div class="row between card-pad">
                        <h3 class="pos-card-title" style="margin:0">{{ __('admin.client.support') }}</h3>
                        <a class="link" href="{{ \App\Filament\Admin\Pages\Support::getUrl(['client' => $tenant->id]) }}">{{ __('admin.client.open_support') }}</a>
                    </div>
                    @if ($tickets->isEmpty())
                        <p class="muted card-pad" style="margin:0;padding-top:0">{{ __('admin.client.no_tickets') }}</p>
                    @else
                        <table class="t">
                            <tbody>
                                @foreach ($tickets as $ticket)
                                    <tr>
                                        <td><a class="link" href="{{ \App\Filament\Admin\Pages\Support::getUrl(['ticket' => $ticket->id]) }}">{{ $ticket->subject }}</a></td>
                                        <td class="muted num" style="white-space:nowrap">{{ TenantResource::ago($ticket->created_at) }}</td>
                                        <td><span class="badge badge-sm {{ ['open' => 'b-warning', 'waiting' => 'b-info', 'solved' => 'b-success'][$ticket->status->value] }}">{{ $ticket->status->getLabel() }}</span></td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    @endif
                </section>
            </div>
        </div>
    </div>
</x-filament-panels::page>
