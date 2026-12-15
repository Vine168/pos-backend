{{-- Admin-Plans: modules, the plans that include them, and their add-on price. --}}
@php
    use App\Enums\Module;
    use App\Services\Money\MoneyFormatter as M;
    use Filament\Support\Icons\Heroicon as H;
@endphp
<div class="pos">
    <section class="card" style="overflow-x:auto">
        <div class="card-pad stack" style="gap:2px">
            <h3 class="pos-card-title" style="margin:0">{{ __('admin.plans.modules') }}</h3>
            <span class="muted" style="font-size:14px">{{ __('admin.plans.modules_help') }}</span>
        </div>
        <table class="t">
            <thead><tr><th>{{ __('admin.plans.module') }}</th><th>{{ __('admin.plans.available_on') }}</th><th class="r">{{ __('admin.plans.clients') }}</th><th>{{ __('admin.plans.addon_price') }}</th><th><span class="sr-only">{{ __('admin.plans.set_price') }}</span></th></tr></thead>
            <tbody>
                @foreach ($modules as $row)
                    <tr>
                        <td><b>{{ $row['module']->label() }}</b><div class="muted" style="font-size:13px">{{ __('settings.modules.desc_'.$row['module']->value) }}</div></td>
                        <td>{{ $row['plans'] === [] ? __('admin.plans.no_plan') : implode(', ', $row['plans']) }}</td>
                        <td class="r num">
                            {{ number_format($row['clients']) }}
                            @if ($row['addon_clients'] > 0)
                                <div class="muted" style="font-size:13px">{{ trans_choice('admin.plans.as_addon', $row['addon_clients'], ['n' => $row['addon_clients']]) }}</div>
                            @endif
                        </td>
                        <td>
                            @if ($row['module'] === Module::Core)
                                <span class="muted">{{ __('admin.plans.always_included') }}</span>
                            @elseif ($row['price'] === null)
                                <span class="muted">{{ __('admin.plans.not_sold') }}</span>
                            @else
                                <span class="num">{{ M::usd($row['price']->price_usd_cents) }} {{ __('admin.plans.per_month') }}</span>
                                @if ($row['price']->active)
                                    <span class="badge badge-sm b-success"><x-filament::icon :icon="H::CheckCircle" />{{ __('admin.plans.offered') }}</span>
                                @else
                                    <span class="badge badge-sm b-neutral"><x-filament::icon :icon="H::PauseCircle" />{{ __('admin.plans.not_offered') }}</span>
                                @endif
                            @endif
                        </td>
                        <td class="r">
                            @if ($row['module'] !== Module::Core)
                                {{ ($this->modulePriceAction)(['module' => $row['module']->value]) }}
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>
</div>
