{{-- BO-States "No permission": who you are signed in as, who can change it, and a way back. --}}
@php
    use App\Enums\UserRole;
    use App\Models\User;

    $user = auth()->user();
    $office = $user instanceof User && $user->tenant_id !== null && request()->is('office', 'office/*');
    $viewOnly = App\Services\Admin\ViewAsClient::active(request());
    $owner = $office ? User::query()->withoutGlobalScopes()->where('tenant_id', $user->tenant_id)->where('role', UserRole::Owner)->orderBy('id')->value('name') : null;
@endphp
<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $viewOnly ? __('admin.view_as.blocked_title') : __('office.forbidden.title') }}</title>
    @include('pos.partials.assets')
</head>
<body class="pos" style="margin:0;min-height:100vh;display:grid;place-items:center;background:var(--color-bg-app)">
    <main class="card pos-empty" style="max-width:480px;margin:24px">
        <h1 style="margin:0;font-size:22px">{{ $viewOnly ? __('admin.view_as.blocked_title') : __('office.forbidden.title') }}</h1>
        @if ($viewOnly)
            <p class="muted">{{ __('admin.view_as.blocked') }}</p>
            <a class="btn btn-secondary" href="{{ url()->previous(url('/office')) }}">{{ __('admin.view_as.back') }}</a>
        @elseif ($office)
            <p class="muted">
                {{ __('office.forbidden.signed_in', ['name' => $user->name, 'role' => $user->role->getLabel()]) }}
                @if ($owner && $owner !== $user->name)
                    {{ __('office.forbidden.ask', ['owner' => $owner]) }}
                @endif
            </p>
            <a class="btn btn-secondary" href="{{ url('/office') }}">{{ __('office.forbidden.home') }}</a>
        @else
            <p class="muted">{{ __('office.forbidden.text') }}</p>
        @endif
    </main>
</body>
</html>
