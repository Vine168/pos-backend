@php($items = $this->sampleItems())
@php($cats = $this->sampleCategories())
@php($added = $this->productsAdded())
@if ($added !== null)
    <div class="banner banner-success" role="status"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedCheckCircle" />{{ __('onboarding.products.added', ['count' => $added]) }}</div>
@elseif ($items === [])
    <div class="banner banner-info" role="note"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedInformationCircle" />{{ __('onboarding.products.no_sample') }}</div>
@else
    <div class="row g8 wrap" role="radiogroup">
        <button type="button" role="radio" class="chip" aria-checked="{{ $productMode === 'sample' ? 'true' : 'false' }}" wire:click="$set('productMode', 'sample')">{{ __('onboarding.products.sample', ['count' => count($items)]) }}</button>
        <button type="button" role="radio" class="chip" aria-checked="{{ $productMode === 'import' ? 'true' : 'false' }}" wire:click="$set('productMode', 'import')"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedArrowUpTray" />{{ __('onboarding.products.import') }}</button>
        <button type="button" role="radio" class="chip" aria-checked="{{ $productMode === 'empty' ? 'true' : 'false' }}" wire:click="$set('productMode', 'empty')">{{ __('onboarding.products.empty') }}</button>
    </div>

    @if ($productMode === 'sample')
        @php($shown = $showAll ? $items : array_slice($items, 0, 6))
        <div class="card" style="overflow:hidden">
            <table class="t">
                <thead><tr>
                    <th style="width:44px"><span class="sr-only">{{ __('onboarding.products.keep', ['name' => '']) }}</span></th>
                    <th>{{ __('onboarding.products.item') }}</th>
                    <th>{{ __('onboarding.products.category') }}</th>
                    <th class="r">{{ __('onboarding.products.price') }}</th>
                    <th class="r">{{ __('onboarding.products.riel') }}</th>
                </tr></thead>
                <tbody>
                @foreach ($shown as $item)
                    <tr wire:key="sample-{{ $item['key'] }}">
                        <td><input type="checkbox" class="check" wire:model.live="keep.{{ $item['key'] }}" aria-label="{{ __('onboarding.products.keep', ['name' => $item['name']['en']]) }}"></td>
                        <td>
                            <span class="stack">
                                <span style="font-weight:600">{{ $item['name']['en'] }}</span>
                                <span class="km muted" style="font-size:12px">{{ $item['name']['km'] }}</span>
                            </span>
                        </td>
                        <td class="soft">{{ $cats[$item['category']][app()->getLocale()] ?? $cats[$item['category']]['en'] }}</td>
                        <td class="r">
                            <span class="affix" style="height:40px;width:120px;margin-left:auto" @error('prices.'.$item['key']) data-invalid @enderror>
                                <span>$</span>
                                <input class="num" inputmode="decimal" wire:model.live.debounce.400ms="prices.{{ $item['key'] }}" style="text-align:right;font-weight:600;padding:0 10px" aria-label="{{ __('onboarding.products.price') }} · {{ $item['name']['en'] }}">
                            </span>
                        </td>
                        <td class="r num muted">{{ $this->rielFor($item['key']) }}</td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
        <span class="help">
            {{ __($this->isCafe() ? 'onboarding.products.showing' : 'onboarding.products.showing_plain', ['shown' => count($shown), 'total' => count($items)]) }}
            <button type="button" class="link" wire:click="$toggle('showAll')">{{ $showAll ? __('onboarding.products.see_less') : __('onboarding.products.see_all') }}</button>
        </span>
    @elseif ($productMode === 'import')
        <div class="banner banner-info" role="note"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedInformationCircle" />{{ __('onboarding.products.import_help') }}</div>
    @else
        <div class="banner banner-info" role="note"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedInformationCircle" />{{ __('onboarding.products.empty_help') }}</div>
    @endif
@endif
