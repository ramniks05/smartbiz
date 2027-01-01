@php
    $whatsAppNumber = '918368142191';
    $whatsAppDisplay = '+91 83681 42191';
    $email = 'info@digitalcreatorss.com';
    $demoWhatsAppNumber = $whatsAppNumber;
    $demoWhatsAppDisplay = $whatsAppDisplay;
    $demoShopCode = 'DC1001';
    $demoLink = "https://wa.me/{$demoWhatsAppNumber}?text={$demoShopCode}";
    $bookDemoLink = "https://wa.me/{$whatsAppNumber}?text=".rawurlencode('Book a Demo');
    $appointmentsRequestLink = "https://wa.me/{$whatsAppNumber}?text=".rawurlencode('Hi, I want DC SmartBiz AI appointment booking for my business.');
    $mainPortal = 'https://digitalcreatorss.com';
    $whatsAppPortal = 'https://whatsapp.digitalcreatorss.com';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>DC SmartBiz AI · WhatsApp ordering and AI assistant for food businesses</title>
    <meta name="description" content="Take orders on WhatsApp and let AI run the rest. DC SmartBiz AI gives restaurants, cloud kitchens and shops an order link, one-tap order alerts, automatic updates and an AI assistant. Powered by Digital Creatorss.">
    <meta property="og:title" content="DC SmartBiz AI · Take orders on WhatsApp">
    <meta property="og:description" content="WhatsApp ordering and AI assistant for restaurants, cloud kitchens and shops. Powered by Digital Creatorss.">
    <meta property="og:image" content="{{ asset('images/home/hero.jpg') }}">
    <meta name="theme-color" content="#0b1f3a">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <style>
        :root {
            --navy: #0b1f3a;
            --navy-mid: #15325a;
            --navy-deep: #071426;
            --gold: #c9a227;
            --gold-bright: #e0bc4a;
            --gold-soft: #f6edd4;
            --gold-line: #e6d7a8;
            --ink: #0b1f3a;
            --muted: #5d6b7c;
            --line: #e4e0d6;
            --bg: #f7f4ee;
            --card: #ffffff;
            --soft: #efeae1;
        }
        * { box-sizing: border-box; }
        html { scroll-behavior: smooth; }
        body { margin: 0; font-family: "Plus Jakarta Sans", system-ui, sans-serif; color: var(--ink); background: var(--bg); -webkit-text-size-adjust: 100%; line-height: 1.65; }
        img { max-width: 100%; display: block; }
        a { color: inherit; }
        .wrap { max-width: 1160px; margin: 0 auto; padding: 0 22px; }
        .btn { display: inline-flex; align-items: center; justify-content: center; gap: 8px; border-radius: 999px; padding: 14px 24px; font-weight: 700; font-size: 15px; text-decoration: none; border: 1px solid transparent; transition: transform .18s ease, background .18s ease, box-shadow .18s ease, color .18s ease; cursor: pointer; font-family: inherit; }
        .btn:hover { transform: translateY(-1px); }
        .btn-primary { background: var(--gold); color: var(--navy-deep); box-shadow: 0 14px 28px -14px rgba(201, 162, 39, .85); }
        .btn-primary:hover { background: var(--gold-bright); }
        .btn-ghost { background: transparent; color: #fff; border-color: rgba(255, 255, 255, .28); }
        .btn-ghost:hover { border-color: var(--gold); color: var(--gold-bright); }
        .btn-light { background: #fff; color: var(--navy); }
        .btn-outline-light { background: transparent; color: #fff; border-color: rgba(255, 255, 255, .4); }
        .btn svg { width: 18px; height: 18px; }

        header.top { position: sticky; top: 0; z-index: 20; background: rgba(11, 31, 58, .92); backdrop-filter: saturate(160%) blur(16px); border-bottom: 1px solid rgba(201, 162, 39, .18); }
        .top-inner { display: flex; align-items: center; gap: 24px; height: 74px; }
        .brand { display: flex; align-items: center; gap: 10px; font-weight: 800; font-size: 17px; text-decoration: none; letter-spacing: -.02em; color: #fff; }
        .brand-mark { width: 38px; height: 38px; border-radius: 11px; background: linear-gradient(135deg, var(--gold), #8d7016); display: grid; place-items: center; color: var(--navy-deep); }
        .brand-mark svg { width: 20px; height: 20px; }
        .brand small { display: block; font-size: 11px; font-weight: 600; color: rgba(255, 255, 255, .58); letter-spacing: .04em; text-transform: uppercase; }
        nav.links { display: flex; gap: 26px; margin-left: auto; font-size: 14px; font-weight: 600; }
        nav.links a { text-decoration: none; color: rgba(255, 255, 255, .72); }
        nav.links a:hover { color: var(--gold-bright); }
        .top .btn { padding: 10px 16px; font-size: 14px; white-space: nowrap; }
        .top .btn-ghost { color: #fff; }

        .hero { position: relative; overflow: hidden; background: radial-gradient(900px 420px at 90% -20%, rgba(201, 162, 39, .22) 0%, transparent 55%), linear-gradient(165deg, var(--navy) 0%, var(--navy-deep) 100%); color: #fff; }
        .hero-inner { display: grid; grid-template-columns: 1.05fr 1fr; gap: 56px; align-items: center; padding: 78px 22px 96px; }
        .eyebrow { display: inline-flex; align-items: center; gap: 8px; background: rgba(201, 162, 39, .14); color: var(--gold-bright); border: 1px solid rgba(201, 162, 39, .35); border-radius: 999px; padding: 6px 14px; font-size: 13px; font-weight: 700; }
        .eyebrow .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--gold); box-shadow: 0 0 0 4px rgba(201, 162, 39, .2); }
        h1 { font-size: clamp(36px, 5vw, 58px); line-height: 1.05; letter-spacing: -.035em; margin: 18px 0 18px; }
        h1 .accent { color: var(--gold-bright); }
        .lead { font-size: 18px; color: rgba(255, 255, 255, .72); max-width: 540px; margin: 0 0 30px; }
        .cta-row { display: flex; flex-wrap: wrap; gap: 12px; }
        .ticks { display: flex; flex-wrap: wrap; gap: 10px 22px; margin: 28px 0 0; padding: 0; list-style: none; color: rgba(255, 255, 255, .7); font-size: 14px; font-weight: 600; }
        .ticks li { display: flex; align-items: center; gap: 8px; }
        .ticks svg { width: 18px; height: 18px; color: var(--gold-bright); flex: none; }
        .hero-art { position: relative; }
        .hero-photo { border-radius: 28px; overflow: hidden; box-shadow: 0 40px 80px -28px rgba(0, 0, 0, .55); aspect-ratio: 4 / 3.4; border: 1px solid rgba(201, 162, 39, .28); }
        .hero-photo img { width: 100%; height: 100%; object-fit: cover; }
        .float-card { position: absolute; background: #fff; border-radius: 16px; box-shadow: 0 24px 48px -18px rgba(0, 0, 0, .4); padding: 14px 16px; font-size: 14px; border: 1px solid var(--line); color: var(--ink); }
        .order-card { left: -34px; bottom: 34px; width: 250px; }
        .order-card .head { display: flex; align-items: center; justify-content: space-between; font-weight: 800; }
        .order-card .head span { font-size: 12px; font-weight: 700; color: #8d7016; background: var(--gold-soft); padding: 2px 8px; border-radius: 999px; }
        .order-card .meta { color: var(--muted); font-size: 13px; margin: 4px 0 10px; }
        .order-card .actions { display: flex; gap: 8px; }
        .order-card .actions div { flex: 1; text-align: center; border-radius: 10px; padding: 7px 0; font-weight: 700; font-size: 13px; }
        .order-card .accept { background: var(--navy); color: #fff; }
        .order-card .reject { background: #f3efe6; color: var(--ink); }
        .status-card { right: -22px; top: 30px; display: flex; align-items: center; gap: 10px; font-weight: 700; }
        .status-card .icon { width: 34px; height: 34px; border-radius: 50%; background: var(--gold-soft); color: #8d7016; display: grid; place-items: center; }
        .status-card .icon svg { width: 18px; height: 18px; }
        .status-card small { display: block; color: var(--muted); font-weight: 600; font-size: 12px; }

        .strip { border-top: 1px solid var(--line); border-bottom: 1px solid var(--line); background: #fff; }
        .strip-inner { display: flex; flex-wrap: wrap; align-items: center; justify-content: center; gap: 12px 34px; padding: 22px 22px; color: var(--muted); font-weight: 700; font-size: 15px; }
        .strip-inner strong { color: var(--ink); }

        section { padding: 96px 0; }
        .section-head { max-width: 680px; margin: 0 auto 52px; text-align: center; }
        .kicker { color: #8d7016; font-weight: 800; font-size: 13px; letter-spacing: .14em; text-transform: uppercase; }
        h2 { font-size: clamp(28px, 3.6vw, 42px); line-height: 1.12; letter-spacing: -.025em; margin: 10px 0 14px; }
        .section-head p { color: var(--muted); font-size: 18px; margin: 0; }
        .page-lead { font-size: 18px; color: var(--muted); max-width: 540px; margin: 0 0 8px; }

        .features { display: grid; grid-template-columns: repeat(3, 1fr); gap: 20px; }
        .feature { background: var(--card); border: 1px solid var(--line); border-radius: 22px; padding: 28px; transition: box-shadow .2s ease, transform .2s ease, border-color .2s ease; }
        .feature:hover { transform: translateY(-4px); box-shadow: 0 24px 40px -24px rgba(11, 31, 58, .28); border-color: var(--gold-line); }
        .feature .icon { width: 48px; height: 48px; border-radius: 14px; background: var(--navy); color: var(--gold-bright); display: grid; place-items: center; margin-bottom: 18px; }
        .feature .icon svg { width: 24px; height: 24px; }
        .feature h3 { margin: 0 0 8px; font-size: 19px; letter-spacing: -.01em; }
        .feature p { margin: 0; color: var(--muted); font-size: 15px; }

        .split { display: grid; grid-template-columns: 1fr 1fr; gap: 64px; align-items: center; }
        .split-photo { border-radius: 26px; overflow: hidden; box-shadow: 0 30px 60px -30px rgba(11, 31, 58, .4); border: 1px solid var(--line); }
        .split-photo img { width: 100%; height: 100%; object-fit: cover; aspect-ratio: 4 / 3; }
        .steps { list-style: none; padding: 0; margin: 28px 0 0; display: grid; gap: 22px; }
        .steps li { display: grid; grid-template-columns: 48px 1fr; gap: 16px; align-items: start; }
        .steps .num { width: 48px; height: 48px; border-radius: 14px; background: var(--navy); color: var(--gold-bright); font-weight: 800; font-size: 18px; display: grid; place-items: center; }
        .steps h3 { margin: 2px 0 4px; font-size: 18px; }
        .steps p { margin: 0; color: var(--muted); }
        .soft { background: var(--soft); }

        .chat { margin-top: 28px; background: #e8edf4; border-radius: 22px; padding: 22px; display: grid; gap: 10px; border: 1px solid #d5dde8; }
        .bubble { max-width: 84%; padding: 10px 14px; border-radius: 16px; font-size: 15px; box-shadow: 0 1px 1px rgba(0, 0, 0, .06); }
        .bubble.me { justify-self: end; background: #d9fdd3; border-bottom-right-radius: 4px; }
        .bubble.bot { background: #fff; border-bottom-left-radius: 4px; }
        .bubble small { display: block; color: var(--muted); font-size: 11px; text-align: right; margin-top: 2px; }

        .demo-band { background: linear-gradient(135deg, var(--navy-deep) 0%, var(--navy) 55%, var(--navy-mid) 100%); color: #fff; border-radius: 28px; padding: 56px; display: grid; grid-template-columns: 1.3fr 1fr; gap: 40px; align-items: center; position: relative; overflow: hidden; }
        .demo-band::after { content: ""; position: absolute; width: 420px; height: 420px; right: -140px; top: -160px; border-radius: 50%; background: rgba(201, 162, 39, .12); }
        .demo-band h2 { color: #fff; margin-top: 0; }
        .demo-band p { color: rgba(255, 255, 255, .78); font-size: 17px; margin: 0 0 26px; }
        .demo-band .kicker { color: var(--gold-bright); }
        .demo-code { position: relative; z-index: 1; background: rgba(255, 255, 255, .08); border: 1px solid rgba(201, 162, 39, .35); border-radius: 20px; padding: 26px; text-align: center; }
        .demo-code .label { font-size: 13px; letter-spacing: .12em; text-transform: uppercase; color: var(--gold-bright); font-weight: 700; }
        .demo-code .code { font-size: 44px; font-weight: 800; letter-spacing: .08em; margin: 6px 0; color: #fff; }
        .demo-code .to { color: rgba(255, 255, 255, .85); font-weight: 600; }

        .soon { display: grid; grid-template-columns: 1fr 1.1fr; gap: 48px; align-items: center; background: #fff; border: 1px solid var(--line); border-radius: 28px; padding: 52px; }
        .soon-badge { display: inline-flex; align-items: center; gap: 8px; background: var(--gold-soft); color: #8d7016; border: 1px solid var(--gold-line); border-radius: 999px; padding: 5px 12px; font-size: 13px; font-weight: 800; }
        .soon-badge .dot { width: 8px; height: 8px; border-radius: 50%; background: var(--gold); }
        .soon h2 { margin-top: 14px; }
        .soon .lead { margin-bottom: 24px; color: var(--muted); }
        .soon-types { display: grid; grid-template-columns: 1fr 1fr; gap: 12px; margin-bottom: 18px; }
        .soon-type { display: flex; align-items: center; gap: 12px; background: var(--bg); border: 1px solid var(--line); border-radius: 14px; padding: 14px 16px; font-weight: 700; font-size: 15px; }
        .soon-type .icon { width: 38px; height: 38px; border-radius: 10px; background: var(--navy); color: var(--gold-bright); display: grid; place-items: center; flex: none; }
        .soon-type .icon svg { width: 20px; height: 20px; }
        .soon-list { list-style: none; margin: 0; padding: 0; display: grid; gap: 10px; }
        .soon-list li { display: flex; gap: 10px; align-items: flex-start; color: var(--muted); font-size: 15px; }
        .soon-list svg { width: 18px; height: 18px; color: #8d7016; flex: none; margin-top: 3px; }
        .soon-list strong { color: var(--ink); }

        .platforms { display: grid; grid-template-columns: 1fr 1fr; gap: 22px; }
        .platform { display: flex; flex-direction: column; gap: 12px; text-decoration: none; background: #fff; border: 1px solid var(--line); border-radius: 22px; padding: 32px; transition: box-shadow .2s ease, transform .2s ease, border-color .2s ease; }
        .platform:hover { transform: translateY(-3px); box-shadow: 0 24px 40px -24px rgba(11, 31, 58, .28); border-color: var(--gold-line); }
        .platform .tag { align-self: flex-start; font-size: 12px; font-weight: 800; letter-spacing: .08em; text-transform: uppercase; color: #8d7016; background: var(--gold-soft); padding: 4px 10px; border-radius: 999px; }
        .platform h3 { margin: 0; font-size: 22px; }
        .platform p { margin: 0; color: var(--muted); }
        .platform .go { margin-top: auto; padding-top: 8px; font-weight: 800; color: var(--navy); display: flex; align-items: center; gap: 6px; }
        .platform .go svg { width: 18px; height: 18px; }

        .contact { display: grid; grid-template-columns: 1fr 1.1fr; gap: 40px; align-items: start; }
        .contact-list { display: grid; gap: 14px; margin-top: 26px; }
        .contact-item { display: flex; gap: 14px; align-items: center; background: #fff; border: 1px solid var(--line); border-radius: 16px; padding: 16px 18px; text-decoration: none; }
        a.contact-item:hover { border-color: var(--gold-line); }
        .contact-item .icon { width: 44px; height: 44px; border-radius: 12px; background: var(--navy); color: var(--gold-bright); display: grid; place-items: center; flex: none; }
        .contact-item .icon svg { width: 22px; height: 22px; }
        .contact-item small { display: block; color: var(--muted); font-size: 13px; font-weight: 600; }
        .contact-item strong { font-size: 16px; }
        form.card { background: #fff; border: 1px solid var(--line); border-radius: 24px; padding: 32px; box-shadow: 0 30px 60px -40px rgba(11, 31, 58, .35); }
        form.card h3 { margin: 0 0 4px; font-size: 22px; }
        form.card > p { margin: 0 0 18px; color: var(--muted); }
        .field { display: grid; gap: 6px; margin-bottom: 14px; }
        .field label { font-size: 14px; font-weight: 700; }
        .field input, .field select, .field textarea { width: 100%; font: inherit; font-size: 16px; padding: 12px 14px; border: 1px solid var(--line); border-radius: 12px; background: #fff; color: var(--ink); }
        .field input:focus, .field select:focus, .field textarea:focus { outline: 2px solid var(--gold-line); border-color: var(--gold); }
        .field textarea { min-height: 110px; resize: vertical; }
        .field-row { display: grid; grid-template-columns: 1fr 1fr; gap: 14px; }
        form.card .btn { width: 100%; margin-top: 6px; }
        .form-note { color: var(--muted); font-size: 13px; text-align: center; margin: 12px 0 0; }
        .form-note a { color: var(--navy); font-weight: 700; }

        footer { background: var(--navy-deep); color: rgba(255, 255, 255, .72); padding: 56px 0 32px; }
        .foot { display: grid; grid-template-columns: 1.4fr 1fr 1fr; gap: 32px; }
        footer .brand { color: #fff; }
        footer .brand small { color: rgba(255, 255, 255, .55); }
        footer h4 { color: var(--gold-bright); margin: 0 0 12px; font-size: 15px; }
        footer ul { list-style: none; margin: 0; padding: 0; display: grid; gap: 8px; }
        footer a { text-decoration: none; }
        footer a:hover { color: #fff; }
        .foot-bottom { border-top: 1px solid rgba(255, 255, 255, .12); margin-top: 36px; padding-top: 22px; display: flex; flex-wrap: wrap; justify-content: space-between; gap: 10px; font-size: 14px; }
        .powered strong { color: var(--gold-bright); }

        @media (max-width: 960px) {
            nav.links { display: none; }
            .top .btn-ghost { display: none; }
            .top .btn { margin-left: auto; }
            .hero-inner, .split, .contact, .demo-band, .soon { grid-template-columns: 1fr; }
            .soon { padding: 36px 26px; }
            .hero-inner { padding: 48px 22px 64px; gap: 40px; }
            .features { grid-template-columns: 1fr 1fr; }
            .order-card { left: 12px; bottom: 12px; }
            .status-card { right: 12px; top: 12px; }
            .demo-band { padding: 36px 26px; }
            .split-photo { order: -1; }
            .foot { grid-template-columns: 1fr 1fr; }
            .foot > div:first-child { grid-column: 1 / -1; }
        }
        @media (max-width: 620px) {
            section { padding: 68px 0; }
            .features, .platforms, .field-row, .soon-types { grid-template-columns: 1fr; }
            .lead, .page-lead { font-size: 16px; }
            .order-card { width: 220px; }
            .status-card { display: none; }
            form.card { padding: 24px; }
            .foot { grid-template-columns: 1fr; }
            .top-inner { height: 64px; gap: 12px; }
            .brand { font-size: 15px; }
            header.top .brand small { display: none; }
            .top .btn { padding: 9px 14px; font-size: 13px; }
        }
    </style>
</head>
<body>
    <header class="top">
        <div class="wrap top-inner">
            <a href="#top" class="brand" aria-label="DC SmartBiz AI home">
                <span class="brand-mark">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 8.6 8.6 0 0 1-3.9-.9L3 20.5l1.6-4.6A8.4 8.4 0 1 1 21 11.5Z"/><path d="M8.5 11.5h.01M12 11.5h.01M15.5 11.5h.01"/></svg>
                </span>
                <span>DC SmartBiz AI<small>Powered by Digital Creatorss</small></span>
            </a>
            <nav class="links" aria-label="Main">
                <a href="#features">Features</a>
                <a href="#how-it-works">How it works</a>
                <a href="#demo">Live demo</a>
                <a href="#platforms">Our platforms</a>
                <a href="#contact">Contact</a>
            </nav>
            <a href="{{ $whatsAppPortal }}" class="btn btn-ghost" target="_blank" rel="noopener">WhatsApp Portal</a>
            <a href="{{ $demoLink }}" class="btn btn-primary" target="_blank" rel="noopener">Try the demo</a>
        </div>
    </header>

    <main id="top">
        <div class="hero">
            <div class="wrap hero-inner">
                <div>
                    <span class="eyebrow"><span class="dot"></span> WhatsApp ordering + AI for food businesses</span>
                    <h1>Take orders on WhatsApp. <span class="accent">Let AI run the rest.</span></h1>
                    <p class="lead">DC SmartBiz AI gives your restaurant, cloud kitchen or shop its own order link, one-tap order alerts, automatic customer updates and an AI assistant that runs your shop by chat.</p>
                    <div class="cta-row">
                        <a href="{{ $demoLink }}" class="btn btn-primary" target="_blank" rel="noopener">
                            <svg viewBox="0 0 24 24" fill="currentColor"><path d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm5.3 14.2c-.2.6-1.3 1.2-1.8 1.3-.5.1-1 .1-1.7-.1-.4-.1-.9-.3-1.5-.6-2.7-1.2-4.4-3.9-4.6-4.1-.1-.2-1.1-1.5-1.1-2.8 0-1.3.7-2 1-2.3.2-.3.5-.3.7-.3h.5c.2 0 .4 0 .6.5l.8 2c.1.2.1.4 0 .5l-.3.5-.4.4c-.1.1-.3.3-.1.6.2.3.7 1.2 1.6 2 1.1.9 2 1.2 2.3 1.4.3.1.5.1.6-.1l.9-1c.2-.3.4-.2.7-.1l1.9.9c.3.1.5.2.5.3.1.2.1.7-.1 1.3Z"/></svg>
                            Try the live demo
                        </a>
                        <a href="#contact" class="btn btn-ghost">Book a free demo</a>
                    </div>
                    <ul class="ticks">
                        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> No app for your customers</li>
                        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> Works on the WhatsApp you already use</li>
                        <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg> Menu from a single photo</li>
                    </ul>
                </div>
                <div class="hero-art">
                    <div class="hero-photo">
                        <img src="{{ asset('images/home/hero.jpg') }}" alt="A cloud kitchen owner checking a new WhatsApp order on his phone" width="1024" height="768" fetchpriority="high">
                    </div>
                    <div class="float-card order-card" aria-hidden="true">
                        <div class="head">New order #12 <span>Just now</span></div>
                        <div class="meta">2 × Veg Thali, 1 × Paneer Tikka · ₹480</div>
                        <div class="actions"><div class="accept">✅ Accept</div><div class="reject">❌ Reject</div></div>
                    </div>
                    <div class="float-card status-card" aria-hidden="true">
                        <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg></span>
                        <span>Customer notified<small>Order #12 is ready</small></span>
                    </div>
                </div>
            </div>
        </div>

        <div class="strip">
            <div class="wrap strip-inner">
                <strong>Built for</strong>
                <span>Cloud kitchens</span>
                <span>Restaurants</span>
                <span>Cafés</span>
                <span>Bakeries</span>
                <span>Sweet shops</span>
                <span>Tiffin services</span>
            </div>
        </div>

        <section id="features">
            <div class="wrap">
                <div class="section-head">
                    <div class="kicker">Features</div>
                    <h2>Everything your shop needs, right inside WhatsApp</h2>
                    <p>No new software to learn. Your customers order from a simple page and you manage everything from the chat you already use every day.</p>
                </div>
                <div class="features">
                    <div class="feature">
                        <div class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M10 13a5 5 0 0 0 7.5.5l3-3a5 5 0 0 0-7-7l-1.7 1.7"/><path d="M14 11a5 5 0 0 0-7.5-.5l-3 3a5 5 0 0 0 7 7l1.7-1.7"/></svg></div>
                        <h3>Your own order link</h3>
                        <p>Customers open your menu straight from WhatsApp, pick dishes, choose delivery or pickup and order in seconds. No app to download.</p>
                    </div>
                    <div class="feature">
                        <div class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6 8a6 6 0 0 1 12 0c0 7 3 9 3 9H3s3-2 3-9"/><path d="M10.3 21a1.9 1.9 0 0 0 3.4 0"/></svg></div>
                        <h3>Accept or reject in one tap</h3>
                        <p>Every new order lands on your WhatsApp with the items, total and address, plus Accept and Reject buttons.</p>
                    </div>
                    <div class="feature">
                        <div class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 12a9 9 0 1 1-3-6.7L21 8"/><path d="M21 3v5h-5"/><path d="M12 7v5l3 2"/></svg></div>
                        <h3>Automatic order updates</h3>
                        <p>Customers are told the moment their order is accepted, ready or out for delivery, so they never have to call and ask.</p>
                    </div>
                    <div class="feature">
                        <div class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 4h-5L7 7H4a2 2 0 0 0-2 2v9a2 2 0 0 0 2 2h16a2 2 0 0 0 2-2V9a2 2 0 0 0-2-2h-3l-2.5-3Z"/><circle cx="12" cy="13" r="3"/></svg></div>
                        <h3>Menu from a photo</h3>
                        <p>Send a photo or PDF of your printed menu. AI reads every dish, price and section, shows you a preview and adds it in one tap.</p>
                    </div>
                    <div class="feature">
                        <div class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 3v18h18"/><path d="m7 15 4-4 3 3 5-6"/></svg></div>
                        <h3>Stock and sales by chat</h3>
                        <p>Mark a dish sold out, check today's orders or ask for your sales. Just type it in WhatsApp like you would to a manager.</p>
                    </div>
                    <div class="feature">
                        <div class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M8 6h13M8 12h13M8 18h13"/><path d="M3 6h.01M3 12h.01M3 18h.01"/></svg></div>
                        <h3>Many orders, no mix-ups</h3>
                        <p>Every message is tied to its order. Swipe to reply on an order and your answer reaches the right customer, even at peak hours.</p>
                    </div>
                </div>
            </div>
        </section>

        <section id="how-it-works" class="soft">
            <div class="wrap split">
                <div>
                    <div class="kicker">How it works</div>
                    <h2>From "Hi" to delivered in three simple steps</h2>
                    <ol class="steps">
                        <li>
                            <span class="num">1</span>
                            <div>
                                <h3>Customer messages your shop code</h3>
                                <p>They tap your WhatsApp link on Instagram, Google or your website. WhatsApp opens with your shop code ready to send.</p>
                            </div>
                        </li>
                        <li>
                            <span class="num">2</span>
                            <div>
                                <h3>They order from your menu page</h3>
                                <p>A clean menu opens on their phone with your dishes, prices and veg / non-veg marks. They add items, enter the address and place the order.</p>
                            </div>
                        </li>
                        <li>
                            <span class="num">3</span>
                            <div>
                                <h3>You accept, they get live updates</h3>
                                <p>You tap Accept on WhatsApp and mark it ready when it is done. The customer is updated automatically at every step.</p>
                            </div>
                        </li>
                    </ol>
                </div>
                <div class="split-photo">
                    <img src="{{ asset('images/home/customer.jpg') }}" alt="A customer ordering food from her phone at home" width="1024" height="768" loading="lazy">
                </div>
            </div>
        </section>

        <section id="assistant">
            <div class="wrap split">
                <div class="split-photo">
                    <img src="{{ asset('images/home/kitchen.jpg') }}" alt="A kitchen team packing delivery orders next to a phone showing the order list" width="1024" height="768" loading="lazy">
                </div>
                <div>
                    <div class="kicker">AI assistant</div>
                    <h2>A shop manager that lives in your WhatsApp</h2>
                    <p class="page-lead">Ask in plain words, the way you would ask a person. The AI assistant knows your menu, your orders and your sales, and only acts for your own shop.</p>
                    <div class="chat" aria-label="Example conversation with the AI assistant">
                        <div class="bubble me">How many orders today?<small>7:42 pm</small></div>
                        <div class="bubble bot">12 orders today, ₹6,840 in sales. 2 orders are waiting for you to accept.<small>7:42 pm</small></div>
                        <div class="bubble me">Paneer Tikka is finished for today<small>7:43 pm</small></div>
                        <div class="bubble bot">Done ✅ Paneer Tikka is marked sold out. Customers won't be able to order it.<small>7:43 pm</small></div>
                    </div>
                </div>
            </div>
        </section>

        <section id="demo" style="padding-top: 0;">
            <div class="wrap">
                <div class="demo-band">
                    <div style="position: relative; z-index: 1;">
                        <div class="kicker">Live demo</div>
                        <h2>See it working on your own phone</h2>
                        <p>Send our demo shop code on WhatsApp, open the menu and place a test order at our demo kitchen. You will see exactly what your customers will see.</p>
                        <div class="cta-row">
                            <a href="{{ $demoLink }}" class="btn btn-primary" target="_blank" rel="noopener">Open demo on WhatsApp</a>
                            <a href="{{ $bookDemoLink }}" class="btn btn-outline-light" target="_blank" rel="noopener">Book a guided demo</a>
                        </div>
                    </div>
                    <div class="demo-code">
                        <div class="label">Send this code</div>
                        <div class="code">{{ $demoShopCode }}</div>
                        <div class="to">to {{ $demoWhatsAppDisplay }} on WhatsApp</div>
                    </div>
                </div>
            </div>
        </section>

        <section id="appointments" style="padding-top: 0;">
            <div class="wrap">
                <div class="soon">
                    <div>
                        <span class="soon-badge"><span class="dot"></span> Set up on request</span>
                        <h2>Appointment booking on WhatsApp</h2>
                        <p class="lead">Not a food business? We set up the same WhatsApp experience for businesses that run on appointments, tailored to your services and timings.</p>
                        <ul class="soon-list">
                            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg><span><strong>Book from a link.</strong> Customers pick a service, date and time slot from your WhatsApp link.</span></li>
                            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg><span><strong>Confirm in one tap.</strong> Every booking reaches your WhatsApp with Confirm and Decline buttons.</span></li>
                            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg><span><strong>Automatic reminders.</strong> Customers get a reminder before their visit, so fewer people miss appointments.</span></li>
                            <li><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6 9 17l-5-5"/></svg><span><strong>Your day by chat.</strong> Ask the AI assistant for today's bookings or block a slot when you are busy.</span></li>
                        </ul>
                        <div class="cta-row" style="margin-top: 26px;">
                            <a href="{{ $appointmentsRequestLink }}" class="btn btn-primary" target="_blank" rel="noopener">Request appointment booking</a>
                        </div>
                    </div>
                    <div>
                        <div class="soon-types">
                            <div class="soon-type"><span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="6" cy="6" r="3"/><circle cx="6" cy="18" r="3"/><path d="M20 4 8.1 15.9M14.5 14.5 20 20M8.1 8.1 12 12"/></svg></span>Salons, parlours and spas</div>
                            <div class="soon-type"><span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 21s-7-4.4-9.3-9A5.5 5.5 0 0 1 12 6a5.5 5.5 0 0 1 9.3 6c-2.3 4.6-9.3 9-9.3 9Z"/><path d="M12 10v4M10 12h4"/></svg></span>Clinics, doctors and dentists</div>
                            <div class="soon-type"><span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M6.5 6.5v11M17.5 6.5v11M3 9.5v5M21 9.5v5M6.5 12h11"/></svg></span>Gyms, yoga and fitness trainers</div>
                            <div class="soon-type"><span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 10 12 5 2 10l10 5 10-5Z"/><path d="M6 12v5c3 2 9 2 12 0v-5"/></svg></span>Consultants, tutors and coaching</div>
                            <div class="soon-type"><span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.7 6.3a4 4 0 0 0-5.4 5.4L3 18l3 3 6.3-6.3a4 4 0 0 0 5.4-5.4l-2.5 2.5-2.4-.6-.6-2.4 2.5-2.5Z"/></svg></span>Repair and home services</div>
                            <div class="soon-type"><span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg></span>Any business that takes bookings</div>
                        </div>
                    </div>
                </div>
            </div>
        </section>

        <section id="platforms" class="soft">
            <div class="wrap">
                <div class="section-head">
                    <div class="kicker">Our platforms</div>
                    <h2>Part of the Digital Creatorss family</h2>
                    <p>DC SmartBiz AI is built and run by Digital Creatorss, a web, app and software company with 350+ projects delivered.</p>
                </div>
                <div class="platforms">
                    <a class="platform" href="{{ $mainPortal }}" target="_blank" rel="noopener">
                        <span class="tag">Main portal</span>
                        <h3>Digital Creatorss</h3>
                        <p>Websites, mobile apps, custom software, CRM and ERP systems, cloud hosting and server management for businesses across 10+ industries.</p>
                        <span class="go">Visit digitalcreatorss.com <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
                    </a>
                    <a class="platform" href="{{ $whatsAppPortal }}" target="_blank" rel="noopener">
                        <span class="tag">WhatsApp portal</span>
                        <h3>WhatsApp Business Portal</h3>
                        <p>Official WhatsApp Business API for your own number: approved templates, bulk campaigns, chatbots, AI replies and a shared team inbox.</p>
                        <span class="go">Open the WhatsApp portal <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M5 12h14M13 6l6 6-6 6"/></svg></span>
                    </a>
                </div>
            </div>
        </section>

        <section id="contact">
            <div class="wrap contact">
                <div>
                    <div class="kicker">Contact us</div>
                    <h2>Let's get your shop on WhatsApp</h2>
                    <p class="page-lead">Tell us about your business and our team will set up a free demo and walk you through it.</p>
                    <div class="contact-list">
                        <a class="contact-item" href="https://wa.me/{{ $whatsAppNumber }}" target="_blank" rel="noopener">
                            <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 8.6 8.6 0 0 1-3.9-.9L3 20.5l1.6-4.6A8.4 8.4 0 1 1 21 11.5Z"/></svg></span>
                            <span><small>Call or WhatsApp</small><strong>{{ $whatsAppDisplay }}</strong></span>
                        </a>
                        <a class="contact-item" href="mailto:{{ $email }}">
                            <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="2" y="4" width="20" height="16" rx="2"/><path d="m22 7-10 6L2 7"/></svg></span>
                            <span><small>Email</small><strong>{{ $email }}</strong></span>
                        </a>
                        <div class="contact-item">
                            <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M12 22s7-6.2 7-12a7 7 0 0 0-14 0c0 5.8 7 12 7 12Z"/><circle cx="12" cy="10" r="2.5"/></svg></span>
                            <span><small>Office</small><strong>C-84, C Block, Sector 2, Noida, Uttar Pradesh</strong></span>
                        </div>
                        <div class="contact-item">
                            <span class="icon"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="9"/><path d="M12 7v5l3 2"/></svg></span>
                            <span><small>Working hours</small><strong>Monday to Saturday, 10am to 7pm</strong></span>
                        </div>
                    </div>
                </div>
                <form class="card" id="contact-form" data-whatsapp="{{ $whatsAppNumber }}">
                    <h3>Request a free demo</h3>
                    <p>Fill this in and send it to us on WhatsApp in one tap.</p>
                    <div class="field-row">
                        <div class="field">
                            <label for="contact-name">Your name</label>
                            <input id="contact-name" name="name" type="text" autocomplete="name" required>
                        </div>
                        <div class="field">
                            <label for="contact-business">Business name</label>
                            <input id="contact-business" name="business" type="text" autocomplete="organization" required>
                        </div>
                    </div>
                    <div class="field-row">
                        <div class="field">
                            <label for="contact-type">Business type</label>
                            <select id="contact-type" name="type">
                                <option>Cloud kitchen</option>
                                <option>Restaurant</option>
                                <option>Café</option>
                                <option>Bakery or sweet shop</option>
                                <option>Tiffin service</option>
                                <option>Salon or spa (appointments)</option>
                                <option>Clinic or doctor (appointments)</option>
                                <option>Gym or fitness (appointments)</option>
                                <option>Consultant or tutor (appointments)</option>
                                <option>Repair or home services (appointments)</option>
                                <option>Other</option>
                            </select>
                        </div>
                        <div class="field">
                            <label for="contact-city">City</label>
                            <input id="contact-city" name="city" type="text" autocomplete="address-level2">
                        </div>
                    </div>
                    <div class="field">
                        <label for="contact-message">How can we help?</label>
                        <textarea id="contact-message" name="message" placeholder="For example: I get 30 orders a day on calls and want to move them to WhatsApp."></textarea>
                    </div>
                    <button type="submit" class="btn btn-primary">Send on WhatsApp</button>
                    <p class="form-note">Prefer email? Write to <a href="mailto:{{ $email }}">{{ $email }}</a></p>
                </form>
            </div>
        </section>
    </main>

    <footer>
        <div class="wrap">
            <div class="foot">
                <div>
                    <a href="#top" class="brand">
                        <span class="brand-mark"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 11.5a8.4 8.4 0 0 1-9 8.4 8.6 8.6 0 0 1-3.9-.9L3 20.5l1.6-4.6A8.4 8.4 0 1 1 21 11.5Z"/><path d="M8.5 11.5h.01M12 11.5h.01M15.5 11.5h.01"/></svg></span>
                        <span>DC SmartBiz AI<small>Powered by Digital Creatorss</small></span>
                    </a>
                    <p style="max-width: 360px;">WhatsApp ordering and an AI assistant for restaurants, cloud kitchens and shops.</p>
                </div>
                <div>
                    <h4>Product</h4>
                    <ul>
                        <li><a href="#features">Features</a></li>
                        <li><a href="#how-it-works">How it works</a></li>
                        <li><a href="{{ $demoLink }}" target="_blank" rel="noopener">Live demo</a></li>
                        <li><a href="#appointments">Appointment booking</a></li>
                        <li><a href="#contact">Contact us</a></li>
                    </ul>
                </div>
                <div>
                    <h4>Digital Creatorss</h4>
                    <ul>
                        <li><a href="{{ $mainPortal }}" target="_blank" rel="noopener">Main portal</a></li>
                        <li><a href="{{ $whatsAppPortal }}" target="_blank" rel="noopener">WhatsApp portal</a></li>
                        <li><a href="https://wa.me/{{ $whatsAppNumber }}" target="_blank" rel="noopener">{{ $whatsAppDisplay }}</a></li>
                        <li><a href="mailto:{{ $email }}">{{ $email }}</a></li>
                    </ul>
                </div>
            </div>
            <div class="foot-bottom">
                <span>© {{ now()->year }} Digital Creatorss. All rights reserved.</span>
                <span class="powered">Powered by <strong>Digital Creatorss</strong></span>
            </div>
        </div>
    </footer>

    <script>
        document.getElementById('contact-form').addEventListener('submit', function (event) {
            event.preventDefault();
            const form = event.target;
            const value = (name) => form.elements[name].value.trim();
            const lines = [
                'Hi Digital Creatorss, I would like a demo of DC SmartBiz AI.',
                'Name: ' + value('name'),
                'Business: ' + value('business') + ' (' + value('type') + ')',
            ];
            if (value('city')) {
                lines.push('City: ' + value('city'));
            }
            if (value('message')) {
                lines.push(value('message'));
            }
            window.open('https://wa.me/' + form.dataset.whatsapp + '?text=' + encodeURIComponent(lines.join('\n')), '_blank', 'noopener');
        });
    </script>
</body>
</html>
