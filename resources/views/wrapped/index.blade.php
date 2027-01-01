<!DOCTYPE html>
<html lang="id" class="dark">

<head>
    <meta charset="UTF-8">
    <meta name="viewport"
        content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no, viewport-fit=cover">
    <meta name="theme-color" content="#05070d">
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">
    <title>MedicIME Wrapped — {{ $user->name }}</title>

    <!-- Tailwind CSS (Local Build) -->
    <link rel="stylesheet" href="{{ asset('assets/wrapped/tailwind.min.css') }}">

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
            --surface-glass: rgba(15, 23, 42, 0.42);
            --border-glass: rgba(255, 255, 255, 0.11);
            --border-specular: rgba(255, 255, 255, 0.22);
        }

        * {
            box-sizing: border-box;
        }

        html,
        body {
            height: 100vh;
            height: 100dvh;
            margin: 0;
            padding: 0;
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
            opacity: 0.48;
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
            background: rgba(255, 255, 255, 0.06);
            backdrop-filter: blur(16px);
            -webkit-backdrop-filter: blur(16px);
            border: 1px solid rgba(255, 255, 255, 0.14);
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

        /* --- TOP STORY PROGRESS BARS --- */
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
        }

        .side-dot {
            width: 8px;
            height: 8px;
            border-radius: 999px;
            background: rgba(255, 255, 255, 0.22);
            border: 1px solid rgba(255, 255, 255, 0.12);
            cursor: pointer;
            padding: 0;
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

        @media (max-width: 640px) {
            .side-dots {
                right: 10px;
                gap: 8px;
            }
            .side-dot {
                width: 6px;
                height: 6px;
            }
            .side-dot.active {
                height: 20px;
            }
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
            padding: calc(env(safe-area-inset-top, 12px) + 56px) 24px calc(env(safe-area-inset-bottom, 12px) + 28px);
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
            max-width: 520px;
        }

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

        /* --- AVATAR RING --- */
        .avatar-wrap {
            position: relative;
            width: 132px;
            height: 132px;
            margin: 0 auto 1.5rem;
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
        }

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

        @keyframes scrollCue {
            0%, 100% { transform: translateY(0); opacity: 0.45; }
            50% { transform: translateY(6px); opacity: 1; }
        }

        .scroll-cue-arrow {
            animation: scrollCue 1.8s ease-in-out infinite;
        }

        /* --- 12-MONTH BAR CHART --- */
        .month-chart {
            display: grid;
            grid-template-columns: repeat(12, minmax(0, 1fr));
            gap: 6px;
            align-items: end;
            height: 88px;
            padding-top: 8px;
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
            background: rgba(255, 255, 255, 0.16);
            transition: height 0.85s cubic-bezier(0.16, 1, 0.3, 1), background 0.3s ease;
        }

        .month-bar.has-val {
            background: linear-gradient(180deg, rgba(251, 146, 60, 0.92) 0%, rgba(234, 88, 12, 0.45) 100%);
        }

        .month-bar.is-peak {
            background: linear-gradient(180deg, #fef08a 0%, #fb923c 55%, #ea580c 100%);
            box-shadow: 0 0 18px rgba(251, 146, 60, 0.55);
        }

        .month-label {
            font-size: 9px;
            font-weight: 600;
            letter-spacing: 0.02em;
            color: rgba(255, 255, 255, 0.42);
            text-transform: uppercase;
        }

        .month-label.is-peak {
            color: #fde68a;
        }

        /* --- FLOATING AMBIENT PARTICLES --- */
        .ambient-particle {
            position: absolute;
            bottom: -36px;
            font-size: 16px;
            opacity: 0;
            pointer-events: none;
            animation: riseUp linear forwards;
        }

        @keyframes riseUp {
            0% { transform: translateY(0) scale(0.8); opacity: 0; }
            15% { opacity: 0.28; }
            85% { opacity: 0.18; }
            100% { transform: translateY(-110vh) scale(1.1); opacity: 0; }
        }

        /* --- OUTRO COMPACT FIT ON SHORT SCREENS --- */
        .outro-scroll-box {
            max-height: calc(100dvh - 110px);
            overflow-y: auto;
            scrollbar-width: none;
            padding-right: 2px;
        }

        .outro-scroll-box::-webkit-scrollbar {
            display: none;
        }

        /* --- REDUCED MOTION --- */
        @media (prefers-reduced-motion: reduce) {
            .aura-orb,
            .avatar-ring,
            .animate-float-gentle,
            .scroll-cue-arrow {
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
    <div id="particlesContainer" class="fixed inset-0 pointer-events-none z-[2] overflow-hidden"></div>
    <div id="moneyContainer" class="fixed inset-0 pointer-events-none z-[60]"></div>

    <!-- Top Story Progress Bars -->
    <div class="story-bars" id="storyBars" aria-label="Progress slide"></div>

    <!-- Right Vertical Dot Navigation -->
    <div class="side-dots" id="sideDots" aria-label="Navigasi slide"></div>

    <!-- Top-Left Brand Watermark -->
    <div class="fixed top-[calc(env(safe-area-inset-top,12px)+26px)] left-4 z-[70] flex items-center gap-2">
        <div class="glass-pill rounded-xl px-2.5 py-1.5 flex items-center gap-2">
            <img src="{{ asset('images/logoime.webp') }}" alt="IME" class="h-6 w-auto object-contain">
            <span class="text-white/25 text-[10px]">×</span>
            <img src="{{ asset('images/motionlife-logo.png') }}" alt="Motion Life" class="h-5 w-auto object-contain">
        </div>
    </div>

    <!-- Top-Right Action Controls -->
    <div class="fixed top-[calc(env(safe-area-inset-top,12px)+26px)] right-4 z-[70] flex items-center gap-2">
        <button onclick="toggleMusic()" id="musicToggle" title="Suara Musik"
            class="w-10 h-10 rounded-full glass-pill flex items-center justify-center text-white/75 hover:bg-white/15 hover:text-white transition active:scale-90">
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
        <button onclick="closeWrapped()" title="Tutup Wrapped"
            class="w-10 h-10 rounded-full glass-pill flex items-center justify-center text-white/75 hover:bg-white/15 hover:text-white transition active:scale-90">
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
                    <div class="inline-flex items-center gap-2 px-4 py-1.5 rounded-full glass-pill text-[11px] font-semibold tracking-[0.18em] uppercase text-sky-200 mb-6 motion"
                        data-delay="80">
                        <span class="w-2 h-2 rounded-full bg-emerald-400 animate-pulse"></span>
                        <span>MedicIME Wrapped</span>
                        <span class="text-white/30">•</span>
                        <span class="text-white/80">{{ $stats['period_badge'] }}</span>
                    </div>

                    <div class="avatar-wrap motion" data-delay="180">
                        <div class="avatar-ring"></div>
                        @if($user->profile_image)
                            <img src="{{ $user->profile_image_url }}" alt="{{ $user->name }}" class="avatar-img"
                                onerror="this.onerror=null; this.parentElement.innerHTML='<div class=\'avatar-ring\'></div><div class=\'avatar-img flex items-center justify-center text-5xl font-bold bg-gradient-to-br from-sky-500 to-indigo-600\'>{{ strtoupper(substr($user->name, 0, 1)) }}</div>';">
                        @else
                            <div
                                class="avatar-img flex items-center justify-center text-5xl font-bold bg-gradient-to-br from-sky-500 to-indigo-600">
                                {{ strtoupper(substr($user->name, 0, 1)) }}
                            </div>
                        @endif
                    </div>

                    <p class="text-base md:text-lg font-medium text-white/60 tracking-wide mb-1 motion" data-delay="280">
                        Halo,
                    </p>
                    <h1 class="text-4xl sm:text-5xl md:text-6xl font-extrabold tracking-tight leading-tight text-grad-hero mb-4 motion"
                        data-delay="380">
                        {{ $user->name }}
                    </h1>

                    <p class="text-sm sm:text-base text-white/65 leading-relaxed max-w-sm mx-auto mb-5 motion"
                        data-delay="520">
                        Rangkuman perjalanan dan dedikasi medis kamu selama 1 tahun penuh ke belakang.
                    </p>

                    <div class="inline-flex items-center gap-2 px-3.5 py-1.5 rounded-xl bg-white/5 border border-white/10 text-xs font-mono-num text-white/75 motion"
                        data-delay="640">
                        <span>📅</span>
                        <span>{{ $stats['period_label'] }}</span>
                    </div>
                </div>

                <!-- Bottom Scroll Cue -->
                <div class="absolute bottom-6 left-0 w-full flex flex-col items-center justify-center gap-1.5 z-10 motion"
                    data-delay="850">
                    <span class="text-[10px] uppercase tracking-[0.22em] text-white/50 font-semibold">Scroll ke bawah</span>
                    <div class="scroll-cue-arrow text-white/60">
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
                    <div class="text-center mb-5 motion" data-delay="120">
                        <p class="text-[11px] font-mono-num uppercase tracking-[0.24em] text-amber-300/80 mb-1">
                            {{ $stats['period_label'] }}
                        </p>
                        <h2 class="text-2xl sm:text-3xl font-extrabold tracking-tight text-white">Dedikasi Waktu</h2>
                    </div>

                    <!-- Hero Total Hours -->
                    <div class="glass-card-strong rounded-3xl p-6 sm:p-7 text-center mb-3.5 relative overflow-hidden motion"
                        data-delay="260">
                        <div class="text-[11px] font-mono-num text-amber-300 uppercase tracking-[0.22em] mb-2">
                            Total Jam Praktik (1 Tahun)
                        </div>
                        <div class="font-mono-num text-6xl sm:text-7xl font-extrabold tracking-tight text-grad-amber leading-none"
                            id="hoursNumber" data-target="{{ $stats['total_hours'] }}">
                            {{ number_format($stats['total_hours'], $stats['total_hours'] == floor($stats['total_hours']) ? 0 : 1, ',', '.') }}<span class="text-2xl sm:text-3xl text-white/40 font-medium ml-1">jam</span>
                        </div>
                        @if($stats['total_hours'] == 0)
                            <p class="text-xs text-white/50 mt-3">Belum ada catatan kehadiran pada periode {{ $stats['period_label'] }}</p>
                        @endif
                    </div>

                    <!-- 3 Compact Stat Tiles -->
                    <div class="grid grid-cols-3 gap-2.5 mb-3.5 motion" data-delay="420">
                        <div class="glass-card rounded-2xl p-3.5 text-center">
                            <div class="text-xl sm:text-2xl font-bold font-mono-num text-white">
                                {{ number_format($stats['total_days_worked']) }}
                            </div>
                            <div class="text-[10px] uppercase tracking-wider text-white/50 font-semibold mt-1">
                                Hari Kerja
                            </div>
                        </div>
                        <div class="glass-card rounded-2xl p-3.5 text-center">
                            <div class="text-xl sm:text-2xl font-bold font-mono-num text-white">
                                {{ number_format($stats['total_sessions']) }}
                            </div>
                            <div class="text-[10px] uppercase tracking-wider text-white/50 font-semibold mt-1">
                                Total Sesi
                            </div>
                        </div>
                        <div class="glass-card rounded-2xl p-3.5 text-center">
                            <div class="text-xl sm:text-2xl font-bold font-mono-num text-amber-200">
                                {{ $stats['average_hours_per_day'] }}<span class="text-xs text-white/45 ml-0.5">h</span>
                            </div>
                            <div class="text-[10px] uppercase tracking-wider text-white/50 font-semibold mt-1">
                                Jam / Hari
                            </div>
                        </div>
                    </div>

                    <!-- 12-Month Rhythm Bar Chart -->
                    <div class="glass-card rounded-2xl p-4 motion" data-delay="580">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-[10px] uppercase tracking-[0.18em] text-white/55 font-semibold">
                                Ritme 12 Bulan Terakhir
                            </span>
                            @if($stats['busiest_month'])
                                <span class="text-[10px] font-mono-num text-amber-300">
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
                        <div class="inline-flex items-center justify-center w-24 h-24 rounded-3xl glass-card-strong mb-6 animate-float-gentle motion"
                            data-delay="140">
                            <span class="text-5xl">🫀</span>
                        </div>

                        <p class="text-xs font-mono-num text-rose-300 uppercase tracking-[0.28em] mb-3 motion"
                            data-delay="280">
                            Jiwa Yang Kamu Bantu
                        </p>

                        <div class="font-mono-num text-7xl sm:text-8xl leading-none font-extrabold text-grad-rose mb-3 motion"
                            data-delay="440" id="patientsNumber">
                            {{ number_format($stats['total_patients']) }}
                        </div>

                        <p class="text-sm text-white/60 mb-8 motion" data-delay="560">
                            pasien tertangani sepanjang {{ $stats['period_label'] }}
                        </p>

                        @if($stats['most_common_form_type'])
                            <div class="glass-card rounded-2xl py-3.5 px-5 inline-flex items-center gap-3.5 motion"
                                data-delay="700">
                                <div class="w-10 h-10 rounded-xl bg-rose-500/20 border border-rose-400/25 flex items-center justify-center text-lg">
                                    🩺
                                </div>
                                <div class="text-left">
                                    <div class="text-[10px] text-rose-200/70 uppercase tracking-[0.18em] font-bold">
                                        Kasus Paling Sering
                                    </div>
                                    <div class="text-sm font-bold text-white">
                                        {{ $stats['most_common_form_type']['formatted'] }}
                                        <span class="text-xs font-mono-num text-white/50 font-normal ml-1">({{ $stats['most_common_form_type']['count'] }}x)</span>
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
                    <div class="text-center mb-6 motion" data-delay="120">
                        <p class="text-[11px] font-mono-num uppercase tracking-[0.24em] text-violet-300/80 mb-1">
                            Pola Shift Terbaikmu
                        </p>
                        <h2 class="text-3xl font-extrabold text-grad-violet">Momen Puncak</h2>
                    </div>

                    <div class="space-y-3.5">
                        @if($stats['busiest_month'])
                            <div class="glass-card-strong p-5 rounded-2xl flex items-center gap-4 border-l-4 border-l-amber-400 motion"
                                data-delay="260">
                                <div class="w-12 h-12 rounded-2xl bg-amber-500/15 border border-amber-400/25 flex items-center justify-center text-2xl shrink-0">
                                    📆
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="text-[10px] font-bold text-amber-300 uppercase tracking-[0.2em]">
                                        Bulan Tersibuk
                                    </div>
                                    <div class="text-xl sm:text-2xl font-bold text-white truncate mt-0.5">
                                        {{ $stats['busiest_month']['name'] }}
                                    </div>
                                </div>
                                <div class="text-right font-mono-num shrink-0">
                                    <div class="text-lg font-bold text-amber-200">{{ number_format($stats['busiest_month']['hours'], 1) }}h</div>
                                    <div class="text-[10px] text-white/40 uppercase">total</div>
                                </div>
                            </div>
                        @endif

                        @if($stats['most_active_day'])
                            <div class="glass-card p-5 rounded-2xl flex items-center gap-4 border-l-4 border-l-pink-400 motion"
                                data-delay="420">
                                <div class="w-12 h-12 rounded-2xl bg-pink-500/15 border border-pink-400/25 flex items-center justify-center text-2xl shrink-0">
                                    🚀
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="text-[10px] font-bold text-pink-300 uppercase tracking-[0.2em]">
                                        Hari Favorit
                                    </div>
                                    <div class="text-xl sm:text-2xl font-bold text-white truncate mt-0.5">
                                        {{ $stats['most_active_day']['name'] }}
                                    </div>
                                </div>
                                <div class="text-right font-mono-num shrink-0">
                                    <div class="text-lg font-bold text-pink-200">{{ $stats['most_active_day']['count'] }}x</div>
                                    <div class="text-[10px] text-white/40 uppercase">shift</div>
                                </div>
                            </div>
                        @endif

                        @if($stats['most_active_hour'])
                            <div class="glass-card p-5 rounded-2xl flex items-center gap-4 border-l-4 border-l-sky-400 motion"
                                data-delay="580">
                                <div class="w-12 h-12 rounded-2xl bg-sky-500/15 border border-sky-400/25 flex items-center justify-center text-2xl shrink-0">
                                    🕒
                                </div>
                                <div class="flex-1 min-w-0">
                                    <div class="text-[10px] font-bold text-sky-300 uppercase tracking-[0.2em]">
                                        Jam Mulai Favorit
                                    </div>
                                    <div class="text-xl sm:text-2xl font-bold font-mono-num text-white mt-0.5">
                                        {{ $stats['most_active_hour']['formatted'] }} <span class="text-sm font-normal text-white/50">WIB</span>
                                    </div>
                                </div>
                                <div class="text-right font-mono-num shrink-0">
                                    <div class="text-lg font-bold text-sky-200">{{ $stats['most_active_hour']['count'] }}x</div>
                                    <div class="text-[10px] text-white/40 uppercase">clock-in</div>
                                </div>
                            </div>
                        @endif

                        @if(!$stats['busiest_month'] && !$stats['most_active_day'] && !$stats['most_active_hour'])
                            <div class="glass-card p-8 rounded-2xl text-center text-white/55 text-sm motion" data-delay="300">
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
                        <div class="inline-flex items-center justify-center w-20 h-20 rounded-3xl glass-card-strong mb-6 animate-float-gentle motion"
                            data-delay="140">
                            <span class="text-4xl">💸</span>
                        </div>

                        <p class="text-xs font-mono-num text-emerald-300 uppercase tracking-[0.26em] mb-2 motion"
                            data-delay="280">
                            Total Pendapatan • {{ $stats['period_badge'] }}
                        </p>

                        <div class="glass-card-strong rounded-3xl p-6 sm:p-8 cursor-pointer select-none transition transform hover:scale-[1.01] active:scale-[0.98] motion"
                            data-delay="440" onclick="triggerMoneyRain()">
                            <div class="font-mono-num text-3xl sm:text-5xl font-extrabold text-grad-emerald tracking-tight"
                                id="salaryNumber" data-target="{{ (int) $stats['total_salary'] }}">
                                Rp {{ number_format($stats['total_salary'], 0, ',', '.') }}
                            </div>
                            <p class="text-xs text-white/50 mt-3">{{ $stats['period_label'] }}</p>
                        </div>

                        <button type="button" onclick="triggerMoneyRain()"
                            class="inline-flex items-center gap-2 mt-5 px-4 py-2 rounded-full glass-pill text-xs text-emerald-200/85 hover:bg-white/10 transition motion"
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
                    <p class="text-[11px] font-mono-num text-amber-200/85 font-semibold tracking-[0.28em] uppercase mb-6 motion"
                        data-delay="120">
                        Persona Medis Kamu
                    </p>

                    <div class="relative w-52 h-52 mx-auto mb-6 flex items-center justify-center motion" data-delay="260">
                        <div class="absolute inset-0 rounded-full border border-dashed border-amber-400/35"
                            style="animation: spinSlow 24s linear infinite;"></div>
                        <div class="absolute inset-3.5 rounded-full border border-white/10"></div>
                        <div class="absolute inset-6 rounded-full bg-amber-500/15 blur-2xl"></div>
                        <div class="text-8xl relative z-10 drop-shadow-2xl transition transform hover:scale-110 duration-300 cursor-pointer"
                            onclick="triggerMiniConfetti()">
                            {{ $stats['badge']['primary']['icon'] }}
                        </div>
                    </div>

                    <h2 class="text-3xl sm:text-4xl font-extrabold text-grad-gold mb-3 leading-tight motion"
                        data-delay="420">
                        {{ $stats['badge']['primary']['title'] }}
                    </h2>

                    <div class="glass-card p-4 sm:p-5 rounded-2xl text-sm leading-relaxed text-white/80 max-w-sm mx-auto motion"
                        data-delay="560">
                        {{ $stats['badge']['primary']['description'] }}
                    </div>

                    @if(count($stats['badge']['all']) > 1)
                        <div class="mt-5 motion" data-delay="720">
                            <p class="text-[10px] text-white/45 uppercase tracking-[0.2em] font-semibold mb-2.5">
                                Achievement Unlocked
                            </p>
                            <div class="flex flex-wrap gap-2 justify-center">
                                @foreach($stats['badge']['all'] as $index => $badge)
                                    @if($index > 0)
                                        <div class="glass-pill px-3 py-1.5 rounded-full text-xs flex items-center gap-1.5 text-white/90">
                                            <span>{{ $badge['icon'] }}</span>
                                            <span class="font-medium">{{ $badge['title'] }}</span>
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
                    <h2 class="text-3xl sm:text-4xl font-extrabold text-grad-hero mb-4 motion" data-delay="120">
                        Terima Kasih
                    </h2>

                    <!-- Quote Card -->
                    <div class="glass-card-strong p-5 sm:p-6 rounded-2xl mb-3.5 relative overflow-hidden text-left motion"
                        data-delay="260">
                        <div class="absolute top-0 left-0 w-1 h-full bg-gradient-to-b from-sky-400 via-violet-500 to-pink-500"></div>
                        <p class="font-serif italic text-base sm:text-lg text-white/90 leading-relaxed pl-2">
                            "{{ $quote['text'] }}"
                        </p>
                        @if($quote['author'])
                            <p class="text-right text-xs text-white/50 mt-2.5">
                                — {{ $quote['author'] }}
                            </p>
                        @endif
                    </div>

                    <!-- Developer Message (Tepe Zhavarez) -->
                    <div class="glass-card p-4 sm:p-5 rounded-2xl mb-3 border border-white/10 motion" data-delay="400">
                        <div class="flex items-center gap-3 mb-2">
                            <div
                                class="w-9 h-9 rounded-full bg-gradient-to-br from-cyan-400 to-blue-500 flex items-center justify-center text-base shrink-0">
                                💻
                            </div>
                            <div class="text-left">
                                <div class="text-[11px] text-cyan-400 font-bold uppercase tracking-wider">From the Developer</div>
                                <div class="text-xs text-white/60">With ❤️</div>
                            </div>
                        </div>
                        <p class="text-sm text-white/80 leading-relaxed text-left">
                            Salam hangat dari developer yang jarang di rumah sakit ini 😄
                        </p>
                        <p class="text-right text-xs font-mono-num text-cyan-400/80 mt-2">
                            — Tepe Zhavarez
                        </p>
                    </div>

                    <!-- AFFDigital Message -->
                    <div class="glass-card p-4 sm:p-5 rounded-2xl mb-5 border border-yellow-500/20 motion" data-delay="540">
                        <div class="flex items-center gap-3 mb-2">
                            <div
                                class="w-9 h-9 rounded-full bg-gradient-to-br from-yellow-400 to-orange-500 flex items-center justify-center text-base shrink-0">
                                ✨
                            </div>
                            <div class="text-left">
                                <div class="text-[11px] text-yellow-400 font-bold uppercase tracking-wider">From AFFDigital</div>
                                <div class="text-xs text-white/60">Apresiasi & Semangat!</div>
                            </div>
                        </div>
                        <p class="text-sm text-white/80 leading-relaxed text-left">
                            Terima kasih atas dedikasi dan kerja keras seluruh tim medis sepanjang tahun ini. Tetap semangat melayani, jaga kekompakan, dan terus berkarya bersama! 🚀
                        </p>
                        <p class="text-right text-xs font-mono-num text-yellow-400/80 mt-2">
                            — AFFDigital
                        </p>
                    </div>

                    <button onclick="closeWrapped()"
                        class="w-full py-3.5 bg-white text-slate-950 font-bold rounded-full text-base shadow-[0_12px_36px_rgba(255,255,255,0.22)] hover:shadow-[0_16px_44px_rgba(255,255,255,0.34)] transition transform hover:scale-[1.01] active:scale-[0.98] flex items-center justify-center gap-2 motion"
                        data-delay="680">
                        <span>Mulai Lembaran Baru</span>
                        <span>🚀</span>
                    </button>

                    <div class="mt-4 text-white/35 text-[10px] font-mono-num motion" data-delay="800">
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
                            suffixHtml: '<span class="text-2xl sm:text-3xl text-white/40 font-medium ml-1">jam</span>'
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
