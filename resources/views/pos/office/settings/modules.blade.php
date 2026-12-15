@php
    use App\Enums\Module;
    use App\Filament\Office\Pages\Subscription;
    use App\Services\Money\MoneyFormatter as M;
    /** @var list<string> $modules */
    /** @var list<string> $addons */
    /** @var \Illuminate\Support\Collection<string, \App\Models\ModulePrice> $prices */
@endphp

<div class="pos">
    <ul class="pos-modules" role="list">
        @foreach (Module::cases() as $module)
            @php
                $on = $module === Module::Core || in_array($module->value, $modules, true);
                $addon = in_array($module->value, $addons, true);
                $offer = $prices->get($module->value);
            @endphp
            <li class="row between" style="gap:12px">
                <span class="stack" style="gap:2px">
                    <strong>{{ $module->label() }}</strong>
                    <span class="muted" style="font-size:13px">{{ __('settings.modules.desc_'.$module->value) }}</span>
                </span>
                @if ($module === Module::Core)
                    <span class="badge badge-sm b-neutral">{{ __('settings.modules.included') }}</span>
                @elseif ($on && $addon)
                    <span class="badge badge-sm b-success"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::Check" />{{ __('settings.modules.addon_on', ['price' => M::usd($offer->price_usd_cents ?? 0)]) }}</span>
                @elseif ($on)
                    <span class="badge badge-sm b-success"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::Check" />{{ __('settings.modules.on') }}</span>
                @elseif ($offer?->active)
                    <span class="row" style="gap:8px">
                        <span class="muted num" style="font-size:13px">{{ __('settings.modules.addon_price', ['price' => M::usd($offer->price_usd_cents)]) }}</span>
                        @if ($owner)
                            <a class="link" href="{{ Subscription::getUrl() }}#addons-title">{{ __('settings.modules.add') }}</a>
                        @else
                            <span class="badge badge-sm b-neutral">{{ __('settings.modules.off') }}</span>
                        @endif
                    </span>
                @else
                    <span class="badge badge-sm b-neutral">{{ __('settings.modules.off') }}</span>
                @endif
            </li>
        @endforeach
    </ul>
</div>
