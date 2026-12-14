@php
    use App\Enums\PurchaseOrderStatus as S;
    use App\Filament\Office\Resources\PurchaseOrders\PurchaseOrderResource;
    use App\Services\Money\MoneyFormatter as M;
    use Filament\Support\Icons\Heroicon as H;

    $po = $this->record->loadMissing(['lines.stockItem', 'supplier', 'branch', 'creator']);
    $tz = $po->branch->effectiveTimezone();
    $received = $po->status === S::Received;
    $at = fn ($time, string $format = 'j M H:i') => $time?->timezone($tz)->translatedFormat($format);
    // Steps: done (tick), current (filled dot), to do (ring).
    $steps = [
        ['label' => __('inventory.po.step_draft'), 'note' => collect([$po->creator?->name, $at($po->created_at)])->filter()->join(' · '), 'state' => 'done'],
        ['label' => __('inventory.po.step_sent'), 'note' => $po->sent_at ? $at($po->sent_at) : __('inventory.po.step_sent_note'), 'state' => $po->sent_at ? 'done' : ($po->status === S::Draft ? 'now' : 'todo')],
        ['label' => __('inventory.po.step_delivered'), 'note' => $po->expected_on ? __('inventory.po.expected_on', ['date' => $po->expected_on->translatedFormat('D j M')]) : '—', 'state' => $received ? 'done' : ($po->status === S::Sent ? 'now' : 'todo')],
        ['label' => __('inventory.po.step_received'), 'note' => $received ? $at($po->received_at) : __('inventory.po.step_received_note'), 'state' => $received ? 'done' : 'todo'],
    ];
    if ($po->status === S::Cancelled) {
        $steps = [$steps[0], ['label' => S::Cancelled->getLabel(), 'note' => $at($po->cancelled_at), 'state' => 'cancelled']];
    }
    $supplier = $po->supplier;
@endphp

<div class="pos">
<div class="pos-split" style="gap:20px;align-items:flex-start">
    <div class="stack" style="flex:999 1 560px;min-width:0;gap:16px">
        <div class="card" style="overflow-x:auto">
            <div class="row between wrap" style="padding:16px 20px;gap:8px">
                <span class="pos-card-title">{{ __('inventory.po.items') }}</span>
                @if ($po->note)<span class="muted" style="font-size:13px">{{ $po->note }}</span>@endif
            </div>
            <table class="t" style="min-width:600px">
                <thead>
                    <tr>
                        <th scope="col" style="width:34%">{{ __('inventory.item') }}</th>
                        <th scope="col" style="width:12%">{{ __('inventory.unit') }}</th>
                        <th scope="col" class="r" style="width:14%">{{ __('inventory.po.qty') }}</th>
                        @if ($received)<th scope="col" class="r" style="width:14%">{{ __('inventory.po.received') }}</th>@endif
                        <th scope="col" class="r" style="width:20%">{{ __('inventory.po.unit_cost') }}</th>
                        <th scope="col" class="r" style="width:20%">{{ __('inventory.po.line_total') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($po->lines as $line)
                        @php($u = $line->stockItem->unit)
                        <tr>
                            <td style="font-weight:600">{{ $line->stockItem->translate('name') }}</td>
                            <td>{{ $u->displayUnit() }}</td>
                            <td class="num r">{{ $u->displayQty($line->qty) }}</td>
                            @if ($received)
                                <td class="num r {{ $line->received_qty !== null && $line->received_qty < $line->qty ? 'pos-down' : '' }}">{{ $u->displayQty((int) $line->received_qty) }}</td>
                            @endif
                            <td class="num r">{{ M::usd($line->unit_cost_usd_cents) }}</td>
                            <td class="num r" style="font-weight:600">{{ M::usd($line->line_total_usd_cents) }}</td>
                        </tr>
                    @endforeach
                </tbody>
                <tfoot>
                    <tr>
                        <td colspan="{{ $received ? 5 : 4 }}" style="font-weight:700;background:var(--color-bg-surface2);border-top:1px solid var(--color-line-default)">{{ __('inventory.po.total') }}</td>
                        <td class="num r" style="font-weight:700;background:var(--color-bg-surface2);border-top:1px solid var(--color-line-default)">{{ M::usd($po->total_usd_cents) }}</td>
                    </tr>
                </tfoot>
            </table>
        </div>

        <div class="card stack" style="padding:16px 20px;gap:10px">
            <div class="row between wrap" style="gap:8px">
                <span style="font-weight:600">{{ $po->sent_at ? __('inventory.po.message_sent') : __('inventory.po.message') }}</span>
                <div class="row wrap" style="gap:8px">
                    {{ $this->copyAction }}
                    {{ $this->telegramAction }}
                </div>
            </div>
            <div class="num" style="background:var(--color-bg-surface2);border-radius:var(--radius-card);padding:12px 14px;font-size:14px;line-height:1.6;white-space:pre-line">{{ $this->message() }}</div>
        </div>
    </div>

    <div class="stack" style="flex:1 1 340px;min-width:0;gap:16px">
        <div class="card stack" style="padding:16px 20px;gap:12px">
            <span style="font-weight:600">{{ __('products.status') }}</span>
            @foreach ($steps as $step)
                <div class="row" style="gap:10px">
                    @switch($step['state'])
                        @case('done')
                            <span class="pos-step pos-step-done"><x-filament::icon :icon="H::Check" class="pos-ic14" /></span>
                            @break
                        @case('now')
                            <span class="pos-step pos-step-now"></span>
                            @break
                        @case('cancelled')
                            <span class="pos-step pos-step-cancelled"><x-filament::icon :icon="H::XMark" class="pos-ic14" /></span>
                            @break
                        @default
                            <span class="pos-step"></span>
                    @endswitch
                    <span class="stack">
                        <span style="font-weight:600;font-size:14px">{{ $step['label'] }}</span>
                        <span class="muted" style="font-size:12px">{{ $step['note'] }}</span>
                    </span>
                </div>
            @endforeach
            @if ($po->status->isOpen())
                <div class="stack" style="gap:8px">
                    {{ $this->markSentAction }}
                    {{ $this->receiveAction }}
                </div>
            @endif
        </div>

        <div class="card stack" style="padding:16px 20px;gap:6px;font-size:14px">
            <span style="font-weight:600">{{ $supplier->name }}</span>
            @if ($contact = collect([$supplier->contact_name, $supplier->phone, $supplier->telegram ? 'Telegram @'.$supplier->telegram : null])->filter()->join(' · '))
                <span class="muted">{{ $contact }}</span>
            @endif
            @if ($supplier->payment_terms || $supplier->lead_time_days !== null)
                <span class="muted">{{ collect([
                    $supplier->payment_terms ? __('inventory.po.supplier_pays', ['terms' => $supplier->payment_terms]) : null,
                    $supplier->lead_time_days !== null ? trans_choice('inventory.supplier_lead', $supplier->lead_time_days, ['n' => $supplier->lead_time_days]) : null,
                ])->filter()->join(' · ') }}</span>
            @endif
            <a href="{{ PurchaseOrderResource::getUrl('index', ['branch' => $po->branch_id, 'filters' => ['supplier' => ['value' => $supplier->id]]]) }}" style="font-size:13px">{{ __('inventory.po.history') }}</a>
        </div>
    </div>
</div>
</div>
