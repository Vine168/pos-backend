<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex">
    <title>{{ __('qr.title') }}</title>
    <style>
        :root { --ink:#1f2937; --muted:#6b7280; --line:#e5e7eb; --bg:#f9fafb; --brand:#b45309; --brand-ink:#fff; --ok:#047857; --bad:#b91c1c; }
        * { box-sizing:border-box; }
        body { margin:0; font-family: system-ui, -apple-system, "Noto Sans Khmer", "Khmer OS", sans-serif; color:var(--ink); background:var(--bg); }
        button { font:inherit; cursor:pointer; }
        .wrap { max-width:640px; margin:0 auto; padding:0 0 96px; }
        header { position:sticky; top:0; z-index:5; background:#fff; border-bottom:1px solid var(--line); padding:12px 16px; display:flex; align-items:center; gap:12px; }
        header h1 { font-size:1.1rem; margin:0; flex:1; }
        header small { display:block; color:var(--muted); font-weight:400; font-size:.8rem; }
        .lang button { border:1px solid var(--line); background:#fff; border-radius:999px; padding:4px 10px; }
        .lang button.on { background:var(--ink); color:#fff; border-color:var(--ink); }
        .tabs { display:flex; gap:8px; overflow-x:auto; padding:10px 16px; background:#fff; border-bottom:1px solid var(--line); }
        .tabs a { white-space:nowrap; text-decoration:none; color:var(--ink); border:1px solid var(--line); border-radius:999px; padding:6px 12px; font-size:.9rem; }
        section h2 { font-size:1rem; margin:20px 16px 8px; }
        .item { display:flex; gap:12px; align-items:center; background:#fff; border-top:1px solid var(--line); border-bottom:1px solid var(--line); margin-top:-1px; padding:12px 16px; width:100%; text-align:left; border-left:0; border-right:0; }
        .item img { width:64px; height:64px; object-fit:cover; border-radius:8px; flex:none; }
        .item .t { flex:1; }
        .item .d { color:var(--muted); font-size:.85rem; margin-top:2px; }
        .price { font-weight:600; white-space:nowrap; text-align:right; }
        .price small { display:block; color:var(--muted); font-weight:400; }
        .bar { position:fixed; left:0; right:0; bottom:0; padding:12px 16px calc(12px + env(safe-area-inset-bottom)); background:#fff; border-top:1px solid var(--line); }
        .bar .in { max-width:608px; margin:0 auto; }
        .btn { display:block; width:100%; border:0; border-radius:12px; padding:14px; background:var(--brand); color:var(--brand-ink); font-weight:600; font-size:1rem; }
        .btn[disabled] { opacity:.5; }
        .btn.ghost { background:#fff; color:var(--ink); border:1px solid var(--line); }
        .sheet-bg { position:fixed; inset:0; background:rgba(0,0,0,.4); z-index:10; display:flex; align-items:flex-end; justify-content:center; }
        .sheet { background:#fff; width:100%; max-width:640px; max-height:90vh; overflow:auto; border-radius:16px 16px 0 0; padding:16px 16px calc(16px + env(safe-area-inset-bottom)); }
        .sheet h3 { margin:0 0 4px; }
        .opt { display:flex; justify-content:space-between; align-items:center; width:100%; padding:10px 12px; margin:6px 0; border:1px solid var(--line); border-radius:10px; background:#fff; text-align:left; }
        .opt.on { border-color:var(--brand); box-shadow:0 0 0 1px var(--brand); }
        .grp { margin-top:14px; font-weight:600; }
        .grp small { color:var(--muted); font-weight:400; }
        .qty { display:flex; align-items:center; gap:10px; }
        .qty button { width:36px; height:36px; border-radius:999px; border:1px solid var(--line); background:#fff; font-size:1.1rem; }
        textarea, input[type=text] { width:100%; border:1px solid var(--line); border-radius:10px; padding:10px; font:inherit; }
        .row { display:flex; justify-content:space-between; gap:12px; padding:8px 0; border-bottom:1px solid var(--line); }
        .row.total { font-weight:700; border-bottom:0; }
        .msg { margin:12px 16px; padding:10px 12px; border-radius:10px; font-size:.9rem; }
        .msg.bad { background:#fef2f2; color:var(--bad); }
        .msg.ok { background:#ecfdf5; color:var(--ok); }
        .orders { margin:12px 16px; background:#fff; border:1px solid var(--line); border-radius:12px; padding:12px; }
        .badge { display:inline-block; border-radius:999px; padding:2px 10px; font-size:.8rem; background:#eef2ff; }
        .badge.ready, .badge.served { background:#ecfdf5; color:var(--ok); }
        .badge.cancelled { background:#fef2f2; color:var(--bad); }
        .muted { color:var(--muted); font-size:.85rem; }
    </style>
</head>
<body>
    <livewire:qr-menu :code="$code" :lang="$lang" />
</body>
</html>
