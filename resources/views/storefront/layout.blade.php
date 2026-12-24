<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · DC SmartBiz</title>
    <style>
        :root { --green: #16a34a; --green-dark: #15803d; --red: #dc2626; --ink: #111827; --muted: #6b7280; --line: #e5e7eb; --bg: #f9fafb; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink); background: var(--bg); -webkit-text-size-adjust: 100%; }
        .page { max-width: 560px; margin: 0 auto; padding: 16px 16px 120px; }
        .shop { background: #fff; border-bottom: 1px solid var(--line); padding: 18px 16px; text-align: center; }
        .shop h1 { margin: 0; font-size: 20px; }
        .shop p { margin: 4px 0 0; color: var(--muted); font-size: 13px; }
        h2 { font-size: 15px; margin: 22px 0 10px; color: var(--muted); text-transform: uppercase; letter-spacing: .04em; }
        .card { background: #fff; border: 1px solid var(--line); border-radius: 12px; padding: 14px; }
        .item { display: flex; gap: 12px; align-items: flex-start; padding: 14px 0; border-bottom: 1px solid var(--line); }
        .item:last-child { border-bottom: 0; }
        .item input[type=checkbox] { width: 22px; height: 22px; margin-top: 2px; accent-color: var(--green); flex: none; }
        .item-main { flex: 1; min-width: 0; }
        .item-name { font-weight: 600; display: flex; align-items: center; gap: 6px; }
        .item-desc { color: var(--muted); font-size: 13px; margin-top: 2px; }
        .item-price { font-weight: 600; margin-top: 4px; }
        .diet { width: 14px; height: 14px; border: 2px solid var(--green); border-radius: 3px; display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .diet::after { content: ""; width: 6px; height: 6px; border-radius: 50%; background: var(--green); }
        .diet.non_veg, .diet.egg { border-color: var(--red); }
        .diet.non_veg::after, .diet.egg::after { background: var(--red); }
        .stepper { display: none; align-items: center; gap: 8px; margin-top: 8px; }
        .item.selected .stepper { display: flex; }
        .stepper button { width: 34px; height: 34px; border-radius: 8px; border: 1px solid var(--line); background: #fff; font-size: 18px; }
        .stepper input { width: 44px; text-align: center; font-size: 16px; border: 1px solid var(--line); border-radius: 8px; height: 34px; }
        label.field { display: block; font-size: 14px; font-weight: 600; margin: 14px 0 6px; }
        input[type=text], textarea { width: 100%; font-size: 16px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px; font-family: inherit; }
        textarea { min-height: 72px; resize: vertical; }
        .choices { display: flex; gap: 10px; }
        .choice { flex: 1; border: 1px solid var(--line); border-radius: 10px; padding: 12px; background: #fff; display: flex; gap: 8px; align-items: center; font-weight: 600; }
        .choice input { accent-color: var(--green); width: 18px; height: 18px; }
        .hint { color: var(--muted); font-size: 13px; margin-top: 6px; }
        .errors { background: #fef2f2; color: #991b1b; border: 1px solid #fecaca; border-radius: 10px; padding: 12px 14px; margin-bottom: 12px; font-size: 14px; }
        .errors ul { margin: 0; padding-left: 18px; }
        .repeat { display: flex; align-items: center; gap: 12px; background: #f0fdf4; border: 1px solid #bbf7d0; border-radius: 12px; padding: 12px 14px; margin-bottom: 12px; }
        .repeat-text { flex: 1; font-size: 14px; }
        .repeat-text small { display: block; color: var(--muted); margin-top: 2px; }
        .btn-light { background: #fff; color: var(--green); border: 1px solid var(--green); border-radius: 10px; padding: 9px 12px; font-size: 14px; font-weight: 700; white-space: nowrap; }
        .bar { position: fixed; left: 0; right: 0; bottom: 0; background: #fff; border-top: 1px solid var(--line); padding: 12px 16px calc(12px + env(safe-area-inset-bottom)); }
        .bar-inner { max-width: 560px; margin: 0 auto; display: flex; align-items: center; gap: 12px; }
        .bar-total { flex: 1; }
        .bar-total small { display: block; color: var(--muted); font-size: 12px; }
        .bar-total strong { font-size: 20px; }
        .btn { background: var(--green); color: #fff; border: 0; border-radius: 12px; padding: 14px 20px; font-size: 16px; font-weight: 700; }
        .btn:disabled { background: #9ca3af; }
        .center { text-align: center; }
        .big-emoji { font-size: 56px; margin: 24px 0 8px; }
        .row { display: flex; justify-content: space-between; gap: 12px; padding: 6px 0; }
        .row.total { border-top: 1px solid var(--line); margin-top: 6px; padding-top: 10px; font-weight: 700; font-size: 17px; }
        .muted { color: var(--muted); }
    </style>
</head>
<body>
    @yield('content')
</body>
</html>
