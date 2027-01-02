<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="robots" content="noindex, nofollow">
    <title>@yield('title') · DC SmartBiz</title>
    <style>
        :root { --green: #15803d; --green-dark: #166534; --red: #dc2626; --ink: #1c1917; --muted: #78716c; --line: #e7e5e4; --bg: #fafaf9; --card: #ffffff; }
        body.boutique { --green: #9d174d; --green-dark: #831843; --bg: #fdf2f8; --line: #fbcfe8; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif; color: var(--ink); background: var(--bg); -webkit-text-size-adjust: 100%; }
        .page { max-width: 560px; margin: 0 auto; padding: 12px 16px 120px; }
        .shop { background: #fff; border-bottom: 1px solid var(--line); padding: 16px; text-align: center; position: sticky; top: 0; z-index: 5; }
        .shop h1 { margin: 0; font-size: 20px; letter-spacing: -.02em; }
        .shop p { margin: 4px 0 0; color: var(--muted); font-size: 13px; }
        .socials { display: flex; justify-content: center; gap: 10px; margin-top: 8px; }
        .socials a { color: var(--green); font-size: 13px; font-weight: 700; text-decoration: none; }
        .cats { display: flex; gap: 8px; overflow-x: auto; margin: 0 -16px 8px; padding: 10px 16px; background: #fff; border-bottom: 1px solid var(--line); position: sticky; top: 62px; z-index: 4; -webkit-overflow-scrolling: touch; }
        .cats a { flex: none; text-decoration: none; color: var(--ink); background: #f5f5f4; border-radius: 999px; padding: 7px 12px; font-size: 13px; font-weight: 700; }
        h2 { font-size: 16px; margin: 22px 0 10px; letter-spacing: -.01em; }
        .card { background: var(--card); border: 1px solid var(--line); border-radius: 16px; padding: 4px 14px; }
        .item { display: flex; gap: 12px; align-items: flex-start; padding: 16px 0; border-bottom: 1px solid var(--line); }
        .item:last-child { border-bottom: 0; }
        .item-group { padding: 16px 0; border-bottom: 1px solid var(--line); }
        .item-group:last-child { border-bottom: 0; }
        .item-group-head { display: flex; gap: 12px; align-items: flex-start; margin-bottom: 8px; }
        .item-group .item-photo { width: 88px; height: 88px; }
        .size-item { padding: 10px 0 10px 0; }
        .item-side.compact { width: auto; }
        .item-side.compact .add-btn, .item-side.compact .stepper { margin-top: 0; }
        .item input[type=checkbox] { position: absolute; opacity: 0; pointer-events: none; }
        .item-main { flex: 1; min-width: 0; }
        .item-name { font-weight: 700; display: flex; align-items: center; gap: 6px; font-size: 15px; }
        .item-desc { color: var(--muted); font-size: 13px; margin-top: 4px; line-height: 1.4; }
        .item-price { font-weight: 700; margin-top: 8px; }
        .item-side { width: 108px; flex: none; text-align: center; }
        .item-photo { width: 108px; height: 96px; object-fit: cover; border-radius: 12px; background: #f5f5f4; display: block; }
        .item-photo.placeholder { display: grid; place-items: center; font-size: 28px; color: #a8a29e; }
        a.item-photo-link { display: block; }
        .item-actions { display: flex; gap: 8px; margin-top: 10px; }
        .item-actions a, .item-actions button { flex: 1; text-align: center; text-decoration: none; background: #fff; color: var(--green); border: 1px solid var(--green); border-radius: 10px; padding: 8px 10px; font-size: 13px; font-weight: 800; }
        .product-hero { background: #fff; }
        .product-hero img, .product-hero .placeholder { width: 100%; max-height: 78vh; object-fit: contain; display: block; background: #111; }
        .product-hero .placeholder { height: 280px; display: grid; place-items: center; font-size: 64px; background: #f5f5f4; }
        .product-body { padding-bottom: 40px; }
        .back { display: inline-block; margin: 8px 0 12px; color: var(--green); font-weight: 700; text-decoration: none; }
        .share-btn { width: 100%; margin-top: 12px; }
        .lightbox { display: none; position: fixed; inset: 0; background: rgba(0,0,0,.94); z-index: 20; align-items: center; justify-content: center; padding: 16px; }
        .lightbox.open { display: flex; }
        .lightbox img { max-width: 100%; max-height: 100%; object-fit: contain; }
        .add-btn { margin-top: -16px; position: relative; background: #fff; color: var(--green); border: 1px solid var(--green); border-radius: 10px; padding: 7px 18px; font-size: 14px; font-weight: 800; }
        .item.selected .add-btn { display: none; }
        .diet { width: 14px; height: 14px; border: 2px solid var(--green); border-radius: 3px; display: inline-flex; align-items: center; justify-content: center; flex: none; }
        .diet::after { content: ""; width: 6px; height: 6px; border-radius: 50%; background: var(--green); }
        .diet.non_veg, .diet.egg { border-color: var(--red); }
        .diet.non_veg::after, .diet.egg::after { background: var(--red); }
        .stepper { display: none; align-items: center; justify-content: center; gap: 6px; margin-top: -16px; position: relative; }
        .item.selected .stepper { display: flex; }
        .stepper button { width: 32px; height: 32px; border-radius: 8px; border: 1px solid var(--green); background: #fff; color: var(--green); font-size: 18px; font-weight: 700; }
        .stepper input { width: 36px; text-align: center; font-size: 15px; border: 1px solid var(--line); border-radius: 8px; height: 32px; }
        label.field { display: block; font-size: 14px; font-weight: 600; margin: 14px 0 6px; }
        input[type=text], input[type=tel], textarea { width: 100%; font-size: 16px; padding: 10px 12px; border: 1px solid var(--line); border-radius: 10px; font-family: inherit; }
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
<body class="@yield('body_class')">
    @yield('content')
</body>
</html>
