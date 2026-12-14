{{-- Design-system fonts and styles for the custom pages (see public/css/pos). --}}
<link rel="preconnect" href="https://fonts.bunny.net">
<link rel="stylesheet" href="https://fonts.bunny.net/css?family=inter:400,500,600,700|kantumruy-pro:400,500,600,700&display=swap">
<link rel="stylesheet" href="{{ asset('css/pos/tokens.css') }}?v={{ filemtime(public_path('css/pos/tokens.css')) }}">
<link rel="stylesheet" href="{{ asset('css/pos/ui.css') }}?v={{ filemtime(public_path('css/pos/ui.css')) }}">
<link rel="stylesheet" href="{{ asset('css/pos/panel.css') }}?v={{ filemtime(public_path('css/pos/panel.css')) }}">
