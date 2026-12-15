{{-- Admin-Support --}}
@php
    use App\Enums\SupportTicketStatus as Status;
    use App\Filament\Admin\Resources\Tenants\TenantResource;
    use App\Services\Admin\ClientHealth;
    use Filament\Support\Icons\Heroicon as H;

    $tickets = $this->tickets();
    $current = $this->current();
    $open = $tickets->where('status', Status::Open)->count();
    $statusBadge = ['open' => 'b-warning', 'waiting' => 'b-info', 'solved' => 'b-success'];
    $tz = 'Asia/Phnom_Penh';
@endphp

<x-filament-panels::page>
    <div class="pos">
        <div class="pos-support">
            <section class="card pos-inbox" aria-label="{{ __('admin.support.inbox') }}">
                <div class="card-pad stack" style="gap:2px">
                    <h3 class="pos-card-title" style="margin:0">{{ trans_choice('admin.support.inbox_open', $open, ['n' => $open]) }}</h3>
                    <span class="muted" style="font-size:13px">{{ __('admin.support.from') }}</span>
                </div>
                @forelse ($tickets as $t)
                    <button type="button" wire:click="open({{ $t->id }})" @class(['pos-inbox-item', 'is-current' => $current?->id === $t->id])>
                        <span class="row between" style="gap:8px"><b>{{ $t->tenant->name }}</b><span class="muted num" style="font-size:12px">{{ TenantResource::ago($t->created_at) }}</span></span>
                        <span style="font-size:14px">{{ $t->subject }}</span>
                        <span><span class="badge badge-sm {{ $statusBadge[$t->status->value] }}">{{ $t->status->getLabel() }}</span></span>
                    </button>
                @empty
                    <p class="muted card-pad" style="margin:0;padding-top:0">{{ __('admin.support.empty') }}</p>
                @endforelse
            </section>

            @if ($current)
                @php
                    $tenant = $current->tenant;
                    $health = $this->health($current);
                    $devices = $this->devices($current);
                @endphp
                <div class="stack" style="gap:16px;min-width:0">
                    <section class="card card-pad stack" style="gap:10px">
                        <div class="row between wrap" style="gap:8px">
                            <h2 style="margin:0;font-size:20px">{{ $current->subject }}</h2>
                            <span class="badge {{ ['success' => 'b-success', 'info' => 'b-info', 'gray' => 'b-neutral', 'warning' => 'b-warning', 'danger' => 'b-danger'][$health["color"]] }}"><x-filament::icon :icon="\App\Services\Admin\ClientHealth::icon($health['key'])" />{{ $health['label'] }}</span>
                        </div>
                        <span class="muted" style="font-size:14px">
                            <a class="link" href="{{ TenantResource::getUrl('view', ['record' => $tenant]) }}">{{ $tenant->name }}</a>
                            · {{ collect([$current->user ? __('admin.support.by', ['name' => $current->user->name]) : null, $tenant->business_type->getLabel(), $tenant->subscription?->plan->translate('name')])->filter()->join(' · ') }}
                            · {{ $current->created_at?->setTimezone($tz)->translatedFormat('j M H:i') }}
                        </span>
                        @if ($current->body)
                            <blockquote class="pos-quote">{{ $current->body }}</blockquote>
                        @endif
                        <div class="row wrap" style="gap:8px">
                            @foreach (Status::cases() as $status)
                                <button type="button" class="btn btn-sm {{ $current->status === $status ? 'btn-primary' : 'btn-secondary' }}" wire:click="setStatus('{{ $status->value }}')" @if ($current->status === $status) aria-pressed="true" @endif>{{ $status->getLabel() }}</button>
                            @endforeach
                        </div>
                    </section>

                    <section class="card" style="overflow-x:auto">
                        <h3 class="pos-card-title card-pad" style="margin:0">{{ __('admin.support.devices') }}</h3>
                        @if ($devices->isEmpty())
                            <p class="muted card-pad" style="margin:0;padding-top:0">{{ __('admin.client.no_devices') }}</p>
                        @else
                            <table class="t">
                                <thead><tr><th>{{ __('admin.client.device') }}</th><th>{{ __('admin.client.branch') }}</th><th>{{ __('admin.clients.last_sync') }}</th><th>{{ __('admin.client.status') }}</th><th>{{ __('admin.sync_errors.last') }}</th></tr></thead>
                                <tbody>
                                    @foreach ($devices as $device)
                                        <tr>
                                            <td><b>{{ $device->name }}</b><div class="muted" style="font-size:13px">{{ $device->hardware() }}</div></td>
                                            <td>{{ $device->branch->name ?? '—' }}</td>
                                            <td class="num">{{ $device->last_seen_at?->setTimezone($tz)->translatedFormat('j M H:i') ?? '—' }}</td>
                                            <td>
                                                @if ($device->isOnline())
                                                    <span class="badge badge-sm b-success"><x-filament::icon :icon="H::CheckCircle" />{{ __('admin.client.online') }}</span>
                                                @else
                                                    <span class="badge badge-sm {{ ClientHealth::isStale($device) ? 'b-danger' : 'b-warning' }}"><x-filament::icon :icon="H::SignalSlash" />{{ __('admin.client.offline_one') }}</span>
                                                @endif
                                            </td>
                                            <td>
                                                @if ($error = $device->latestSyncError)
                                                    <span class="badge badge-sm b-danger" title="{{ $error->message }}"><x-filament::icon :icon="H::ExclamationTriangle" />{{ $error->code }}</span>
                                                    <div class="muted" style="font-size:13px">{{ $error->created_at->setTimezone($tz)->translatedFormat('j M H:i') }}</div>
                                                @else
                                                    <span class="muted">—</span>
                                                @endif
                                            </td>
                                        </tr>
                                    @endforeach
                                </tbody>
                            </table>
                        @endif
                    </section>

                    <section class="card card-pad stack" style="gap:12px">
                        <h3 class="pos-card-title" style="margin:0">{{ __('admin.support.tools') }}</h3>
                        <div class="row wrap" style="gap:8px">
                            @if ($this->applyPlanAction->isVisible())
                                {{ $this->applyPlanAction }}
                            @endif
                            {{ $this->replyAction }}
                            {{ $this->noteAction }}
                            <a class="btn btn-secondary btn-sm" href="{{ TenantResource::getUrl('view', ['record' => $tenant]) }}">{{ __('admin.support.open_client') }}</a>
                        </div>
                        @foreach ($current->meta['replies'] ?? [] as $reply)
                            <div class="panel" style="padding:12px;border-left:3px solid var(--color-info-fill)">
                                <div class="muted" style="font-size:12px"><x-filament::icon :icon="H::OutlinedPaperAirplane" style="width:14px;height:14px;display:inline" /> {{ __('admin.support.replied', ['name' => $reply['by']]) }} · {{ \Illuminate\Support\Carbon::parse($reply['at'])->setTimezone($tz)->translatedFormat('j M H:i') }}</div>
                                <div style="white-space:pre-line">{{ $reply['text'] }}</div>
                            </div>
                        @endforeach
                        @foreach ($current->meta['notes'] ?? [] as $note)
                            <div class="panel" style="padding:12px">
                                <div class="muted" style="font-size:12px">{{ $note['by'] }} · {{ \Illuminate\Support\Carbon::parse($note['at'])->setTimezone($tz)->translatedFormat('j M H:i') }}</div>
                                <div style="white-space:pre-line">{{ $note['text'] }}</div>
                            </div>
                        @endforeach
                        <p class="muted" style="margin:0;font-size:13px">{{ __('admin.support.audit_note') }}</p>
                    </section>
                </div>
            @endif
        </div>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
