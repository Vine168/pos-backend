@php
    use App\Services\Money\MoneyFormatter as M;
    use Filament\Support\Icons\Heroicon as H;

    /** @var list<array{branch: \App\Models\Branch, online: int, offline: int, devices: int, printers: int, sales: int, hours: string|null, closed: bool}> $cards */
@endphp

<div class="pos">
    <div class="pos-branch-cards">
        @foreach ($cards as $card)
            @php $branch = $card['branch']; @endphp
            <section class="card card-pad stack" style="gap:6px" aria-label="{{ $branch->name }}">
                <div class="row between" style="gap:12px">
                    <h2 class="pos-card-title pos-ellipsis" style="margin:0">{{ $branch->name }}</h2>
                    @if (! $branch->active)
                        <span class="badge badge-sm b-neutral">{{ __('branches.card.inactive') }}</span>
                    @elseif ($card['offline'] > 0)
                        <span class="badge badge-sm b-warning"><x-filament::icon :icon="H::OutlinedSignalSlash" />{{ trans_choice('branches.card.offline', $card['offline'], ['n' => $card['offline']]) }}</span>
                    @elseif ($card['online'] > 0)
                        <span class="badge badge-sm b-success"><x-filament::icon :icon="H::Check" />{{ __('branches.card.all_synced') }}</span>
                    @else
                        <span class="badge badge-sm b-neutral">{{ __('branches.card.no_devices') }}</span>
                    @endif
                </div>
                <p class="muted" style="margin:0;font-size:13px">
                    {{ collect([$branch->address, $card['closed'] ? __('branches.card.closed_today') : ($card['hours'] ?? __('branches.card.hours_unset'))])->filter()->join(' · ') }}
                </p>
                <p style="margin:0;font-size:14px">
                    {{ trans_choice('branches.devices', $card['devices'], ['n' => $card['devices']]) }}
                    · {{ trans_choice('branches.printers', $card['printers'], ['n' => $card['printers']]) }}
                    · <span class="num">{{ __('branches.card.today', ['amount' => M::usd($card['sales'])]) }}</span>
                </p>
                <div class="row" style="gap:16px;margin-top:6px">
                    {{ ($this->editBranchAction)(['branch' => $branch->id]) }}
                    {{ ($this->branchHoursAction)(['branch' => $branch->id]) }}
                </div>
            </section>
        @endforeach
    </div>
</div>
