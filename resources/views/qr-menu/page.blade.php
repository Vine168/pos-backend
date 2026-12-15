<!DOCTYPE html>
<html lang="{{ $lang ?? 'km' }}">
<head>
    @include('qr-menu.head')
    <title>{{ __('qr.title') }}</title>
</head>
<body>
    <livewire:qr-menu :code="$code" :lang="$lang" />
</body>
</html>
