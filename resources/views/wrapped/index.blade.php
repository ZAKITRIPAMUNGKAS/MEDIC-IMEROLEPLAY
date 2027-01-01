<!DOCTYPE html>
<html lang="id" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="theme-color" content="#05070d">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <title>MedicIME Wrapped — {{ $user->name }}</title>

    <!-- Swiper CSS (Local) -->
    <link rel="stylesheet" href="{{ asset('assets/wrapped/swiper-bundle.min.css') }}">

    <!-- Canvas Confetti (Local) -->
    <script src="{{ asset('assets/wrapped/confetti.browser.min.js') }}"></script>

    <!-- Fonts - Editorial Typography -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link
        href="https://fonts.googleapis.com/css2?family=Outfit:wght@400;500;600;700;800;900&family=JetBrains+Mono:wght@400;500;700;800&display=swap"
        rel="stylesheet">
    <style>
        :root {
            --swiper-theme-color: #ffffff;
            --bg-obsidian: #05070d;
            --border-glass: rgba(255, 255, 255, 0.11);
            --border-specular: rgba(255, 255, 255, 0.22);
        }

        *, *::before, *::after {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        html,
        body {
            height: 100vh;
            height: 100dvh;
            width: 100%;
            font-family: 'Outfit', -apple-system, BlinkMacSystemFont, sans-serif;
        }

        body {
            background-color: var(--bg-obsidian);
            color: #ffffff;
            overflow: hidden;
            overscroll-behavior: none;
            -webkit-tap-highlight-color: transparent;
            -webkit-font-smoothing: antialiased;
        }

        button {
            font-family: inherit;
            cursor: pointer;
            border: none;
            background: none;
            color: inherit;
        }

        .hidden {
            display: none !important;
        }

        .font-mono-num {
            font-family: 'JetBrains Mono', ui-monospace, SFMono-Regular, monospace;
            font-variant-numeric: tabular-nums;
        }

        /* Subtle film grain + editorial grid */
        .noise-overlay {
            position: fixed;
            inset: 0;
            background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 200 200' xmlns='http://www.w3.org/2000/svg'%3E%3Cfilter id='n'%3E%3CfeTurbulence type='fractalNoise' baseFrequency='0.85' numOctaves='3' stitchTiles='stitch'/%3E%3C/filter%3E%3Crect width='100%25' height='100%25' filter='url(%23n)' opacity='0.035'/%3E%3C/svg%3E");
            z-index: 45;
            pointer-events: none;
        }

        .grid-overlay {
            position: fixed;
            inset: 0;
            background-image:
                linear-gradient(rgba(255, 255, 255, 0.024) 1px, transparent 1px),
                linear-gradient(90deg, rgba(255, 255, 255, 0.024) 1px, transparent 1px);
            background-size: 48px 48px;
            mask-image: radial-gradient(circle at center, rgba(0, 0, 0, 0.65) 0%, transparent 78%);
            -webkit-mask-image: radial-gradient(circle at center, rgba(0, 0, 0, 0.65) 0%, transparent 78%);
            z-index: 1;
            pointer-events: none;
        }

        .particles-layer {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 2;
            overflow: hidden;
        }

        .money-layer {
            position: fixed;
            inset: 0;
            pointer-events: none;
            z-index: 60;
        }

        /* --- PER-SLIDE ATMOSPHERIC AURA --- */
        .gradient-bg {
            position: absolute;
            inset: 0;
            z-index: 0;
            overflow: hidden;
            transition: transform 0.7s cubic-bezier(0.16, 1, 0.3, 1);
            background: var(--bg-obsidian);
        }

        .aura-orb {
            position: absolute;
            border-radius: 50%;
            filter: blur(95px);
            opacity: 0.45;
            animation: drift 16s ease-in-out infinite alternate;
            will-change: transform;
        }

        .aura-orb.slow {
            animation-duration: 22s;
            animation-direction: alternate-reverse;
        }

        @keyframes drift {
            0% { transform: translate3d(0, 0, 0) scale(1); }
            50% { transform: translate3d(24px, -28px, 0) scale(1.08); }
            100% { transform: translate3d(-18px, 18px, 0) scale(0.95); }
        }

        /* --- EDITORIAL GLASS SURFACES --- */
        .glass-card {
            background: linear-gradient(155deg, rgba(255, 255, 255, 0.08) 0%, rgba(255, 255, 255, 0.025) 100%);
            backdrop-filter: blur(22px);
            -webkit-backdrop-filter: blur(22px);
            border: 1px solid var(--border-glass);
            box-shadow:
                0 20px 50px rgba(0, 0, 0, 0.38),
                inset 0 1px 0 rgba(255, 255, 255, 0.14);
        }

        .glass-card-strong {
            background: linear-gradient(155deg, rgba(255, 255, 255, 0.12) 0%, rgba(255, 255, 255, 0.03) 100%);
            backdrop-filter: blur(28px);
            -webkit-backdrop-filter: blur(28px);
            border: 1px solid var(--border-specular);
            box-shadow:
                0 28px 70px rgba(0, 0, 0, 0.45),
                inset 0 1px 0 rgba(255, 255, 255, 0.22);
        }

        .glass-pill {
            background: rgba(255, 255, 255, 0.07);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.14);
        }

        /* --- TOP CHROME: PROGRESS, BRAND, ACTIONS --- */
        .story-bars {
            position: fixed;
            top: max(env(safe-area-inset-top, 12px), 12px);
            left: 50%;
            transform: translateX(-50%);
            width: min(100% - 24px, 680px);
            z-index: 65;
            display: flex;
            gap: 6px;
            transition: opacity 0.4s ease;
        }

        .bar-track {
            flex: 1;
            height: 3px;
            background: rgba(255, 255, 255, 0.16);
            border-radius: 999px;
            overflow: hidden;
            cursor: pointer;
        }

        .bar-fill {
            height: 100%;
            background: linear-gradient(90deg, rgba(255, 255, 255, 0.85), #ffffff);
            width: 0%;
            border-radius: 999px;
            transition: width 0.55s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .top-brand {
            position: fixed;
            top: calc(max(env(safe-area-inset-top, 12px), 12px) + 18px);
            left: 16px;
            z-index: 70;
            display: flex;
            align-items: center;
        }

        .brand-pill {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 6px 12px;
            border-radius: 14px;
        }

        .brand-logo-ime {
            height: 26px;
            width: auto;
            max-width: 80px;
            object-fit: contain;
            display: block;
        }

        .brand-logo-ml {
            height: 22px;
            width: auto;
            max-width: 80px;
            object-fit: contain;
            display: block;
        }

        .brand-sep {
            color: rgba(255, 255, 255, 0.28);
            font-size: 11px;
            font-weight: 600;
        }

        .top-actions {
            position: fixed;
            top: calc(max(env(safe-area-inset-top, 12px), 12px) + 18px);
            right: 16px;
            z-index: 70;
            display: flex;
            align-items: center;
            gap: 8px;
        }

        .icon-btn {
            width: 40px;
            height: 40px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: rgba(255, 255, 255, 0.78);
            transition: background 0.2s ease, color 0.2s ease, transform 0.15s ease;
        }

        .icon-btn:hover {
            background: rgba(255, 255, 255, 0.14);
            color: #ffffff;
        }

        .icon-btn:active {
            transform: scale(0.9);
        }

        /* --- RIGHT VERTICAL DOT NAVIGATION --- */
        .side-dots {
            position: fixed;
            right: 18px;
            top: 50%;
            transform: translateY(-50%);
            z-index: 65;
            display: flex;
            flex-direction: column;
            gap: 10px;
            align-items: center;
            transition: opacity 0.4s ease;
        }

        .side-dot {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.22);
            border: 1px solid rgba(255, 255, 255, 0.12);
            transition: all 0.35s cubic-bezier(0.22, 1, 0.36, 1);
        }

        .side-dot:hover {
            background: rgba(255, 255, 255, 0.55);
            transform: scale(1.25);
        }

        .side-dot.active {
            height: 26px;
            background: #ffffff;
            box-shadow: 0 0 14px rgba(255, 255, 255, 0.55);
        }

        /* --- TYPOGRAPHY GRADIENTS --- */
        .text-grad-hero {
            background: linear-gradient(120deg, #ffffff 0%, #93c5fd 42%, #c4b5fd 78%, #f9a8d4 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .text-grad-amber {
            background: linear-gradient(120deg, #fef08a 0%, #fb923c 55%, #f97316 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .text-grad-rose {
            background: linear-gradient(120deg, #fecdd3 0%, #fb7185 50%, #f43f5e 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .text-grad-violet {
            background: linear-gradient(120deg, #e9d5ff 0%, #c084fc 50%, #818cf8 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .text-grad-emerald {
            background: linear-gradient(120deg, #bbf7d0 0%, #34d399 55%, #10b981 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        .text-grad-gold {
            background: linear-gradient(120deg, #fef9c3 0%, #facc15 48%, #f59e0b 100%);
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
        }

        /* --- SWIPER LAYOUT & TRANSITIONS --- */
        .swiper {
            width: 100%;
            height: 100%;
        }

        .swiper-slide {
            position: relative;
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: calc(env(safe-area-inset-top, 12px) + 64px) 24px calc(env(safe-area-inset-bottom, 12px) + 28px);
            overflow: hidden;
            transition:
                transform 0.7s cubic-bezier(0.16, 1, 0.3, 1),
                filter 0.7s ease,
                opacity 0.7s ease;
        }

        .swiper-slide-prev,
        .swiper-slide-next {
            filter: blur(5px) brightness(0.55);
            transform: scale(0.94);
            opacity: 0.45;
        }

        .swiper-slide-active {
            filter: blur(0);
            transform: scale(1);
            opacity: 1;
        }

        .slide-content {
            position: relative;
            z-index: 10;
            width: 100%;
            max-width: 500px;
        }

        .text-center { text-align: center; }
        .text-left { text-align: left; }
        .text-right { text-align: right; }

        /* --- MOTION REVEAL SYSTEM --- */
        .motion {
            opacity: 0;
            transform: translateY(22px) scale(0.98);
            transition:
                opacity 0.65s cubic-bezier(0.16, 1, 0.3, 1),
                transform 0.65s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .motion.show {
            opacity: 1;
            transform: translateY(0) scale(1);
        }

        /* --- SLIDE 1: INTRO --- */
        .hero-badge {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 16px;
            border-radius: 999px;
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: #bae6fd;
            margin-bottom: 24px;
        }

        .pulse-dot {
            width: 7px;
            height: 7px;
            border-radius: 50%;
            background: #34d399;
            box-shadow: 0 0 10px rgba(52, 211, 153, 0.8);
            animation: pulseSoft 2s ease-in-out infinite;
        }

        @keyframes pulseSoft {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.45; transform: scale(0.85); }
        }

        .avatar-wrap {
            position: relative;
            width: 128px;
            height: 128px;
            margin: 0 auto 22px;
        }

        .avatar-ring {
            position: absolute;
            inset: -7px;
            border-radius: 50%;
            background: conic-gradient(from 0deg, #38bdf8, #818cf8, #f472b6, #38bdf8);
            -webkit-mask: radial-gradient(farthest-side, transparent calc(100% - 2.5px), #000 calc(100% - 2px));
            mask: radial-gradient(farthest-side, transparent calc(100% - 2.5px), #000 calc(100% - 2px));
            animation: spinSlow 10s linear infinite;
        }

        .avatar-img {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid rgba(255, 255, 255, 0.16);
            box-shadow: 0 18px 48px rgba(56, 189, 248, 0.28);
            display: block;
        }

        .avatar-fallback {
            width: 100%;
            height: 100%;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 46px;
            font-weight: 800;
            color: #ffffff;
            background: linear-gradient(135deg, #0ea5e9, #4f46e5);
            border: 3px solid rgba(255, 255, 255, 0.16);
            box-shadow: 0 18px 48px rgba(56, 189, 248, 0.28);
        }

        .hero-greeting {
            font-size: 18px;
            font-weight: 500;
            color: rgba(255, 255, 255, 0.62);
            margin-bottom: 4px;
        }

        .hero-name {
            font-size: clamp(34px, 7vw, 56px);
            font-weight: 800;
            line-height: 1.1;
            letter-spacing: -0.02em;
            margin-bottom: 14px;
        }

        .hero-sub {
            font-size: 15px;
            line-height: 1.6;
            color: rgba(255, 255, 255, 0.65);
            max-width: 360px;
            margin: 0 auto 18px;
        }

        .period-chip {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 7px 14px;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.06);
            border: 1px solid rgba(255, 255, 255, 0.12);
            font-size: 12px;
            color: rgba(255, 255, 255, 0.8);
        }

        .scroll-cue {
            position: absolute;
            bottom: 22px;
            left: 0;
            width: 100%;
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 4px;
            z-index: 10;
        }

        .scroll-cue-text {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.22em;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.48);
        }

        .scroll-cue-arrow {
            color: rgba(255, 255, 255, 0.65);
            animation: scrollCue 1.8s ease-in-out infinite;
        }

        @keyframes scrollCue {
            0%, 100% { transform: translateY(0); opacity: 0.45; }
            50% { transform: translateY(6px); opacity: 1; }
        }

        /* --- SHARED SECTION HEADERS --- */
        .eyebrow {
            font-size: 11px;
            font-weight: 600;
            letter-spacing: 0.24em;
            text-transform: uppercase;
            margin-bottom: 6px;
        }

        .eyebrow-amber { color: #fcd34d; }
        .eyebrow-rose { color: #fda4af; }
        .eyebrow-violet { color: #d8b4fe; }
        .eyebrow-emerald { color: #6ee7b7; }
        .eyebrow-gold { color: #fde68a; }

        .section-title {
            font-size: clamp(26px, 5vw, 34px);
            font-weight: 800;
            letter-spacing: -0.02em;
            color: #ffffff;
        }

        /* --- SLIDE 2: DEDICATION & 12-MONTH CHART --- */
        .section-header {
            text-align: center;
            margin-bottom: 18px;
        }

        .hero-stat-card {
            border-radius: 26px;
            padding: 26px 24px;
            text-align: center;
            margin-bottom: 12px;
        }

        .hero-stat-label {
            font-size: 11px;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: #fcd34d;
            margin-bottom: 8px;
        }

        .hero-stat-num {
            font-size: clamp(48px, 11vw, 72px);
            font-weight: 800;
            line-height: 1;
            letter-spacing: -0.03em;
        }

        .hero-stat-unit {
            font-size: 22px;
            font-weight: 500;
            color: rgba(255, 255, 255, 0.45);
            margin-left: 6px;
            -webkit-text-fill-color: rgba(255, 255, 255, 0.45);
        }

        .empty-note {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
            margin-top: 10px;
        }

        .stat-grid-3 {
            display: grid;
            grid-template-columns: repeat(3, minmax(0, 1fr));
            gap: 10px;
            margin-bottom: 12px;
        }

        .stat-tile {
            border-radius: 18px;
            padding: 14px 10px;
            text-align: center;
        }

        .stat-tile-val {
            font-size: 22px;
            font-weight: 700;
            color: #ffffff;
            line-height: 1.2;
        }

        .stat-tile-val.amber { color: #fde68a; }

        .stat-tile-lbl {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.48);
            margin-top: 4px;
        }

        .chart-card {
            border-radius: 20px;
            padding: 16px 16px 14px;
        }

        .chart-head {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 8px;
            margin-bottom: 10px;
        }

        .chart-title {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.55);
        }

        .chart-peak {
            font-size: 11px;
            color: #fcd34d;
        }

        .month-chart {
            display: grid;
            grid-template-columns: repeat(12, minmax(0, 1fr));
            gap: 6px;
            align-items: end;
            height: 86px;
            padding-top: 6px;
        }

        .month-col {
            display: flex;
            flex-direction: column;
            align-items: center;
            height: 100%;
            justify-content: flex-end;
            gap: 6px;
        }

        .month-bar-track {
            width: 100%;
            flex: 1;
            display: flex;
            align-items: flex-end;
            justify-content: center;
        }

        .month-bar {
            width: 100%;
            max-width: 18px;
            border-radius: 6px 6px 3px 3px;
            background: rgba(255, 255, 255, 0.14);
            transition: height 0.85s cubic-bezier(0.16, 1, 0.3, 1);
        }

        .month-bar.has-val {
            background: linear-gradient(180deg, rgba(251, 146, 60, 0.92) 0%, rgba(234, 88, 12, 0.42) 100%);
        }

        .month-bar.is-peak {
            background: linear-gradient(180deg, #fef08a 0%, #fb923c 55%, #ea580c 100%);
            box-shadow: 0 0 18px rgba(251, 146, 60, 0.55);
        }

        .month-label {
            font-size: 9px;
            font-weight: 600;
            color: rgba(255, 255, 255, 0.42);
            text-transform: uppercase;
        }

        .month-label.is-peak {
            color: #fde68a;
        }

        /* --- SLIDE 3: PATIENTS --- */
        .icon-box-lg {
            width: 88px;
            height: 88px;
            border-radius: 26px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 46px;
            margin-bottom: 22px;
        }

        .patients-num {
            font-size: clamp(64px, 15vw, 96px);
            font-weight: 800;
            line-height: 1;
            margin-bottom: 12px;
        }

        .patients-sub {
            font-size: 14px;
            color: rgba(255, 255, 255, 0.6);
            margin-bottom: 28px;
        }

        .top-case-pill {
            display: inline-flex;
            align-items: center;
            gap: 12px;
            padding: 12px 18px;
            border-radius: 18px;
        }

        .top-case-icon {
            width: 40px;
            height: 40px;
            border-radius: 12px;
            background: rgba(244, 63, 94, 0.2);
            border: 1px solid rgba(251, 113, 133, 0.28);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
        }

        .top-case-kicker {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.16em;
            text-transform: uppercase;
            color: rgba(254, 205, 211, 0.72);
        }

        .top-case-val {
            font-size: 15px;
            font-weight: 700;
            color: #ffffff;
            margin-top: 2px;
        }

        /* --- SLIDE 4: PEAK MOMENTS --- */
        .peak-stack {
            display: flex;
            flex-direction: column;
            gap: 12px;
        }

        .peak-card {
            padding: 18px 20px;
            border-radius: 20px;
            display: flex;
            align-items: center;
            gap: 16px;
            border-left-width: 4px;
            border-left-style: solid;
        }

        .peak-card.amber { border-left-color: #fbbf24; }
        .peak-card.pink { border-left-color: #f472b6; }
        .peak-card.sky { border-left-color: #38bdf8; }

        .peak-icon {
            width: 48px;
            height: 48px;
            border-radius: 15px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            flex-shrink: 0;
        }

        .peak-icon.amber { background: rgba(245, 158, 11, 0.16); border: 1px solid rgba(251, 191, 36, 0.26); }
        .peak-icon.pink { background: rgba(236, 72, 153, 0.16); border: 1px solid rgba(244, 114, 182, 0.26); }
        .peak-icon.sky { background: rgba(14, 165, 233, 0.16); border: 1px solid rgba(56, 189, 248, 0.26); }

        .peak-info {
            flex: 1;
            min-width: 0;
        }

        .peak-kicker {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.18em;
            text-transform: uppercase;
        }

        .peak-kicker.amber { color: #fcd34d; }
        .peak-kicker.pink { color: #f9a8d4; }
        .peak-kicker.sky { color: #7dd3fc; }

        .peak-main {
            font-size: 21px;
            font-weight: 700;
            color: #ffffff;
            margin-top: 2px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }

        .peak-metric {
            text-align: right;
            flex-shrink: 0;
        }

        .peak-metric-val {
            font-size: 18px;
            font-weight: 700;
        }

        .peak-metric-val.amber { color: #fde68a; }
        .peak-metric-val.pink { color: #fbcfe8; }
        .peak-metric-val.sky { color: #bae6fd; }

        .peak-metric-sub {
            font-size: 10px;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.42);
            margin-top: 2px;
        }

        /* --- SLIDE 5: SALARY --- */
        .icon-box-md {
            width: 78px;
            height: 78px;
            border-radius: 24px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 38px;
            margin-bottom: 22px;
        }

        .salary-card {
            border-radius: 26px;
            padding: 28px 20px;
            cursor: pointer;
            user-select: none;
            transition: transform 0.2s ease;
        }

        .salary-card:hover { transform: scale(1.015); }
        .salary-card:active { transform: scale(0.98); }

        .salary-num {
            font-size: clamp(28px, 6.5vw, 46px);
            font-weight: 800;
            letter-spacing: -0.02em;
            line-height: 1.15;
        }

        .salary-period {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
            margin-top: 10px;
        }

        .tap-celebrate-btn {
            display: inline-flex;
            align-items: center;
            gap: 8px;
            margin-top: 18px;
            padding: 9px 18px;
            border-radius: 999px;
            font-size: 12px;
            color: #a7f3d0;
            transition: background 0.2s ease;
        }

        .tap-celebrate-btn:hover {
            background: rgba(255, 255, 255, 0.12);
        }

        /* --- SLIDE 6: PERSONA & BADGES --- */
        .badge-medallion {
            position: relative;
            width: 196px;
            height: 196px;
            margin: 0 auto 22px;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .badge-ring-outer {
            position: absolute;
            inset: 0;
            border-radius: 50%;
            border: 1px dashed rgba(251, 191, 36, 0.4);
            animation: spinSlow 24s linear infinite;
        }

        .badge-ring-inner {
            position: absolute;
            inset: 14px;
            border-radius: 50%;
            border: 1px solid rgba(255, 255, 255, 0.1);
        }

        .badge-glow-bg {
            position: absolute;
            inset: 22px;
            border-radius: 50%;
            background: rgba(245, 158, 11, 0.2);
            filter: blur(28px);
        }

        .badge-emoji {
            position: relative;
            z-index: 2;
            font-size: 86px;
            cursor: pointer;
            transition: transform 0.25s ease;
        }

        .badge-emoji:hover { transform: scale(1.1); }

        .badge-title {
            font-size: clamp(28px, 6vw, 38px);
            font-weight: 800;
            line-height: 1.15;
            margin-bottom: 12px;
        }

        .badge-desc {
            padding: 16px 20px;
            border-radius: 18px;
            font-size: 14px;
            line-height: 1.6;
            color: rgba(255, 255, 255, 0.82);
            max-width: 380px;
            margin: 0 auto;
        }

        .ach-section {
            margin-top: 20px;
        }

        .ach-heading {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.2em;
            text-transform: uppercase;
            color: rgba(255, 255, 255, 0.45);
            margin-bottom: 10px;
        }

        .ach-list {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            justify-content: center;
        }

        .ach-pill {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            padding: 6px 12px;
            border-radius: 999px;
            font-size: 12px;
            color: rgba(255, 255, 255, 0.9);
        }

        /* --- SLIDE 7: OUTRO --- */
        .outro-scroll-box {
            max-height: calc(100dvh - 104px);
            overflow-y: auto;
            scrollbar-width: none;
            padding: 4px 2px;
        }

        .outro-scroll-box::-webkit-scrollbar {
            display: none;
        }

        .outro-title {
            font-size: clamp(28px, 6vw, 38px);
            font-weight: 800;
            margin-bottom: 16px;
        }

        .quote-card {
            position: relative;
            padding: 18px 20px 18px 24px;
            border-radius: 20px;
            margin-bottom: 12px;
            overflow: hidden;
            text-align: left;
        }

        .quote-accent {
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            background: linear-gradient(180deg, #38bdf8, #8b5cf6, #ec4899);
        }

        .quote-text {
            font-family: Georgia, 'Times New Roman', serif;
            font-style: italic;
            font-size: 16px;
            line-height: 1.55;
            color: rgba(255, 255, 255, 0.92);
        }

        .quote-author {
            text-align: right;
            font-size: 12px;
            color: rgba(255, 255, 255, 0.5);
            margin-top: 8px;
        }

        .msg-card {
            padding: 15px 18px;
            border-radius: 18px;
            margin-bottom: 12px;
            text-align: left;
        }

        .msg-card.amber-border {
            border-color: rgba(234, 179, 8, 0.24);
        }

        .msg-head {
            display: flex;
            align-items: center;
            gap: 12px;
            margin-bottom: 8px;
        }

        .msg-avatar {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            flex-shrink: 0;
        }

        .msg-avatar.cyan { background: linear-gradient(135deg, #22d3ee, #3b82f6); }
        .msg-avatar.amber { background: linear-gradient(135deg, #facc15, #f97316); }

        .msg-from {
            font-size: 11px;
            font-weight: 700;
            letter-spacing: 0.1em;
            text-transform: uppercase;
        }

        .msg-from.cyan { color: #22d3ee; }
        .msg-from.amber { color: #facc15; }

        .msg-sub {
            font-size: 12px;
            color: rgba(255, 255, 255, 0.58);
        }

        .msg-body {
            font-size: 13.5px;
            line-height: 1.55;
            color: rgba(255, 255, 255, 0.84);
        }

        .msg-sign {
            text-align: right;
            font-size: 12px;
            margin-top: 8px;
        }

        .msg-sign.cyan { color: rgba(34, 211, 238, 0.82); }
        .msg-sign.amber { color: rgba(250, 204, 21, 0.85); }

        .cta-btn {
            width: 100%;
            padding: 14px 20px;
            border-radius: 999px;
            background: #ffffff;
            color: #020617;
            font-size: 15px;
            font-weight: 700;
            display: flex;
            align-items: center;
            justify-content: center;
            gap: 8px;
            margin-top: 6px;
            box-shadow: 0 12px 36px rgba(255, 255, 255, 0.22);
            transition: transform 0.2s ease, box-shadow 0.2s ease;
        }

        .cta-btn:hover {
            transform: scale(1.015);
            box-shadow: 0 16px 44px rgba(255, 255, 255, 0.34);
        }

        .cta-btn:active {
            transform: scale(0.98);
        }

        .outro-footer {
            margin-top: 14px;
            font-size: 10px;
            color: rgba(255, 255, 255, 0.36);
        }

        /* --- ANIMATIONS --- */
        @keyframes spinSlow {
            to { transform: rotate(360deg); }
        }

        @keyframes floatGentle {
            0%, 100% { transform: translateY(0); }
            50% { transform: translateY(-8px); }
        }

        .animate-float-gentle {
            animation: floatGentle 4.5s ease-in-out infinite;
        }

        .ambient-particle {
            position: absolute;
            bottom: -36px;
            font-size: 15px;
            opacity: 0;
            pointer-events: none;
            animation: riseUp linear forwards;
        }

        @keyframes riseUp {
            0% { transform: translateY(0) scale(0.8); opacity: 0; }
            15% { opacity: 0.26; }
            85% { opacity: 0.16; }
            100% { transform: translateY(-110vh) scale(1.1); opacity: 0; }
        }

        /* --- RESPONSIVE --- */
        @media (max-width: 640px) {
            .swiper-slide {
                padding: calc(env(safe-area-inset-top, 12px) + 58px) 18px calc(env(safe-area-inset-bottom, 12px) + 22px);
            }
            .brand-logo-ime { height: 22px; }
            .brand-logo-ml { height: 18px; }
            .side-dots { right: 8px; gap: 7px; }
            .side-dot { width: 6px; height: 6px; }
            .side-dot.active { height: 18px; }
            .avatar-wrap { width: 112px; height: 112px; margin-bottom: 18px; }
            .stat-tile-val { font-size: 19px; }
            .month-chart { gap: 4px; height: 74px; }
            .peak-main { font-size: 18px; }
            .badge-medallion { width: 168px; height: 168px; }
            .badge-emoji { font-size: 72px; }
        }

        @media (prefers-reduced-motion: reduce) {
            .aura-orb,
            .avatar-ring,
            .animate-float-gentle,
            .scroll-cue-arrow,
            .badge-ring-outer,
            .pulse-dot {
                animation: none !important;
            }
            .motion {
                transition: opacity 0.2s ease !important;
                transform: none !important;
            }
        }
    </style>
</head>

<body>
    <!-- Subtle Overlays -->
    <div class="grid-overlay"></div>
    <div class="noise-overlay"></div>
    <div id="particlesContainer" class="particles-layer"></div>
    <div id="moneyContainer" class="money-layer"></div>

    <!-- Top Story Progress Bars -->
    <div class="story-bars" id="storyBars" aria-label="Progress slide"></div>

    <!-- Right Vertical Dot Navigation -->
    <div class="side-dots" id="sideDots" aria-label="Navigasi slide"></div>

    <!-- Top-Left Brand Watermark -->
    <div class="top-brand">
        <div class="glass-pill brand-pill">
            <img src="{{ asset('images/logoime.webp') }}" alt="IME" class="brand-logo-ime">
            <span class="brand-sep">×</span>
            <img src="{{ asset('images/motionlife-logo.png') }}" alt="Motion Life" class="brand-logo-ml">
        </div>
    </div>

    <!-- Top-Right Action Controls -->
    <div class="top-actions">
        <button onclick="toggleMusic()" id="musicToggle" title="Suara Musik" class="glass-pill icon-btn">
            <svg id="soundOnIcon" xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24"
                fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon>
                <path d="M19.07 4.93a10 10 0 0 1 0 14.14M15.54 8.46a5 5 0 0 1 0 7.07"></path>
            </svg>
            <svg id="soundOffIcon" class="hidden" xmlns="http://www.w3.org/2000/svg" width="18" height="18"
                viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"
                stroke-linejoin="round">
                <polygon points="11 5 6 9 2 9 2 15 6 15 11 19 11 5"></polygon>
                <line x1="23" y1="9" x2="17" y2="15"></line>
                <line x1="17" y1="9" x2="23" y2="15"></line>
            </svg>
        </button>
        <button onclick="closeWrapped()" title="Tutup Wrapped" class="glass-pill icon-btn">
            <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none"
                stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                <line x1="18" y1="6" x2="6" y2="18"></line>
                <line x1="6" y1="6" x2="18" y2="18"></line>
            </svg>
        </button>
    </div>

    <!-- Background Music -->
    <audio id="bgMusic" loop muted autoplay>
        <source src="/SnapTik.Net_7586158924605230343.mp3" type="audio/mpeg">
    </audio>

    <!-- Main Vertical Swiper -->
    <div class="swiper mySwiper">
        <div class="swiper-wrapper">

            <!-- SLIDE 1: INTRO -->
            <div class="swiper-slide" data-slide="intro">
                <div class="gradient-bg">
                    <div class="aura-orb" style="width: 380px; height: 380px; top: -12%; left: -12%; background: #2563eb;"></div>
                    <div class="aura-orb slow" style="width: 420px; height: 420px; bottom: -16%; right: -12%; background: #7c3aed;"></div>
                    <div class="aura-orb" style="width: 260px; height: 260px; top: 32%; right: 8%; background: #ec4899; opacity: 0.28;"></div>
                </div>

                <div class="slide-content text-center">
                    <div class="glass-pill hero-badge motion" data-delay="80">
                        <span class="pulse-dot"></span>
                        <span>MedicIME Wrapped</span>
                        <span style="opacity: 0.35;">•</span>
                        <span style="color: rgba(255,255,255,0.88);">{{ $stats['period_badge'] }}</span>
                    </div>

                    <div class="avatar-wrap motion" data-delay="180">
                        <div class="avatar-ring"></div>
                        @if($user->profile_image)
                            <img src="{{ $user->profile_image_url }}" alt="{{ $user->name }}" class="avatar-img"
                                onerror="this.onerror=null; this.parentElement.innerHTML='<div class=\'avatar-ring\'></div><div class=\'avatar-fallback\'>{{ strtoupper(substr($user->name, 0, 1)) }}</div>';">
                        @else
                            <div class="avatar-fallback">
                                {{ strtoupper(substr($user->name, 0, 1)) }}
                            </div>
                        @endif
                    </div>

                    <p class="hero-greeting motion" data-delay="280">Halo,</p>
                    <h1 class="hero-name text-grad-hero motion" data-delay="380">{{ $user->name }}</h1>

                    <p class="hero-sub motion" data-delay="520">
                        Rangkuman perjalanan dan dedikasi medis kamu selama 1 tahun penuh ke belakang.
                    </p>

                    <div class="period-chip font-mono-num motion" data-delay="640">
                        <span>📅</span>
                        <span>{{ $stats['period_label'] }}</span>
                    </div>
                </div>

                <!-- Bottom Scroll Cue -->
                <div class="scroll-cue motion" data-delay="850">
                    <span class="scroll-cue-text">Scroll ke bawah</span>
                    <div class="scroll-cue-arrow">
                        <svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none"
                            stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <polyline points="6 9 12 15 18 9"></polyline>
                        </svg>
                    </div>
                </div>
            </div>

            <!-- SLIDE 2: DEDICATION & 12-MONTH ACTIVITY -->
            <div class="swiper-slide" data-slide="hours">
                <div class="gradient-bg">
                    <div class="aura-orb" style="width: 440px; height: 440px; top: -18%; left: -10%; background: #ea580c; opacity: 0.38;"></div>
                    <div class="aura-orb slow" style="width: 360px; height: 360px; bottom: -14%; right: -10%; background: #f59e0b; opacity: 0.32;"></div>
                </div>

                <div class="slide-content">
                    <div class="section-header motion" data-delay="120">
                        <p class="eyebrow eyebrow-amber font-mono-num">{{ $stats['period_label'] }}</p>
                        <h2 class="section-title">Dedikasi Waktu</h2>
                    </div>

                    <!-- Hero Total Hours -->
                    <div class="glass-card-strong hero-stat-card motion" data-delay="260">
                        <div class="hero-stat-label font-mono-num">Total Jam Praktik (1 Tahun)</div>
                        <div class="hero-stat-num font-mono-num text-grad-amber" id="hoursNumber"
                            data-target="{{ $stats['total_hours'] }}">
                            {{ number_format($stats['total_hours'], $stats['total_hours'] == floor($stats['total_hours']) ? 0 : 1, ',', '.') }}<span class="hero-stat-unit">jam</span>
                        </div>
                        @if($stats['total_hours'] == 0)
                            <p class="empty-note">Belum ada catatan kehadiran pada periode {{ $stats['period_label'] }}</p>
                        @endif
                    </div>

                    <!-- 3 Compact Stat Tiles -->
                    <div class="stat-grid-3 motion" data-delay="420">
                        <div class="glass-card stat-tile">
                            <div class="stat-tile-val font-mono-num">{{ number_format($stats['total_days_worked']) }}</div>
                            <div class="stat-tile-lbl">Hari Kerja</div>
                        </div>
                        <div class="glass-card stat-tile">
                            <div class="stat-tile-val font-mono-num">{{ number_format($stats['total_sessions']) }}</div>
                            <div class="stat-tile-lbl">Total Sesi</div>
                        </div>
                        <div class="glass-card stat-tile">
                            <div class="stat-tile-val amber font-mono-num">
                                {{ $stats['average_hours_per_day'] }}<span style="font-size: 12px; opacity: 0.55; margin-left: 2px;">h</span>
                            </div>
                            <div class="stat-tile-lbl">Jam / Hari</div>
                        </div>
                    </div>

                    <!-- 12-Month Rhythm Bar Chart -->
                    <div class="glass-card chart-card motion" data-delay="580">
                        <div class="chart-head">
                            <span class="chart-title">Ritme 12 Bulan Terakhir</span>
                            @if($stats['busiest_month'])
                                <span class="chart-peak font-mono-num">
                                    Puncak: {{ $stats['busiest_month']['short_name'] }} ({{ $stats['busiest_month']['hours'] }}h)
                                </span>
                            @endif
                        </div>
                        <div class="month-chart">
                            @foreach($stats['monthly_breakdown'] as $m)
                                <div class="month-col" title="{{ $m['full_label'] }}: {{ $m['hours'] }} jam">
                                    <div class="month-bar-track">
                                        <div class="month-bar {{ $m['is_peak'] ? 'is-peak' : ($m['hours'] > 0 ? 'has-val' : '') }}"
                                            style="height: {{ $m['percent'] }}%;"></div>
                                    </div>
                                    <span class="month-label {{ $m['is_peak'] ? 'is-peak' : '' }}">{{ $m['label'] }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>
            </div>

            <!-- SLIDE 3: PATIENTS IMPACT -->
            @if($stats['total_patients'] > 0)
                <div class="swiper-slide" data-slide="patients">
                    <div class="gradient-bg">
                        <div class="aura-orb" style="width: 440px; height: 440px; top: 10%; left: 50%; transform: translateX(-50%); background: #e11d48; opacity: 0.34;"></div>
                        <div class="aura-orb slow" style="width: 340px; height: 340px; bottom: -10%; right: -10%; background: #ec4899; opacity: 0.28;"></div>
                    </div>

                    <div class="slide-content text-center">
                        <div class="glass-card-strong icon-box-lg animate-float-gentle motion" data-delay="140">
                            <span>🫀</span>
                        </div>

                        <p class="eyebrow eyebrow-rose font-mono-num motion" data-delay="280">
                            Jiwa Yang Kamu Bantu
                        </p>

                        <div class="patients-num font-mono-num text-grad-rose motion" data-delay="440" id="patientsNumber">
                            {{ number_format($stats['total_patients']) }}
                        </div>

                        <p class="patients-sub motion" data-delay="560">
                            pasien tertangani sepanjang {{ $stats['period_label'] }}
                        </p>

                        @if($stats['most_common_form_type'])
                            <div class="glass-card top-case-pill motion" data-delay="700">
                                <div class="top-case-icon">🩺</div>
                                <div class="text-left">
                                    <div class="top-case-kicker">Kasus Paling Sering</div>
                                    <div class="top-case-val">
                                        {{ $stats['most_common_form_type']['formatted'] }}
                                        <span class="font-mono-num" style="font-size: 12px; opacity: 0.55; font-weight: 400; margin-left: 4px;">({{ $stats['most_common_form_type']['count'] }}x)</span>
                                    </div>
                                </div>
                            </div>
                        @endif
                    </div>
                </div>
            @endif

            <!-- SLIDE 4: PEAK MOMENTS -->
            <div class="swiper-slide" data-slide="timeline">
                <div class="gradient-bg">
                    <div class="aura-orb" style="width: 400px; height: 400px; right: -14%; top: -10%; background: #7c3aed; opacity: 0.38;"></div>
                    <div class="aura-orb slow" style="width: 360px; height: 360px; left: -12%; bottom: -8%; background: #2563eb; opacity: 0.32;"></div>
                </div>

                <div class="slide-content">
                    <div class="section-header motion" data-delay="120">
                        <p class="eyebrow eyebrow-violet font-mono-num">Pola Shift Terbaikmu</p>
                        <h2 class="section-title text-grad-violet">Momen Puncak</h2>
                    </div>

                    <div class="peak-stack">
                        @if($stats['busiest_month'])
                            <div class="glass-card-strong peak-card amber motion" data-delay="260">
                                <div class="peak-icon amber">📆</div>
                                <div class="peak-info">
                                    <div class="peak-kicker amber">Bulan Tersibuk</div>
                                    <div class="peak-main">{{ $stats['busiest_month']['name'] }}</div>
                                </div>
                                <div class="peak-metric font-mono-num">
                                    <div class="peak-metric-val amber">{{ number_format($stats['busiest_month']['hours'], 1) }}h</div>
                                    <div class="peak-metric-sub">total</div>
                                </div>
                            </div>
                        @endif

                        @if($stats['most_active_day'])
                            <div class="glass-card peak-card pink motion" data-delay="420">
                                <div class="peak-icon pink">🚀</div>
                                <div class="peak-info">
                                    <div class="peak-kicker pink">Hari Favorit</div>
                                    <div class="peak-main">{{ $stats['most_active_day']['name'] }}</div>
                                </div>
                                <div class="peak-metric font-mono-num">
                                    <div class="peak-metric-val pink">{{ $stats['most_active_day']['count'] }}x</div>
                                    <div class="peak-metric-sub">shift</div>
                                </div>
                            </div>
                        @endif

                        @if($stats['most_active_hour'])
                            <div class="glass-card peak-card sky motion" data-delay="580">
                                <div class="peak-icon sky">🕒</div>
                                <div class="peak-info">
                                    <div class="peak-kicker sky">Jam Mulai Favorit</div>
                                    <div class="peak-main font-mono-num">
                                        {{ $stats['most_active_hour']['formatted'] }}
                                        <span style="font-size: 13px; font-weight: 400; opacity: 0.55;">WIB</span>
                                    </div>
                                </div>
                                <div class="peak-metric font-mono-num">
                                    <div class="peak-metric-val sky">{{ $stats['most_active_hour']['count'] }}x</div>
                                    <div class="peak-metric-sub">clock-in</div>
                                </div>
                            </div>
                        @endif

                        @if(!$stats['busiest_month'] && !$stats['most_active_day'] && !$stats['most_active_hour'])
                            <div class="glass-card text-center motion" style="padding: 28px; border-radius: 20px; color: rgba(255,255,255,0.55); font-size: 14px;" data-delay="300">
                                Belum ada catatan shift untuk dianalisis pada periode {{ $stats['period_label'] }}.
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- SLIDE 5: SALARY -->
            @if($stats['total_salary'] > 0)
                <div class="swiper-slide" data-slide="salary">
                    <div class="gradient-bg">
                        <div class="aura-orb" style="width: 460px; height: 460px; bottom: -18%; left: 50%; transform: translateX(-50%); background: #059669; opacity: 0.36;"></div>
                        <div class="aura-orb slow" style="width: 340px; height: 340px; top: -12%; right: -10%; background: #14b8a6; opacity: 0.28;"></div>
                    </div>

                    <div class="slide-content text-center">
                        <div class="glass-card-strong icon-box-md animate-float-gentle motion" data-delay="140">
                            <span>💸</span>
                        </div>

                        <p class="eyebrow eyebrow-emerald font-mono-num motion" data-delay="280" style="margin-bottom: 14px;">
                            Total Pendapatan • {{ $stats['period_badge'] }}
                        </p>

                        <div class="glass-card-strong salary-card motion" data-delay="440" onclick="triggerMoneyRain()">
                            <div class="salary-num font-mono-num text-grad-emerald" id="salaryNumber"
                                data-target="{{ (int) $stats['total_salary'] }}">
                                Rp {{ number_format($stats['total_salary'], 0, ',', '.') }}
                            </div>
                            <p class="salary-period">{{ $stats['period_label'] }}</p>
                        </div>

                        <button type="button" onclick="triggerMoneyRain()" class="glass-pill tap-celebrate-btn motion"
                            data-delay="620">
                            <span>✨</span>
                            <span>Tap untuk rayakan hasil kerja kerasmu</span>
                        </button>
                    </div>
                </div>
            @endif

            <!-- SLIDE 6: PERSONA & BADGES -->
            <div class="swiper-slide" data-slide="badge">
                <div class="gradient-bg">
                    <div class="aura-orb" style="width: 440px; height: 440px; top: 15%; left: 50%; transform: translateX(-50%); background: #d97706; opacity: 0.28;"></div>
                    <div class="aura-orb slow" style="width: 320px; height: 320px; bottom: -10%; left: -8%; background: #f59e0b; opacity: 0.22;"></div>
                </div>

                <div class="slide-content text-center">
                    <p class="eyebrow eyebrow-gold font-mono-num motion" data-delay="120" style="margin-bottom: 20px;">
                        Persona Medis Kamu
                    </p>

                    <div class="badge-medallion motion" data-delay="260">
                        <div class="badge-ring-outer"></div>
                        <div class="badge-ring-inner"></div>
                        <div class="badge-glow-bg"></div>
                        <div class="badge-emoji" onclick="triggerMiniConfetti()">
                            {{ $stats['badge']['primary']['icon'] }}
                        </div>
                    </div>

                    <h2 class="badge-title text-grad-gold motion" data-delay="420">
                        {{ $stats['badge']['primary']['title'] }}
                    </h2>

                    <div class="glass-card badge-desc motion" data-delay="560">
                        {{ $stats['badge']['primary']['description'] }}
                    </div>

                    @if(count($stats['badge']['all']) > 1)
                        <div class="ach-section motion" data-delay="720">
                            <p class="ach-heading">Achievement Unlocked</p>
                            <div class="ach-list">
                                @foreach($stats['badge']['all'] as $index => $badge)
                                    @if($index > 0)
                                        <div class="glass-pill ach-pill">
                                            <span>{{ $badge['icon'] }}</span>
                                            <span>{{ $badge['title'] }}</span>
                                        </div>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                    @endif
                </div>
            </div>

            <!-- SLIDE 7: OUTRO -->
            <div class="swiper-slide" data-slide="outro">
                <div class="gradient-bg">
                    <div class="aura-orb" style="width: 440px; height: 440px; top: -14%; left: -12%; background: #4f46e5; opacity: 0.4;"></div>
                    <div class="aura-orb slow" style="width: 420px; height: 420px; bottom: -16%; right: -12%; background: #db2777; opacity: 0.34;"></div>
                    <div class="aura-orb" style="width: 300px; height: 300px; top: 38%; left: 45%; background: #0284c7; opacity: 0.25;"></div>
                </div>

                <div class="slide-content outro-scroll-box text-center">
                    <h2 class="outro-title text-grad-hero motion" data-delay="120">Terima Kasih</h2>

                    <!-- Quote Card -->
                    <div class="glass-card-strong quote-card motion" data-delay="260">
                        <div class="quote-accent"></div>
                        <p class="quote-text">"{{ $quote['text'] }}"</p>
                        @if($quote['author'])
                            <p class="quote-author">— {{ $quote['author'] }}</p>
                        @endif
                    </div>

                    <!-- Developer Message (Tepe Zhavarez) -->
                    <div class="glass-card msg-card motion" data-delay="400">
                        <div class="msg-head">
                            <div class="msg-avatar cyan">💻</div>
                            <div>
                                <div class="msg-from cyan">From the Developer</div>
                                <div class="msg-sub">With ❤️</div>
                            </div>
                        </div>
                        <p class="msg-body">
                            Salam hangat dari developer yang jarang di rumah sakit ini 😄
                        </p>
                        <p class="msg-sign cyan font-mono-num">— Tepe Zhavarez</p>
                    </div>

                    <!-- AFFDigital Message -->
                    <div class="glass-card msg-card amber-border motion" data-delay="540">
                        <div class="msg-head">
                            <div class="msg-avatar amber">✨</div>
                            <div>
                                <div class="msg-from amber">From AFFDigital</div>
                                <div class="msg-sub">Apresiasi & Semangat!</div>
                            </div>
                        </div>
                        <p class="msg-body">
                            Terima kasih atas dedikasi dan kerja keras seluruh tim medis sepanjang tahun ini. Tetap semangat melayani, jaga kekompakan, dan terus berkarya bersama! 🚀
                        </p>
                        <p class="msg-sign amber font-mono-num">— AFFDigital</p>
                    </div>

                    <button onclick="closeWrapped()" class="cta-btn motion" data-delay="680">
                        <span>Mulai Lembaran Baru</span>
                        <span>🚀</span>
                    </button>

                    <div class="outro-footer font-mono-num motion" data-delay="800">
                        MedicIME Wrapped • {{ $stats['period_label'] }} • Medical Center IME
                    </div>
                </div>
            </div>

        </div>
    </div>

    <!-- Swiper JS (Local) -->
    <script src="{{ asset('assets/wrapped/swiper-bundle.min.js') }}"></script>
    <script>
        // --- AMBIENT FLOATING PARTICLES ---
        function createFloatingParticles() {
            const container = document.getElementById('particlesContainer');
            if (!container || window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
            const glyphs = ['✨', '🩺', '💫', '⭐', '❤️', '🏥'];

            setInterval(() => {
                const particle = document.createElement('div');
                particle.className = 'ambient-particle';
                particle.textContent = glyphs[Math.floor(Math.random() * glyphs.length)];
                particle.style.left = (Math.random() * 94 + 3) + '%';
                particle.style.animationDuration = (Math.random() * 7 + 9) + 's';
                container.appendChild(particle);

                setTimeout(() => particle.remove(), 16500);
            }, 2200);
        }

        // --- PROGRESS BARS & SIDE DOTS ---
        let slideCount = 0;

        function initNavigationUI(count, swiperInstance) {
            slideCount = count;

            const barsContainer = document.getElementById('storyBars');
            const dotsContainer = document.getElementById('sideDots');
            let barsHtml = '';
            let dotsHtml = '';

            for (let i = 0; i < count; i++) {
                barsHtml += `<div class="bar-track" data-goto="${i}"><div class="bar-fill" id="bar-${i}"></div></div>`;
                dotsHtml += `<button type="button" class="side-dot ${i === 0 ? 'active' : ''}" data-goto="${i}" aria-label="Slide ${i + 1}"></button>`;
            }

            barsContainer.innerHTML = barsHtml;
            dotsContainer.innerHTML = dotsHtml;

            barsContainer.querySelectorAll('[data-goto]').forEach(el => {
                el.addEventListener('click', () => swiperInstance.slideTo(parseInt(el.dataset.goto, 10)));
            });
            dotsContainer.querySelectorAll('[data-goto]').forEach(el => {
                el.addEventListener('click', () => swiperInstance.slideTo(parseInt(el.dataset.goto, 10)));
            });

            updateNavigationUI(0);
        }

        function updateNavigationUI(index) {
            for (let i = 0; i < slideCount; i++) {
                const bar = document.getElementById(`bar-${i}`);
                if (!bar) continue;
                if (i < index) {
                    bar.style.width = '100%';
                } else if (i === index) {
                    bar.style.width = '0%';
                    setTimeout(() => { bar.style.width = '100%'; }, 40);
                } else {
                    bar.style.width = '0%';
                }
            }

            document.querySelectorAll('#sideDots .side-dot').forEach((dot, i) => {
                dot.classList.toggle('active', i === index);
            });
        }

        // --- MOTION TIMELINE ---
        function playSlideTimeline(slide) {
            if (!slide) return;
            slide.querySelectorAll('[data-delay]').forEach(el => {
                el.classList.remove('show');
                setTimeout(() => {
                    el.classList.add('show');
                }, parseInt(el.dataset.delay, 10) || 0);
            });
        }

        // --- NUMBER COUNT-UP ---
        function animateNumber(el, end, options = {}) {
            if (!el || isNaN(end)) return;
            const duration = options.duration || 850;
            const prefix = options.prefix || '';
            const suffixHtml = options.suffixHtml || '';
            const decimals = options.decimals || 0;
            const startTime = performance.now();

            function tick(now) {
                const progress = Math.min((now - startTime) / duration, 1);
                const eased = 1 - Math.pow(1 - progress, 3);
                const current = end * eased;
                const formatted = decimals > 0
                    ? current.toLocaleString('id-ID', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })
                    : Math.floor(current).toLocaleString('id-ID');
                el.innerHTML = `${prefix}${formatted}${suffixHtml}`;
                if (progress < 1) {
                    requestAnimationFrame(tick);
                } else {
                    const finalFormatted = decimals > 0
                        ? end.toLocaleString('id-ID', { minimumFractionDigits: decimals, maximumFractionDigits: decimals })
                        : Math.round(end).toLocaleString('id-ID');
                    el.innerHTML = `${prefix}${finalFormatted}${suffixHtml}`;
                }
            }
            requestAnimationFrame(tick);
        }

        // --- SOUND EFFECTS ---
        let audioContext = null;

        function getAudioContext() {
            if (!audioContext) {
                audioContext = new (window.AudioContext || window.webkitAudioContext)();
            }
            return audioContext;
        }

        function playConfettiSound() {
            try {
                const ctx = getAudioContext();
                const osc = ctx.createOscillator();
                const gain = ctx.createGain();
                osc.connect(gain);
                gain.connect(ctx.destination);
                osc.frequency.setValueAtTime(800, ctx.currentTime);
                osc.frequency.exponentialRampToValueAtTime(1200, ctx.currentTime + 0.05);
                osc.frequency.exponentialRampToValueAtTime(400, ctx.currentTime + 0.15);
                osc.type = 'sine';
                gain.gain.setValueAtTime(0.22, ctx.currentTime);
                gain.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.15);
                osc.start(ctx.currentTime);
                osc.stop(ctx.currentTime + 0.15);
            } catch (e) {}
        }

        function playMoneySound() {
            try {
                const ctx = getAudioContext();
                const osc1 = ctx.createOscillator();
                const gain1 = ctx.createGain();
                osc1.connect(gain1);
                gain1.connect(ctx.destination);
                osc1.frequency.setValueAtTime(1200, ctx.currentTime);
                osc1.frequency.exponentialRampToValueAtTime(800, ctx.currentTime + 0.05);
                osc1.type = 'square';
                gain1.gain.setValueAtTime(0.12, ctx.currentTime);
                gain1.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.05);
                osc1.start(ctx.currentTime);
                osc1.stop(ctx.currentTime + 0.05);

                const osc2 = ctx.createOscillator();
                const gain2 = ctx.createGain();
                osc2.connect(gain2);
                gain2.connect(ctx.destination);
                osc2.frequency.setValueAtTime(1600, ctx.currentTime + 0.06);
                osc2.type = 'sine';
                gain2.gain.setValueAtTime(0.18, ctx.currentTime + 0.06);
                gain2.gain.exponentialRampToValueAtTime(0.01, ctx.currentTime + 0.28);
                osc2.start(ctx.currentTime + 0.06);
                osc2.stop(ctx.currentTime + 0.28);
            } catch (e) {}
        }

        function triggerMiniConfetti() {
            playConfettiSound();
            confetti({
                particleCount: 45,
                spread: 68,
                origin: { y: 0.62 },
                colors: ['#38bdf8', '#c084fc', '#f472b6', '#fbbf24', '#34d399', '#ffffff'],
                disableForReducedMotion: true
            });
        }

        function triggerMoneyRain() {
            playMoneySound();
            const container = document.getElementById('moneyContainer');
            if (!container) return;
            const emojis = ['💸', '💵', '💎', '💰'];

            if (!document.getElementById('animStyles')) {
                const style = document.createElement('style');
                style.id = 'animStyles';
                style.innerHTML = `@keyframes fall { to { transform: translateY(120vh) rotate(360deg); } }`;
                document.head.appendChild(style);
            }

            for (let i = 0; i < 18; i++) {
                const el = document.createElement('div');
                el.innerText = emojis[Math.floor(Math.random() * emojis.length)];
                el.style.position = 'absolute';
                el.style.left = Math.random() * 100 + '%';
                el.style.top = '-48px';
                el.style.fontSize = (Math.random() * 18 + 22) + 'px';
                el.style.animation = `fall ${Math.random() * 2 + 1.8}s linear forwards`;
                el.style.zIndex = '100';
                container.appendChild(el);
                setTimeout(() => el.remove(), 4200);
            }
        }

        function launchFireworks() {
            const duration = 2600;
            const animationEnd = Date.now() + duration;
            const defaults = { startVelocity: 28, spread: 360, ticks: 55, zIndex: 0, disableForReducedMotion: true };
            const randomInRange = (min, max) => Math.random() * (max - min) + min;

            const interval = setInterval(() => {
                const timeLeft = animationEnd - Date.now();
                if (timeLeft <= 0) return clearInterval(interval);
                const particleCount = 42 * (timeLeft / duration);
                confetti(Object.assign({}, defaults, { particleCount, origin: { x: randomInRange(0.15, 0.35), y: Math.random() - 0.15 } }));
                confetti(Object.assign({}, defaults, { particleCount, origin: { x: randomInRange(0.65, 0.85), y: Math.random() - 0.15 } }));
            }, 260);
        }

        function handleEffects(slide) {
            if (!slide) return;
            const type = slide.getAttribute('data-slide');
            const moneyContainer = document.getElementById('moneyContainer');
            if (moneyContainer) moneyContainer.innerHTML = '';

            if (type === 'hours') {
                const hoursEl = document.getElementById('hoursNumber');
                if (hoursEl) {
                    const target = parseFloat(hoursEl.dataset.target || '0');
                    const decimals = target !== Math.floor(target) ? 1 : 0;
                    setTimeout(() => {
                        animateNumber(hoursEl, target, {
                            decimals,
                            suffixHtml: '<span class="hero-stat-unit">jam</span>'
                        });
                    }, 300);
                }
            }

            if (type === 'patients') {
                triggerMiniConfetti();
                const patientsEl = document.getElementById('patientsNumber');
                if (patientsEl) {
                    const target = parseInt(patientsEl.innerText.replace(/\D/g, ''), 10) || 0;
                    setTimeout(() => animateNumber(patientsEl, target), 420);
                }
            }

            if (type === 'salary') {
                const salaryEl = document.getElementById('salaryNumber');
                if (salaryEl) {
                    const target = parseInt(salaryEl.dataset.target || '0', 10) || 0;
                    setTimeout(() => animateNumber(salaryEl, target, { prefix: 'Rp ' }), 420);
                }
                setTimeout(triggerMoneyRain, 450);
            }

            if (type === 'badge') {
                setTimeout(() => {
                    playConfettiSound();
                    confetti({
                        particleCount: 150,
                        spread: 110,
                        origin: { y: 0.58 },
                        colors: ['#facc15', '#fde68a', '#fb923c', '#38bdf8', '#ffffff'],
                        disableForReducedMotion: true
                    });
                }, 380);
            }

            if (type === 'outro') {
                launchFireworks();
            }
        }

        // --- MUSIC CONTROL ---
        function toggleMusic() {
            const bgMusic = document.getElementById('bgMusic');
            const soundOnIcon = document.getElementById('soundOnIcon');
            const soundOffIcon = document.getElementById('soundOffIcon');
            if (!bgMusic) return;

            if (bgMusic.muted) {
                bgMusic.muted = false;
                if (bgMusic.paused) bgMusic.play().catch(() => {});
                soundOnIcon.classList.remove('hidden');
                soundOffIcon.classList.add('hidden');
            } else {
                bgMusic.muted = true;
                soundOnIcon.classList.add('hidden');
                soundOffIcon.classList.remove('hidden');
            }
        }

        function unmuteMusicOnInteract() {
            const bgMusic = document.getElementById('bgMusic');
            if (!bgMusic || !bgMusic.muted) return;
            bgMusic.muted = false;
            if (bgMusic.paused) bgMusic.play().catch(() => {});

            bgMusic.volume = 0;
            const targetVolume = 0.3;
            const steps = 40;
            let currentStep = 0;
            const fadeInterval = setInterval(() => {
                currentStep++;
                bgMusic.volume = Math.min((targetVolume / steps) * currentStep, targetVolume);
                if (currentStep >= steps) {
                    bgMusic.volume = targetVolume;
                    clearInterval(fadeInterval);
                }
            }, 35);
        }

        // --- CLOSE / DISMISS ---
        function closeWrapped() {
            const bgMusic = document.getElementById('bgMusic');
            if (bgMusic) {
                const fadeOut = setInterval(() => {
                    if (bgMusic.volume > 0.05) {
                        bgMusic.volume -= 0.05;
                    } else {
                        bgMusic.pause();
                        clearInterval(fadeOut);
                    }
                }, 40);
            }

            const wrapper = document.querySelector('.swiper');
            wrapper.style.transition = 'all 0.5s cubic-bezier(0.16, 1, 0.3, 1)';
            wrapper.style.opacity = '0';
            wrapper.style.transform = 'scale(0.95) translateY(16px)';
            document.getElementById('storyBars').style.opacity = '0';
            document.getElementById('sideDots').style.opacity = '0';

            setTimeout(() => {
                fetch('{{ route("wrapped.dismiss") }}', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: JSON.stringify({ year: {{ $year }} })
                }).finally(() => {
                    sessionStorage.setItem('wrapped_{{ $year }}_seen', 'true');
                    window.location.href = '{{ route("staff.dashboard") }}';
                });
            }, 420);
        }

        function recordView() {
            if (sessionStorage.getItem('wrapped_recorded')) return;
            fetch('{{ route("wrapped.record") }}', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json', 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                body: JSON.stringify({ year: {{ $year }} })
            }).then(() => sessionStorage.setItem('wrapped_recorded', 'true')).catch(() => {});
        }

        // --- SETUP VERTICAL SWIPER (SCROLL + SWIPE + KEYBOARD) ---
        const swiper = new Swiper('.mySwiper', {
            direction: 'vertical',
            effect: 'slide',
            speed: 680,
            pagination: false,
            mousewheel: {
                enabled: true,
                forceToAxis: true,
                sensitivity: 1,
                releaseOnEdges: false,
                thresholdDelta: 20,
                thresholdTime: 400,
            },
            keyboard: {
                enabled: true,
                onlyInViewport: true,
            },
            on: {
                init: function () {
                    initNavigationUI(this.slides.length, this);
                    playSlideTimeline(this.slides[0]);
                    recordView();
                    createFloatingParticles();

                    const bgMusic = document.getElementById('bgMusic');
                    if (bgMusic) {
                        bgMusic.volume = 0.3;
                        bgMusic.play().catch(() => {});
                    }
                },
                slideChange: function () {
                    updateNavigationUI(this.activeIndex);
                    playSlideTimeline(this.slides[this.activeIndex]);
                    handleEffects(this.slides[this.activeIndex]);
                    if (navigator.vibrate) navigator.vibrate(10);
                    if (this.activeIndex > 0) {
                        unmuteMusicOnInteract();
                    }
                },
                progress: function () {
                    this.slides.forEach(slide => {
                        const bg = slide.querySelector('.gradient-bg');
                        if (!bg) return;
                        bg.style.transform = `translateY(${slide.progress * 50}px)`;
                    });
                }
            }
        });
    </script>
</body>

</html>
