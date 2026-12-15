{{-- Admin "View as client": shown on every back-office page while support views it, view only. --}}
@php
    use App\Services\Admin\ViewAsClient;
@endphp
@if (ViewAsClient::active(request()))
    @php
        $user = auth()->user()?->loadMissing('tenant');
        $until = \Illuminate\Support\Facades\Date::createFromTimestamp(ViewAsClient::until(request()))->setTimezone('Asia/Phnom_Penh');
    @endphp
    <div class="pos" role="status" style="position:sticky;top:0;z-index:50">
        <div class="row between wrap" style="gap:8px;padding:8px 16px;background:var(--color-info-soft);color:var(--color-info-text);border-bottom:1px solid var(--color-line-default)">
            <span class="row" style="gap:8px">
                <x-filament::icon :icon="\Filament\Support\Icons\Heroicon::OutlinedEye" style="width:20px;height:20px" />
                <span>{{ __('admin.view_as.banner', ['shop' => $user?->tenant?->name ?? '—', 'owner' => $user?->name ?? '—', 'time' => $until->format('H:i')]) }}</span>
            </span>
            <form method="post" action="{{ route('view-as.stop') }}">
                @csrf
                <button type="submit" class="btn btn-secondary">{{ __('admin.view_as.stop') }}</button>
            </form>
        </div>
    </div>
@endif
