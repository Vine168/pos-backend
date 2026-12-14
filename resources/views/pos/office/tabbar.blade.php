{{-- Phone tab bar (BO-Dashboard-Mobile): Home, Sales, Products, Stock, Menu (opens the sidebar). --}}
@php
    use App\Filament\Office\Pages\Dashboard;
    use App\Filament\Office\Pages\Reports;
    use App\Filament\Office\Resources\Products\ProductResource;
    use App\Filament\Office\Resources\StockLevels\StockLevelResource;
    use Filament\Support\Icons\Heroicon as H;

    $tabs = array_filter([
        [Dashboard::class, 'home', H::OutlinedHome, __('office.tabbar.home')],
        [Reports::class, 'sales', H::OutlinedPresentationChartLine, __('office.tabbar.sales')],
        [ProductResource::class, 'products', H::OutlinedSquares2x2, __('office.tabbar.products')],
        [StockLevelResource::class, 'stock', H::OutlinedCube, __('office.tabbar.stock')],
    ], fn (array $tab): bool => $tab[0]::canAccess());
@endphp
@if (auth()->check() && ! request()->routeIs('filament.office.pages.setup', 'filament.office.auth.*'))
    <nav class="pos pos-tabbar" aria-label="{{ __('office.tabbar.label') }}">
        @foreach ($tabs as [$class, $key, $icon, $label])
            @php
                $url = $class::getUrl();
                $active = str_starts_with(url()->current(), rtrim($url, '/')) && ($key !== 'home' || url()->current() === rtrim($url, '/'));
            @endphp
            <a href="{{ $url }}" @if ($active) aria-current="page" @endif>
                <x-filament::icon :icon="$icon" class="pos-ic22" />{{ $label }}
            </a>
        @endforeach
        <button type="button" x-data x-on:click="$store.sidebar.open()">
            <x-filament::icon :icon="H::OutlinedBars3" class="pos-ic22" />{{ __('office.tabbar.menu') }}
        </button>
    </nav>
@endif
