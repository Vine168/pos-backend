{{-- Stacked share bar (BO-Dashboard payment methods / order source). --}}
<div class="pos-share" role="img" aria-label="{{ $label }}: {{ collect($rows)->map(fn ($r) => $r['share'].'%')->join(', ') }}">
    @foreach ($rows as $row)
        @if ($row['share'] > 0)
            <div style="width:{{ $row['share'] }}%;background:{{ $colors[$row['key']] }}"></div>
        @endif
    @endforeach
    @if (collect($rows)->sum('share') === 0)
        <div style="width:100%;background:var(--color-neutral-soft)"></div>
    @endif
</div>
