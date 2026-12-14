@props(['small' => false, 'logo' => null])
<div class="row g10">
    <span @class(['mark', 'mark-sm' => $small])>
        @if ($logo)
            <img src="{{ $logo }}" alt="">
        @else
            {{ mb_substr(config('app.name'), 0, 1) }}
        @endif
    </span>
    <span style="font-weight:600;font-size:{{ $small ? 15 : 17 }}px">{{ config('app.name') }}</span>
</div>
