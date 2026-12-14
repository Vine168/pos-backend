{{-- BO-Dashboard: product mark and name at the top of the sidebar. --}}
<span class="pos pos-brand">
    <span class="pos-brand-mark" aria-hidden="true">{{ mb_substr(config('app.name'), 0, 1) }}</span>
    <span class="pos-brand-name">{{ config('app.name') }}</span>
</span>
