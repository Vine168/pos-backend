@php
    use App\Enums\Module;
    /** @var list<string> $modules */
@endphp

<div class="pos">
    <ul class="pos-modules" role="list">
        @foreach (Module::cases() as $module)
            @php $on = $module === Module::Core || in_array($module->value, $modules, true); @endphp
            <li class="row between" style="gap:12px">
                <span class="stack" style="gap:2px">
                    <strong>{{ $module->label() }}</strong>
                    <span class="muted" style="font-size:13px">{{ __('settings.modules.desc_'.$module->value) }}</span>
                </span>
                @if ($module === Module::Core)
                    <span class="badge badge-sm b-neutral">{{ __('settings.modules.included') }}</span>
                @elseif ($on)
                    <span class="badge badge-sm b-success"><x-filament::icon :icon="\Filament\Support\Icons\Heroicon::Check" />{{ __('settings.modules.on') }}</span>
                @else
                    <span class="badge badge-sm b-neutral">{{ __('settings.modules.off') }}</span>
                @endif
            </li>
        @endforeach
    </ul>
</div>
