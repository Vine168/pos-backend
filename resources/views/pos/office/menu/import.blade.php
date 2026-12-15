{{-- BO-Import --}}
@php
    use App\Services\Menu\ProductImport as I;
    use App\Services\Money\MoneyFormatter as M;
    use Filament\Support\Icons\Heroicon as H;

    $reviewed = $step === 3 ? $this->reviewed() : [];
    $counts = collect($reviewed)->countBy('status');
    $importable = ($counts[I::READY] ?? 0) + ($counts[I::CHECK] ?? 0);
    $shown = $onlyProblems ? array_values(array_filter($reviewed, fn ($r) => $r['status'] !== I::READY)) : $reviewed;
    $badge = [I::READY => ['b-success', H::CheckCircle], I::CHECK => ['b-warning', H::ExclamationCircle], I::FIX => ['b-danger', H::XCircle]];
@endphp

<x-filament-panels::page>
    <div class="pos">
        <div class="stack" style="gap:16px">
            <ol class="pos-wiz" aria-label="{{ __('import.title') }}">
                @foreach ([1, 2, 3] as $n)
                    <li @class(['pos-wiz-done' => $n < $step, 'pos-wiz-now' => $n === $step]) @if ($n === $step) aria-current="step" @endif>
                        <span class="pos-wiz-dot">@if ($n < $step)<x-filament::icon :icon="H::Check" class="pos-ic14" />@else{{ $n }}@endif</span>
                        {{ __('import.steps.'.$n) }}
                    </li>
                @endforeach
            </ol>

            @if ($step === 1)
                <div class="card card-pad stack" style="gap:12px">
                    <label class="pos-drop">
                        <x-filament::icon :icon="H::OutlinedArrowUpTray" class="pos-empty-icon" />
                        <strong>{{ __('import.choose') }}</strong>
                        <span class="muted">{{ __('import.choose_help') }}</span>
                        <input type="file" wire:model="file" accept=".csv,.xlsx,text/csv,text/plain,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet">
                    </label>
                    <div wire:loading wire:target="file" class="muted">{{ __('import.reading') }}</div>
                    @error('file')<p class="pos-import-error" role="alert">{{ $message }}</p>@enderror
                    <p class="muted" style="margin:0">{{ __('import.csv_help') }}</p>
                    <button type="button" class="link" style="align-self:flex-start" wire:click="template">{{ __('import.template') }}</button>
                </div>
            @elseif ($step === 2)
                <div class="card" style="overflow-x:auto">
                    <p class="card-pad muted" style="margin:0">{{ __('import.match_help', ['file' => $fileName, 'n' => count($rows)]) }}</p>
                    <table class="t">
                        <thead><tr><th>{{ __('import.field') }}</th><th>{{ __('import.column') }}</th><th>{{ __('import.example') }}</th></tr></thead>
                        <tbody>
                            @foreach (I::FIELDS as $field)
                                <tr>
                                    <td><b>{{ __('import.fields.'.$field) }}</b>@if (in_array($field, I::REQUIRED, true)) <span class="muted">· {{ __('import.needed') }}</span>@endif</td>
                                    <td>
                                        <select class="input" style="max-width:320px" wire:model.live="mapping.{{ $field }}" aria-label="{{ __('import.fields.'.$field) }}">
                                            <option value="">{{ __('import.not_in_file') }}</option>
                                            @foreach ($headers as $i => $header)
                                                <option value="{{ $i }}">{{ $header !== '' ? $header : __('import.column_n', ['n' => $i + 1]) }}</option>
                                            @endforeach
                                        </select>
                                        @error('mapping.'.$field)<p class="pos-import-error" role="alert">{{ $message }}</p>@enderror
                                    </td>
                                    <td class="muted">{{ ($mapping[$field] ?? '') !== '' && ($mapping[$field] ?? null) !== null ? ($rows[0][(int) $mapping[$field]] ?? '') : '—' }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <div class="row" style="gap:8px">
                    <button type="button" class="btn btn-secondary" wire:click="restart">{{ __('import.back') }}</button>
                    <button type="button" class="btn btn-primary" wire:click="review">{{ __('import.next') }}</button>
                </div>
            @else
                <div class="pos-import-counts">
                    <div class="card pos-kpi"><span class="num pos-kpi-value" style="color:var(--color-success-text)">{{ $counts[I::READY] ?? 0 }}</span><span class="muted">{{ __('import.counts.ready') }}</span></div>
                    <div class="card pos-kpi"><span class="num pos-kpi-value" style="color:var(--color-warning-text)">{{ $counts[I::CHECK] ?? 0 }}</span><span class="muted">{{ __('import.counts.check') }}</span></div>
                    <div class="card pos-kpi"><span class="num pos-kpi-value" style="color:var(--color-danger-strong)">{{ $counts[I::FIX] ?? 0 }}</span><span class="muted">{{ __('import.counts.fix') }}</span></div>
                </div>

                <div class="card" style="overflow-x:auto">
                    <div class="row between wrap card-pad" style="gap:12px">
                        <span><b>{{ $fileName }}</b> <span class="muted">· {{ trans_choice('import.n_rows', count($rows), ['n' => count($rows)]) }}</span></span>
                        <span class="row" style="gap:16px">
                            <label class="row" style="gap:8px;cursor:pointer"><input type="checkbox" wire:model.live="onlyProblems"> {{ __('import.only_problems') }}</label>
                            <button type="button" class="link" wire:click="restart">{{ __('import.upload_fixed') }}</button>
                        </span>
                    </div>
                    <table class="t">
                        <thead><tr><th class="r">{{ __('import.row') }}</th><th>{{ __('import.fields.name_en') }}</th><th>{{ __('import.fields.name_km') }}</th><th>{{ __('import.fields.category') }}</th><th class="r">{{ __('import.fields.price') }}</th><th>{{ __('import.status') }}</th></tr></thead>
                        <tbody>
                            @forelse ($shown as $r)
                                <tr>
                                    <td class="r num muted">{{ $r['row'] }}</td>
                                    <td><b>{{ $r['name_en'] !== '' ? $r['name_en'] : '—' }}</b></td>
                                    <td lang="km">{{ $r['name_km'] !== '' ? $r['name_km'] : '—' }}</td>
                                    <td>{{ $r['category'] !== '' ? $r['category'] : '—' }}</td>
                                    <td class="r num">{{ $r['price'] === null ? '—' : M::usd($r['price']) }}</td>
                                    <td>
                                        <span class="badge badge-sm {{ $badge[$r['status']][0] }}"><x-filament::icon :icon="$badge[$r['status']][1]" />{{ __('import.statuses.'.$r['status']) }}</span>
                                        @if ($r['note'])<div class="muted" style="font-size:13px;margin-top:4px">{{ $r['note'] }}</div>@endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="muted">{{ __('import.no_problems') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                <p class="muted" style="margin:0">{{ __('import.skip_note') }}</p>
                <div class="row" style="gap:8px">
                    <button type="button" class="btn btn-secondary" wire:click="back">{{ __('import.back') }}</button>
                    <button type="button" class="btn btn-primary" wire:click="import" wire:loading.attr="disabled" @disabled($importable === 0)>{{ trans_choice('import.import_n', $importable, ['n' => $importable]) }}</button>
                </div>
            @endif
        </div>
    </div>
</x-filament-panels::page>
