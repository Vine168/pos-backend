@php
    use App\Filament\Office\Resources\Categories\CategoryResource;
    use App\Filament\Office\Resources\ModifierGroups\ModifierGroupResource;
    use App\Models\Category;
    use App\Models\ModifierGroup;
    use Filament\Support\Icons\Heroicon as H;

    $categories = Category::query()->withCount('products')->orderBy('sort')->get();
    $groups = ModifierGroup::query()->withCount('modifiers')->orderBy('sort')->get();
    $current = $this->record ?? null;
@endphp

{{-- BO-Menu-Structure, right column: every category and modifier group with its count. --}}
<div class="pos stack" style="gap:16px">
    <div class="card" style="overflow:hidden">
        <div class="row between" style="padding:14px 16px;gap:8px">
            <span class="pos-card-title">{{ __('office.resources.category.plural') }}</span>
            <a class="btn btn-secondary btn-sm" href="{{ CategoryResource::getUrl() }}"><x-filament::icon :icon="H::Plus" class="pos-ic16" />{{ __('products.structure.add') }}</a>
        </div>
        <ul class="pos-rank" style="padding:0 16px">
            @forelse ($categories as $category)
                <li class="between"><span style="font-weight:600">{{ $category->translate('name') }}</span><span class="muted num" style="font-size:13px">{{ trans_choice('products.structure.items_count', $category->products_count, ['n' => $category->products_count]) }}</span></li>
            @empty
                <li class="muted">—</li>
            @endforelse
        </ul>
        <p class="muted" style="margin:0;padding:8px 16px 14px;font-size:13px">{{ __('products.structure.drag_note') }}</p>
    </div>

    <div class="card" style="overflow:hidden">
        <div class="row between" style="padding:14px 16px;gap:8px">
            <span class="pos-card-title">{{ __('office.resources.modifier_group.plural') }}</span>
            <a class="btn btn-secondary btn-sm" href="{{ ModifierGroupResource::getUrl('create') }}"><x-filament::icon :icon="H::Plus" class="pos-ic16" />{{ __('products.structure.add') }}</a>
        </div>
        <ul class="pos-rank" style="padding:0 16px 8px">
            @forelse ($groups as $group)
                <li class="between">
                    <a href="{{ ModifierGroupResource::getUrl('edit', ['record' => $group]) }}" style="font-weight:600;{{ $current?->is($group) ? 'color:var(--color-brand-700)' : 'color:var(--color-ink-900)' }}" @if ($current?->is($group)) aria-current="page" @endif>{{ $group->translate('name') }}</a>
                    <span class="muted num" style="font-size:13px">{{ trans_choice('products.structure.options_count', $group->modifiers_count, ['n' => $group->modifiers_count]) }}</span>
                </li>
            @empty
                <li class="muted">—</li>
            @endforelse
        </ul>
    </div>
</div>
