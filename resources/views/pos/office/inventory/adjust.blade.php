@php
    use App\Enums\StockAdjustmentReason;
    use App\Services\Money\MoneyFormatter as M;
    use Filament\Support\Icons\Heroicon as H;

    $reason = StockAdjustmentReason::from($this->reason);
    $rows = $this->preview();
    $value = $this->previewValue();
    $isCount = $reason === StockAdjustmentReason::Count;
    $chosen = array_column($this->lines, 'item');
    $signed = fn (int $qty, $item): string => ($qty > 0 ? '+' : ($qty < 0 ? "\u{2212}" : '')).$item->format(abs($qty));
@endphp

<x-filament-panels::page>
    <div class="pos stack" style="gap:20px">
        <section class="card card-pad stack" style="gap:16px" aria-labelledby="adjust-title">
            <div class="stack" style="gap:2px">
                <h2 id="adjust-title" style="margin:0;font-size:18px;font-weight:600">{{ __('inventory.adjust.new') }}</h2>
                <span class="muted" style="font-size:14px">{{ $this->branch()?->name }} · {{ __('inventory.today') }}</span>
            </div>

            <div class="stack" style="gap:8px">
                <span class="label">{{ __('inventory.adjust.reason') }}</span>
                <div role="radiogroup" aria-label="{{ __('inventory.adjust.reason') }}" class="row wrap" style="gap:8px">
                    @foreach (StockAdjustmentReason::cases() as $case)
                        <button type="button" role="radio" aria-checked="{{ $case === $reason ? 'true' : 'false' }}" class="chip {{ $case === $reason ? 'chip-on' : '' }}" style="height:44px" wire:click="setReason('{{ $case->value }}')">{{ $case->getLabel() }}</button>
                    @endforeach
                </div>
            </div>

            @if ($reason === StockAdjustmentReason::Transfer)
                <label class="field" style="max-width:320px">
                    <span class="label">{{ __('inventory.adjust.to_branch') }}</span>
                    <select class="input" wire:model="toBranch" @error('toBranch') aria-invalid="true" @enderror>
                        <option value="">—</option>
                        @foreach ($this->otherBranches() as $b)
                            <option value="{{ $b->id }}">{{ $b->name }}</option>
                        @endforeach
                    </select>
                    @error('toBranch')<span class="error">{{ $message }}</span>@enderror
                </label>
            @endif

            @if ($rows !== [])
                <div style="overflow-x:auto">
                    <table class="t" style="min-width:600px;border:1px solid var(--color-line-default);border-radius:var(--radius-card)">
                        <thead>
                            <tr>
                                <th scope="col" style="width:30%">{{ __('inventory.item') }}</th>
                                <th scope="col" style="width:16%">{{ __('inventory.on_hand') }}</th>
                                <th scope="col" style="width:22%">{{ $isCount ? __('inventory.adjust.counted') : __('inventory.adjust.change') }}</th>
                                <th scope="col" style="width:16%">{{ __('inventory.adjust.after') }}</th>
                                <th scope="col" style="width:16%"><span class="sr-only">{{ __('inventory.adjust.remove') }}</span></th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($rows as $i => $row)
                                @php($unit = $row['item']->unit)
                                <tr wire:key="line-{{ $row['item']->id }}">
                                    <td><span style="font-weight:600">{{ $row['item']->translate('name') }}</span></td>
                                    <td class="num">{{ $row['item']->format($row['on_hand']) }}</td>
                                    <td>
                                        <div class="row" style="gap:6px">
                                            <div class="affix" style="height:40px;width:150px" @error("lines.$i.qty") data-invalid @enderror>
                                                <button type="button" aria-label="{{ __('inventory.adjust.less') }}" wire:click="step({{ $i }}, -1)" style="width:36px"><x-filament::icon :icon="H::Minus" class="pos-ic16" /></button>
                                                @if (! $isCount)
                                                    <span aria-hidden="true" style="padding:0">{{ $reason === StockAdjustmentReason::Received ? '+' : "\u{2212}" }}</span>
                                                @endif
                                                <input class="num" inputmode="decimal" wire:model.live.debounce.400ms="lines.{{ $i }}.qty" aria-label="{{ $isCount ? __('inventory.adjust.counted') : __('inventory.adjust.change') }} · {{ $row['item']->translate('name') }}" placeholder="0" style="text-align:center;padding:0 4px;font-weight:600">
                                                <button type="button" aria-label="{{ __('inventory.adjust.more') }}" wire:click="step({{ $i }}, 1)" style="width:36px"><x-filament::icon :icon="H::Plus" class="pos-ic16" /></button>
                                            </div>
                                            <span class="muted">{{ $unit->factor() > 1 ? $unit->displayUnit() : $unit->baseUnit() }}</span>
                                        </div>
                                        @error("lines.$i.qty")<span class="error">{{ $message }}</span>@enderror
                                    </td>
                                    <td class="num" style="font-weight:600">
                                        {{ $row['item']->format($row['after']) }}
                                        @if ($isCount && $row['change'] !== 0)
                                            <span class="muted" style="font-weight:400;font-size:13px">({{ $signed($row['change'], $row['item']) }})</span>
                                        @endif
                                    </td>
                                    <td class="r">
                                        <button type="button" class="btn btn-ghost btn-sm" aria-label="{{ __('inventory.adjust.remove') }}" wire:click="removeLine({{ $i }})" style="width:36px;padding:0;color:var(--color-ink-500)"><x-filament::icon :icon="H::OutlinedTrash" class="pos-ic16" /></button>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <label class="field" style="max-width:360px">
                <span class="label">{{ __('inventory.adjust.add_item') }}</span>
                <select class="input" wire:model.live="addItem" @error('lines') aria-invalid="true" @enderror>
                    <option value="">{{ __('inventory.adjust.pick_item') }}</option>
                    @foreach ($this->stockItems() as $item)
                        @continue(in_array($item->id, $chosen, true))
                        <option value="{{ $item->id }}">{{ $item->translate('name') }}</option>
                    @endforeach
                </select>
                @error('lines')<span class="error">{{ $message }}</span>@enderror
            </label>

            <label class="field">
                <span class="label">{{ __('inventory.adjust.note') }}</span>
                <input class="input" wire:model="note" maxlength="500" style="height:44px">
            </label>

            <div class="row between wrap" style="gap:10px">
                <span class="muted num" style="font-size:13px">
                    @if ($reason === StockAdjustmentReason::Transfer)
                        {{ __('inventory.adjust.value_move') }}
                    @elseif ($reason === StockAdjustmentReason::Received || ($isCount && $value > 0))
                        {{ __('inventory.adjust.value_in', ['value' => M::usd($value)]) }}
                    @else
                        {{ __('inventory.adjust.value_out', ['value' => M::usd(abs($value))]) }}
                    @endif
                </span>
                <button type="button" class="btn btn-primary" wire:click="save" wire:loading.attr="disabled" wire:target="save" @disabled($rows === [])>{{ __('inventory.adjust.save') }}</button>
            </div>
        </section>
    </div>

    {{ $this->table }}
</x-filament-panels::page>
