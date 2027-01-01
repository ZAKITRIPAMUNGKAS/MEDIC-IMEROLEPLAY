@extends('layouts.app')

@section('title', 'Log Uang Gaji (Administrator) - Portal Medis iMe Roleplay')

@section('content')
<div class="relative min-h-screen py-8 px-4 sm:px-6 lg:px-8">
    <div class="absolute inset-0 bg-gradient-to-br from-sky-900 via-sky-800 to-sky-700"></div>
    <div class="absolute inset-0 bg-black bg-opacity-20"></div>

    <div class="relative max-w-7xl w-full mx-auto text-white space-y-6">
        {{-- Flash Messages --}}
        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-500/20 border border-emerald-400/40 text-emerald-100 flex items-center gap-3 shadow-lg">
                <i class="fas fa-check-circle text-emerald-300 text-lg"></i>
                <span class="text-sm font-medium">{{ session('success') }}</span>
            </div>
        @endif
        @if(session('error'))
            <div class="p-4 rounded-xl bg-rose-500/20 border border-rose-400/40 text-rose-100 flex items-center gap-3 shadow-lg">
                <i class="fas fa-exclamation-circle text-rose-300 text-lg"></i>
                <span class="text-sm font-medium">{{ session('error') }}</span>
            </div>
        @endif
        @if($errors->any())
            <div class="p-4 rounded-xl bg-rose-500/20 border border-rose-400/40 text-rose-100 shadow-lg">
                <div class="font-semibold text-sm mb-1"><i class="fas fa-exclamation-triangle mr-1.5"></i>Terjadi kesalahan input:</div>
                <ul class="list-disc list-inside text-xs space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if(!$hasTables)
            <div class="glass-effect rounded-2xl p-6 border border-amber-400/40 bg-amber-500/10">
                <h2 class="text-lg font-bold text-amber-200 mb-1"><i class="fas fa-database mr-2"></i>Migrasi Database Belum Dijalankan</h2>
                <p class="text-sm text-amber-100/90">Tabel <code>salary_fund_allocations</code> dan <code>payroll_money_logs</code> belum tersedia. Jalankan <code>php artisan migrate</code> di server terlebih dahulu.</p>
            </div>
        @endif

        {{-- Header Section --}}
        <div class="glass-effect rounded-2xl elegant-shadow-lg p-5 sm:p-7">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-amber-500/20 border border-amber-400/30 text-amber-200 text-xs font-semibold mb-2">
                        <i class="fas fa-shield-alt"></i>
                        <span>Khusus Administrator</span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-bold text-white">Log Uang Gaji &amp; Pelacakan Dana</h1>
                    <p class="text-sky-200 text-sm sm:text-base mt-1">
                        Lacak pergerakan uang gaji mulai dari tanggal uang diberikan, dipakai untuk gaji periode tanggal berapa saja, siapa yang membayar, hingga sisa dananya.
                    </p>
                </div>
                <div class="flex flex-wrap items-center gap-2.5">
                    <button type="button" onclick="openFundModal()"
                        class="inline-flex items-center gap-2 px-4 py-2.5 bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-600 hover:to-teal-600 text-white rounded-xl font-semibold text-sm shadow-lg transition-all">
                        <i class="fas fa-hand-holding-usd"></i>
                        <span>Catat Dana / Mulai Gaji</span>
                    </button>
                    <a href="{{ route('admin.salary-logs.export', request()->query()) }}"
                        class="inline-flex items-center gap-2 px-4 py-2.5 bg-white/10 hover:bg-white/20 border border-white/20 text-white rounded-xl font-semibold text-sm transition-all">
                        <i class="fas fa-file-csv text-emerald-300"></i>
                        <span>Export CSV</span>
                    </a>
                    @if($unsyncedCount > 0)
                        <form method="POST" action="{{ route('admin.salary-logs.sync') }}" class="inline">
                            @csrf
                            <button type="submit"
                                class="inline-flex items-center gap-2 px-4 py-2.5 bg-amber-500/20 hover:bg-amber-500/30 border border-amber-400/40 text-amber-200 rounded-xl font-semibold text-sm transition-all"
                                title="Sinkronkan pembayaran gaji lama yang belum masuk tabel log">
                                <i class="fas fa-sync-alt"></i>
                                <span>Sinkronkan ({{ $unsyncedCount }})</span>
                            </button>
                        </form>
                    @endif
                    <a href="{{ route('admin.payroll.index') }}"
                        class="inline-flex items-center gap-2 px-4 py-2.5 bg-slate-800/70 hover:bg-slate-700/80 border border-white/15 text-sky-100 rounded-xl font-medium text-sm transition-all">
                        <i class="fas fa-arrow-left"></i>
                        <span>Daftar Gaji</span>
                    </a>
                </div>
            </div>
        </div>

        {{-- Section 1: Catatan Pemberian Dana / Sesi Uang Gaji --}}
        <div class="glass-effect rounded-2xl elegant-shadow-lg p-5 sm:p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-5">
                <div>
                    <h2 class="text-lg sm:text-xl font-bold text-white flex items-center gap-2">
                        <i class="fas fa-wallet text-emerald-300"></i>
                        <span>Sesi Pemberian Dana Gaji</span>
                        <span class="text-xs font-semibold px-2.5 py-0.5 rounded-full bg-white/10 text-sky-200">{{ $fundCards->count() }}</span>
                    </h2>
                    <p class="text-xs sm:text-sm text-sky-200/85 mt-0.5">
                        Contoh: Catat uang gaji yang diberikan tanggal 28 ke Aurelya — sistem otomatis melacak dipakai untuk gaji periode tanggal berapa saja.
                    </p>
                </div>
                <button type="button" onclick="openFundModal()"
                    class="self-start sm:self-auto inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-emerald-500/20 hover:bg-emerald-500/30 border border-emerald-400/30 text-emerald-200 text-xs font-semibold transition-all">
                    <i class="fas fa-plus"></i>
                    <span>Tambah Sesi Dana</span>
                </button>
            </div>

            @if($fundCards->isEmpty())
                <div class="rounded-xl border border-dashed border-white/20 bg-white/5 p-8 text-center">
                    <div class="w-12 h-12 mx-auto mb-3 rounded-2xl bg-emerald-500/20 text-emerald-300 flex items-center justify-center text-xl">
                        <i class="fas fa-hand-holding-usd"></i>
                    </div>
                    <h3 class="text-base font-semibold text-white">Belum ada catatan sesi pemberian dana gaji</h3>
                    <p class="text-xs sm:text-sm text-sky-200/80 max-w-xl mx-auto mt-1">
                        Klik tombol <strong>"Catat Dana / Mulai Gaji"</strong> untuk menandai tanggal &amp; nominal uang gaji yang Anda berikan (misalnya ke Aurelya mulai tanggal 28), atau langsung gunakan filter tanggal di bawah untuk melacak log pembayaran gaji.
                    </p>
                </div>
            @else
                {{-- Multi-Week / Multi-Session Remaining Fund Filter & Calculator --}}
                @php
                    $uniqueRecipients = $fundCards
                        ->map(fn ($c) => $c['fund']->recipient)
                        ->filter()
                        ->unique('id')
                        ->values();
                @endphp
                <div class="rounded-xl bg-gradient-to-br from-slate-900/75 to-sky-950/60 border border-cyan-400/30 p-4 sm:p-5 mb-5 space-y-4">
                    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
                        <div>
                            <h3 class="text-sm sm:text-base font-bold text-white flex items-center gap-2">
                                <i class="fas fa-calculator text-cyan-300"></i>
                                <span>Filter &amp; Hitung Sisa Uang Gaji (Beberapa Minggu)</span>
                            </h3>
                            <p class="text-xs text-sky-200/80 mt-0.5">
                                Centang beberapa sesi/minggu di bawah atau gunakan tombol cepat untuk melihat total dana diberikan, terpakai, dan sisa gabungannya.
                            </p>
                        </div>
                        <div class="flex flex-wrap items-center gap-1.5">
                            <button type="button" onclick="selectMultiFunds('all')"
                                class="px-2.5 py-1.5 rounded-lg bg-sky-500/25 hover:bg-sky-500/40 border border-sky-400/30 text-sky-100 text-[11px] font-semibold transition">
                                Pilih Semua
                            </button>
                            <button type="button" onclick="selectMultiFunds('last4')"
                                class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 border border-white/15 text-white text-[11px] font-semibold transition">
                                4 Minggu Terakhir
                            </button>
                            <button type="button" onclick="selectMultiFunds('last8')"
                                class="px-2.5 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 border border-white/15 text-white text-[11px] font-semibold transition">
                                8 Minggu Terakhir
                            </button>
                            @foreach($uniqueRecipients as $rec)
                                <button type="button" onclick="selectMultiFunds('recipient', {{ $rec->id }})"
                                    class="px-2.5 py-1.5 rounded-lg bg-indigo-500/20 hover:bg-indigo-500/35 border border-indigo-400/30 text-indigo-100 text-[11px] font-semibold transition">
                                    <i class="fas fa-user mr-1 text-[10px]"></i>{{ $rec->name }}
                                </button>
                            @endforeach
                            <button type="button" onclick="selectMultiFunds('none')"
                                class="px-2.5 py-1.5 rounded-lg bg-rose-500/20 hover:bg-rose-500/35 border border-rose-400/30 text-rose-200 text-[11px] font-semibold transition">
                                Reset
                            </button>
                        </div>
                    </div>

                    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3">
                        <div class="rounded-xl bg-white/5 border border-white/10 p-3">
                            <div class="text-[11px] text-sky-200/80">Minggu / Sesi Dipilih</div>
                            <div class="text-lg sm:text-xl font-bold text-white mt-0.5" id="multiSelectedCount">0 sesi</div>
                            <div class="text-[10px] text-sky-300/80" id="multiSelectedRange">Centang kartu di bawah</div>
                        </div>
                        <div class="rounded-xl bg-white/5 border border-white/10 p-3">
                            <div class="text-[11px] text-sky-200/80">Total Dana Diberikan</div>
                            <div class="text-lg sm:text-xl font-bold text-white mt-0.5" id="multiTotalAllocated">$0</div>
                            <div class="text-[10px] text-sky-300/80">gabungan sesi dipilih</div>
                        </div>
                        <div class="rounded-xl bg-white/5 border border-white/10 p-3">
                            <div class="text-[11px] text-sky-200/80">Total Sudah Terpakai</div>
                            <div class="text-lg sm:text-xl font-bold text-emerald-300 mt-0.5" id="multiTotalSpent">$0</div>
                            <div class="text-[10px] text-sky-300/80" id="multiTotalPaidCount">0 gaji dibayar</div>
                        </div>
                        <div class="rounded-xl bg-white/5 border border-white/10 p-3">
                            <div class="text-[11px] text-sky-200/80" id="multiRemainingLabel">Sisa Dana Gabungan</div>
                            <div class="text-lg sm:text-xl font-bold text-amber-200 mt-0.5" id="multiTotalRemaining">$0</div>
                            <div class="text-[10px] text-sky-300/80" id="multiUsagePercent">0% terpakai</div>
                        </div>
                    </div>

                    <div id="multiProgressWrap" class="hidden space-y-2">
                        <div class="w-full h-2.5 rounded-full bg-white/10 overflow-hidden">
                            <div id="multiProgressBar" class="h-full rounded-full bg-gradient-to-r from-emerald-400 to-cyan-400 transition-all duration-300" style="width: 0%"></div>
                        </div>
                        <div id="multiBreakdownList" class="rounded-lg bg-black/25 border border-white/10 p-3 space-y-1.5 text-xs max-h-48 overflow-y-auto"></div>
                    </div>
                </div>

                <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
                    @foreach($fundCards as $card)
                        @php
                            $fund = $card['fund'];
                            $m = $card['metrics'];
                            $isSelected = $selectedFund && $selectedFund->id === $fund->id;
                        @endphp
                        <div class="fund-card-item rounded-xl p-5 border transition-all {{ $isSelected ? 'bg-sky-500/20 border-sky-300 shadow-lg shadow-sky-900/40' : 'bg-slate-900/45 border-white/15 hover:border-sky-400/40' }}" data-card-id="{{ $fund->id }}">
                            <div class="flex items-start justify-between gap-3 mb-3">
                                <div class="min-w-0">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <label class="inline-flex items-center gap-2 cursor-pointer select-none" title="Pilih untuk hitung sisa gabungan beberapa minggu">
                                            <input type="checkbox"
                                                class="fund-multi-check w-4 h-4 rounded border-white/30 bg-white/10 text-cyan-400 focus:ring-cyan-400 cursor-pointer"
                                                data-fund-id="{{ $fund->id }}"
                                                data-title="{{ $fund->title }}"
                                                data-recipient-id="{{ $fund->recipient_id ?? '' }}"
                                                data-recipient-name="{{ $fund->recipient?->name ?? 'Semua Pembayar' }}"
                                                data-is-sub="{{ $fund->isSubAllocation() ? '1' : '0' }}"
                                                data-allocated="{{ (int) $m['allocated_amount'] }}"
                                                data-spent="{{ (int) $m['total_spent'] }}"
                                                data-paid-count="{{ (int) $m['paid_count'] }}"
                                                data-started-label="{{ $fund->started_at?->format('d M Y') ?? '-' }}"
                                                onchange="recalcMultiFunds()">
                                            <h3 class="text-base font-bold text-white truncate">{{ $fund->title }}</h3>
                                        </label>
                                        @if($fund->isSubAllocation())
                                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider rounded-full bg-indigo-500/25 text-indigo-200 border border-indigo-400/40">
                                                <i class="fas fa-share-alt mr-1"></i>Bagi Dana
                                            </span>
                                        @endif
                                        @if($fund->isHospitalFund())
                                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider rounded-full bg-amber-500/25 text-amber-200 border border-amber-400/40">
                                                <i class="fas fa-file-invoice-dollar mr-1"></i>Reimburse (Uang RS)
                                            </span>
                                        @endif
                                        @if($fund->isActive())
                                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider rounded-full bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">Aktif</span>
                                        @else
                                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider rounded-full bg-slate-500/30 text-slate-200 border border-slate-400/30">Selesai</span>
                                        @endif
                                        @if($fund->hospital)
                                            <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded-full {{ $fund->hospital === 'roxwood' ? 'bg-purple-500/25 text-purple-200' : 'bg-sky-500/25 text-sky-200' }}">
                                                {{ strtoupper($fund->hospital) }}
                                            </span>
                                        @endif
                                    </div>
                                    <div class="text-xs text-sky-200/90 mt-1 flex flex-wrap items-center gap-x-3 gap-y-1">
                                        <span>
                                            <i class="fas fa-user-tie mr-1 text-amber-300"></i>
                                            Pemegang Dana: <strong class="text-white">{{ $fund->recipient?->name ?? 'Semua Pembayar' }}</strong>
                                        </span>
                                        <span>
                                            <i class="fas fa-clock mr-1 text-sky-300"></i>
                                            Mulai: <strong class="text-white">{{ $fund->started_at?->format('d M Y H:i') }}</strong>
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-sky-300/80 mt-0.5">
                                        Rentang lacak: {{ $m['window']['label'] }}
                                        @if($fund->allocatedBy)
                                            &middot; {{ $fund->isSubAllocation() ? 'Dibagikan oleh' : 'Dicatat oleh' }} {{ $fund->allocatedBy->name }}
                                        @endif
                                    </div>
                                    @if($fund->subAllocations && $fund->subAllocations->isNotEmpty())
                                        <div class="mt-1.5 inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-indigo-500/20 border border-indigo-400/30 text-[11px] text-indigo-200">
                                            <i class="fas fa-users"></i>
                                            <span>Dibagikan ke <strong>{{ $fund->subAllocations->count() }} player</strong> (total {{ \App\Helpers\PayrollHelper::formatCurrency((int) $fund->subAllocations->sum('amount')) }})</span>
                                        </div>
                                    @endif
                                </div>
                            </div>

                            {{-- Financial Numbers --}}
                            <div class="grid grid-cols-3 gap-2.5 mb-3">
                                <div class="rounded-lg bg-white/5 border border-white/10 p-2.5">
                                    <div class="text-[11px] text-sky-200/80">Dana Diberikan</div>
                                    <div class="text-sm sm:text-base font-bold text-white mt-0.5">
                                        {{ $m['allocated_amount'] > 0 ? \App\Helpers\PayrollHelper::formatCurrency($m['allocated_amount']) : 'Penanda Sesi' }}
                                    </div>
                                </div>
                                <div class="rounded-lg bg-white/5 border border-white/10 p-2.5">
                                    <div class="text-[11px] text-sky-200/80">Sudah Terpakai</div>
                                    <div class="text-sm sm:text-base font-bold text-emerald-300 mt-0.5">
                                        {{ \App\Helpers\PayrollHelper::formatCurrency($m['total_spent']) }}
                                    </div>
                                    <div class="text-[10px] text-sky-300">{{ $m['paid_count'] }} gaji dibayar</div>
                                </div>
                                <div class="rounded-lg bg-white/5 border border-white/10 p-2.5">
                                    @if($m['allocated_amount'] > 0)
                                        <div class="text-[11px] text-sky-200/80">{{ $m['is_over_budget'] ? 'Lebih Bayar' : 'Sisa Dana' }}</div>
                                        <div class="text-sm sm:text-base font-bold mt-0.5 {{ $m['is_over_budget'] ? 'text-rose-300' : 'text-amber-200' }}">
                                            {{ \App\Helpers\PayrollHelper::formatCurrency(abs($m['remaining'])) }}
                                        </div>
                                        <div class="text-[10px] {{ $m['is_over_budget'] ? 'text-rose-300' : 'text-sky-300' }}">
                                            {{ $m['usage_percent'] }}% terpakai
                                        </div>
                                    @else
                                        <div class="text-[11px] text-sky-200/80">Periode Gaji</div>
                                        <div class="text-sm sm:text-base font-bold text-sky-200 mt-0.5">
                                            {{ $m['period_breakdown']->count() }} Periode
                                        </div>
                                        <div class="text-[10px] text-sky-300">tercakup</div>
                                    @endif
                                </div>
                            </div>

                            @if($m['allocated_amount'] > 0)
                                <div class="w-full h-2 rounded-full bg-white/10 overflow-hidden mb-3">
                                    <div class="h-full rounded-full transition-all {{ $m['is_over_budget'] ? 'bg-rose-500' : 'bg-gradient-to-r from-emerald-400 to-cyan-400' }}"
                                         style="width: {{ min(100, $m['usage_percent']) }}%"></div>
                                </div>
                            @endif

                            {{-- Highlighted Breakdown: Dipakai Buat Gaji Tanggal Berapa Aja --}}
                            <div class="rounded-lg bg-black/25 border border-white/10 p-3 mb-3">
                                <div class="text-[11px] font-semibold uppercase tracking-wider text-sky-300 mb-2">
                                    <i class="fas fa-calendar-check mr-1"></i>Terpakai Untuk Gaji Periode:
                                </div>
                                @if($m['period_breakdown']->isEmpty())
                                    <p class="text-xs text-slate-300/80 italic">Belum ada pembayaran gaji yang tercatat pada rentang sesi ini.</p>
                                @else
                                    <div class="space-y-1.5">
                                        @foreach($m['period_breakdown']->take(4) as $pb)
                                            <div class="flex items-center justify-between text-xs gap-2">
                                                <span class="text-white font-medium truncate">
                                                    <i class="fas fa-calendar-week text-sky-400 mr-1"></i>{{ $pb['label'] }}
                                                </span>
                                                <span class="whitespace-nowrap text-emerald-300 font-semibold">
                                                    {{ $pb['count'] }} staf &middot; {{ \App\Helpers\PayrollHelper::formatCurrency($pb['total']) }}
                                                </span>
                                            </div>
                                        @endforeach
                                        @if($m['period_breakdown']->count() > 4)
                                            <div class="text-[11px] text-sky-300 pt-1">
                                                +{{ $m['period_breakdown']->count() - 4 }} periode lainnya (lihat detail)
                                            </div>
                                        @endif
                                    </div>
                                @endif
                            </div>

                            {{-- Card Footer Actions --}}
                            <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('admin.salary-logs.funds.show', $fund) }}"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-sky-500 hover:bg-sky-600 text-white text-xs font-semibold transition-all">
                                        <i class="fas fa-eye"></i>
                                        <span>Detail Lengkap</span>
                                    </a>
                                    <a href="{{ route('admin.salary-logs.index', ['fund_id' => $fund->id]) }}#log-section"
                                       class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-white/10 hover:bg-white/20 text-sky-100 text-xs font-medium transition-all">
                                        <i class="fas fa-filter"></i>
                                        <span>Filter Log</span>
                                    </a>
                                </div>
                                <form method="POST" action="{{ route('admin.salary-logs.funds.toggle-status', $fund) }}" class="inline">
                                    @csrf
                                    <button type="submit"
                                        class="inline-flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium transition-all {{ $fund->isActive() ? 'bg-amber-500/20 hover:bg-amber-500/30 text-amber-200' : 'bg-emerald-500/20 hover:bg-emerald-500/30 text-emerald-200' }}">
                                        <i class="fas {{ $fund->isActive() ? 'fa-lock' : 'fa-lock-open' }}"></i>
                                        <span>{{ $fund->isActive() ? 'Tutup Sesi' : 'Buka Lagi' }}</span>
                                    </button>
                                </form>
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Section 2: Filter Cepat Log Uang Gaji --}}
        <div id="log-section" class="glass-effect rounded-2xl elegant-shadow-lg p-5 sm:p-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
                <div>
                    <h2 class="text-lg sm:text-xl font-bold text-white flex items-center gap-2">
                        <i class="fas fa-search-dollar text-sky-300"></i>
                        <span>Filter &amp; Pelacakan Log Uang Gaji</span>
                    </h2>
                    <p class="text-xs sm:text-sm text-sky-200/80">
                        Pilih <strong>Mulai Tanggal Bayar</strong> (misal tanggal 28) &amp; <strong>Pembayar</strong> (misal Aurelya) untuk langsung melihat uang dipakai buat gaji periode tanggal berapa saja.
                    </p>
                </div>
                @if(request()->query())
                    <a href="{{ route('admin.salary-logs.index') }}"
                       class="self-start sm:self-auto inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-rose-500/20 hover:bg-rose-500/30 text-rose-200 text-xs font-semibold transition-all">
                        <i class="fas fa-times"></i>
                        <span>Reset Filter</span>
                    </a>
                @endif
            </div>

            @if($selectedFund)
                <div class="mb-4 p-3.5 rounded-xl bg-sky-500/20 border border-sky-300/40 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="text-sm">
                        <span class="text-sky-200">Sedang memfilter berdasarkan Sesi Dana:</span>
                        <strong class="text-white ml-1">{{ $selectedFund->title }}</strong>
                        <span class="text-xs text-sky-200 block sm:inline sm:ml-2">
                            ({{ $selectedFund->started_at?->format('d M Y H:i') }} &rarr; {{ $selectedFundWindow['label'] ?? 'Sekarang' }})
                        </span>
                    </div>
                    <a href="{{ route('admin.salary-logs.index') }}#log-section"
                       class="text-xs font-semibold text-sky-200 hover:text-white underline whitespace-nowrap">
                        Lepas Filter Sesi
                    </a>
                </div>
            @endif

            <form method="GET" action="{{ route('admin.salary-logs.index') }}#log-section" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5">
                @if($selectedFund)
                    <input type="hidden" name="fund_id" value="{{ $selectedFund->id }}">
                @endif

                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Mulai Tanggal Kasih Gaji</label>
                    <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"
                        class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-sky-400 focus:border-sky-400">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Sampai Tanggal</label>
                    <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"
                        class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-sky-400 focus:border-sky-400">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Admin / Pembayar</label>
                    <select name="actor_id" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-sky-400">
                        <option value="" class="bg-slate-800 text-white">Semua Pembayar</option>
                        @foreach($payers as $payer)
                            <option value="{{ $payer->id }}" @selected(($filters['actor_id'] ?? '') == $payer->id) class="bg-slate-800 text-white">
                                {{ $payer->name }}{{ $payer->role ? ' (' . $payer->role->display_name . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Periode Gaji (Minggu Kerja)</label>
                    <select name="period" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-sky-400">
                        <option value="" class="bg-slate-800 text-white">Semua Periode Gaji</option>
                        @foreach($availablePeriods as $per)
                            <option value="{{ $per['key'] }}" @selected(($filters['period'] ?? '') === $per['key']) class="bg-slate-800 text-white">
                                {{ $per['label'] }}
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Rumah Sakit</label>
                    <select name="hospital" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-sky-400">
                        <option value="" class="bg-slate-800 text-white">Semua Rumah Sakit</option>
                        <option value="alta" @selected(($filters['hospital'] ?? '') === 'alta') class="bg-slate-800 text-white">Alta Hospital</option>
                        <option value="roxwood" @selected(($filters['hospital'] ?? '') === 'roxwood') class="bg-slate-800 text-white">Roxwood Hospital</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Jenis Aksi Log</label>
                    <select name="action" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-sky-400">
                        <option value="" class="bg-slate-800 text-white">Semua (Dibayar &amp; Undo)</option>
                        <option value="paid" @selected(($filters['action'] ?? '') === 'paid') class="bg-slate-800 text-white">Hanya Dibayarkan</option>
                        <option value="undone" @selected(($filters['action'] ?? '') === 'undone') class="bg-slate-800 text-white">Hanya Dibatalkan (Undo)</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Cari Nama Staf Penerima</label>
                    <input type="text" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="Ketik nama staf..."
                        class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm placeholder-slate-400 focus:ring-2 focus:ring-sky-400">
                </div>

                <div class="flex items-end">
                    <button type="submit"
                        class="w-full bg-gradient-to-r from-sky-500 to-blue-500 hover:from-sky-600 hover:to-blue-600 text-white rounded-lg px-4 py-2.5 font-semibold text-sm shadow-lg transition-all">
                        <i class="fas fa-filter mr-1.5"></i>Terapkan Filter
                    </button>
                </div>
            </form>
        </div>

        {{-- Section 3: Summary KPI Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="glass-effect rounded-xl p-5">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-sky-200">Total Uang Gaji Keluar</p>
                        <p class="text-2xl font-bold text-emerald-300 mt-1">
                            {{ \App\Helpers\PayrollHelper::formatCurrency($summary['total_disbursed']) }}
                        </p>
                        <p class="text-xs text-sky-200/80 mt-1">Status aktif dibayar sesuai filter</p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-emerald-500/20 text-emerald-300 flex items-center justify-center text-lg">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                </div>
            </div>

            <div class="glass-effect rounded-xl p-5">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-sky-200">Gaji Dibayarkan</p>
                        <p class="text-2xl font-bold text-white mt-1">{{ $summary['paid_count'] }} <span class="text-sm font-normal text-sky-200">slip</span></p>
                        <p class="text-xs text-sky-200/80 mt-1">{{ $summary['unique_staff_count'] }} staf unik menerima gaji</p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-sky-500/20 text-sky-300 flex items-center justify-center text-lg">
                        <i class="fas fa-users"></i>
                    </div>
                </div>
            </div>

            <div class="glass-effect rounded-xl p-5">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-sky-200">Periode Gaji Tercakup</p>
                        <p class="text-2xl font-bold text-cyan-300 mt-1">{{ $summary['period_count'] }} <span class="text-sm font-normal text-sky-200">periode</span></p>
                        <p class="text-xs text-sky-200/80 mt-1">Rentang minggu kerja yang terbayar</p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-cyan-500/20 text-cyan-300 flex items-center justify-center text-lg">
                        <i class="fas fa-calendar-alt"></i>
                    </div>
                </div>
            </div>

            <div class="glass-effect rounded-xl p-5">
                <div class="flex items-center justify-between">
                    <div>
                        <p class="text-xs font-medium text-sky-200">Pembatalan (Undo)</p>
                        <p class="text-2xl font-bold {{ $summary['undone_count'] > 0 ? 'text-rose-300' : 'text-slate-200' }} mt-1">
                            {{ $summary['undone_count'] }} <span class="text-sm font-normal text-sky-200">kali</span>
                        </p>
                        <p class="text-xs text-sky-200/80 mt-1">
                            Senilai {{ \App\Helpers\PayrollHelper::formatCurrency($summary['undone_amount']) }}
                        </p>
                    </div>
                    <div class="w-11 h-11 rounded-xl bg-rose-500/20 text-rose-300 flex items-center justify-center text-lg">
                        <i class="fas fa-undo-alt"></i>
                    </div>
                </div>
            </div>
        </div>

        {{-- Section 4: Breakdown Uang per Periode Gaji + per Pembayar & Tanggal Bayar --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            {{-- Left (2 cols): Uang Terpakai untuk Gaji Periode Tanggal Berapa Aja --}}
            <div class="lg:col-span-2 glass-effect rounded-2xl p-5 sm:p-6">
                <div class="flex items-center justify-between mb-4">
                    <div>
                        <h3 class="text-base sm:text-lg font-bold text-white flex items-center gap-2">
                            <i class="fas fa-layer-group text-cyan-300"></i>
                            <span>Rincian Uang per Periode Gaji</span>
                        </h3>
                        <p class="text-xs text-sky-200/80">Menunjukkan uang yang keluar pada rentang filter digunakan untuk gaji minggu/tanggal berapa saja.</p>
                    </div>
                </div>

                @if($periodBreakdown->isEmpty())
                    <div class="py-10 text-center text-sky-200/70 text-sm">
                        <i class="fas fa-inbox text-3xl mb-2 opacity-60"></i>
                        <p>Tidak ada pembayaran gaji aktif pada filter yang dipilih.</p>
                    </div>
                @else
                    <div class="space-y-3">
                        @foreach($periodBreakdown as $pb)
                            <div class="rounded-xl bg-slate-900/45 border border-white/10 p-4 hover:border-sky-400/40 transition-all">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                                    <div>
                                        <div class="text-sm font-bold text-white flex items-center gap-2">
                                            <span class="inline-flex items-center justify-center w-6 h-6 rounded-lg bg-sky-500/20 text-sky-300 text-xs">
                                                <i class="fas fa-calendar-week"></i>
                                            </span>
                                            <span>Periode {{ $pb['label'] }}</span>
                                        </div>
                                        @if(!empty($pb['payers']))
                                            <div class="text-xs text-sky-300/85 mt-1">
                                                Dibayarkan oleh: <strong class="text-sky-100">{{ implode(', ', $pb['payers']) }}</strong>
                                            </div>
                                        @endif
                                    </div>
                                    <div class="text-left sm:text-right">
                                        <div class="text-base font-bold text-emerald-300">
                                            {{ \App\Helpers\PayrollHelper::formatCurrency($pb['total']) }}
                                        </div>
                                        <div class="text-xs text-sky-200/85">
                                            {{ $pb['count'] }} gaji &middot; {{ $pb['share_percent'] }}% dari total
                                        </div>
                                    </div>
                                </div>
                                <div class="w-full h-2 rounded-full bg-white/10 overflow-hidden mb-2">
                                    <div class="h-full rounded-full bg-gradient-to-r from-sky-400 to-emerald-400" style="width: {{ min(100, $pb['share_percent']) }}%"></div>
                                </div>
                                @if($pb['period_start'] && $pb['period_end'])
                                    <div class="flex justify-end">
                                        <a href="{{ route('admin.salary-logs.index', array_merge(request()->query(), ['period' => $pb['period_key']])) }}#audit-table"
                                           class="text-xs font-semibold text-sky-300 hover:text-white transition-colors">
                                            Lihat staf di periode ini &rarr;
                                        </a>
                                    </div>
                                @endif
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            {{-- Right (1 col): Rekap per Pembayar & per Tanggal Bayar --}}
            <div class="space-y-6">
                <div class="glass-effect rounded-2xl p-5">
                    <h3 class="text-base font-bold text-white mb-3 flex items-center gap-2">
                        <i class="fas fa-user-check text-emerald-300"></i>
                        <span>Rekap per Pembayar</span>
                    </h3>
                    @if($payerBreakdown->isEmpty())
                        <p class="text-xs text-sky-200/70 italic">Belum ada data pembayar.</p>
                    @else
                        <div class="space-y-2.5">
                            @foreach($payerBreakdown as $py)
                                <div class="rounded-lg bg-slate-900/45 border border-white/10 p-3">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="font-semibold text-sm text-white truncate">{{ $py['payer_name'] }}</div>
                                        <div class="text-sm font-bold text-emerald-300 whitespace-nowrap">
                                            {{ \App\Helpers\PayrollHelper::formatCurrency($py['total']) }}
                                        </div>
                                    </div>
                                    <div class="text-[11px] text-sky-200/80 mt-1 flex items-center justify-between">
                                        <span>{{ $py['count'] }} gaji dibayarkan</span>
                                        @if($py['payer_id'])
                                            <a href="{{ route('admin.salary-logs.index', array_merge(request()->query(), ['actor_id' => $py['payer_id']])) }}#audit-table"
                                               class="text-sky-300 hover:text-white underline">Filter</a>
                                        @endif
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="glass-effect rounded-2xl p-5">
                    <h3 class="text-base font-bold text-white mb-3 flex items-center gap-2">
                        <i class="fas fa-calendar-day text-amber-300"></i>
                        <span>Rekap Harian Tanggal Bayar</span>
                    </h3>
                    @if($dailyBreakdown->isEmpty())
                        <p class="text-xs text-sky-200/70 italic">Belum ada data harian.</p>
                    @else
                        <div class="space-y-2 max-h-72 overflow-y-auto pr-1">
                            @foreach($dailyBreakdown as $day)
                                <div class="flex items-center justify-between rounded-lg bg-slate-900/45 border border-white/10 px-3 py-2 text-xs">
                                    <div>
                                        <div class="font-semibold text-white">{{ $day['label'] }}</div>
                                        <div class="text-[11px] text-sky-300/80">{{ $day['count'] }} gaji &middot; {{ $day['periods_count'] }} periode</div>
                                    </div>
                                    <div class="font-bold text-emerald-300">
                                        {{ \App\Helpers\PayrollHelper::formatCurrency($day['total']) }}
                                    </div>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
        </div>

        {{-- Section 5: Tabel Log Audit Transaksi Uang Gaji --}}
        <div id="audit-table" class="glass-effect rounded-2xl elegant-shadow-lg overflow-hidden">
            <div class="px-5 sm:px-6 py-4 bg-white/5 border-b border-white/10 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div>
                    <h3 class="text-base sm:text-lg font-bold text-white flex items-center gap-2">
                        <i class="fas fa-history text-sky-300"></i>
                        <span>Log Detail Pergerakan Uang Gaji</span>
                    </h3>
                    <p class="text-xs text-sky-200/80">Mencatat kronologi setiap pembayaran gaji &amp; pembatalan (undo) secara real-time.</p>
                </div>
                @if(method_exists($logs, 'total'))
                    <span class="text-xs font-semibold px-3 py-1 rounded-full bg-white/10 text-sky-200 self-start sm:self-auto">
                        {{ $logs->total() }} entri log
                    </span>
                @endif
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-white/10 text-sm">
                    <thead class="bg-slate-900/50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-sky-200 uppercase tracking-wider">Waktu Bayar</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-sky-200 uppercase tracking-wider">Aksi</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-sky-200 uppercase tracking-wider">Pembayar</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-sky-200 uppercase tracking-wider">Staf Penerima</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-sky-200 uppercase tracking-wider">Untuk Gaji Periode</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold text-sky-200 uppercase tracking-wider">Nominal</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-sky-200 uppercase tracking-wider">Catatan / Detail</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                        @forelse($logs as $log)
                            <tr class="hover:bg-white/5 transition-colors">
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-semibold text-white">{{ $log->occurred_at?->format('d M Y') ?? '-' }}</div>
                                    <div class="text-xs text-sky-300">{{ $log->occurred_at?->format('H:i:s') ?? '' }}</div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    @if($log->action === \App\Models\PayrollMoneyLog::ACTION_PAID)
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">
                                            <i class="fas fa-check-circle text-[10px]"></i> Dibayarkan
                                        </span>
                                    @else
                                        <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-xs font-semibold bg-rose-500/20 text-rose-300 border border-rose-400/30">
                                            <i class="fas fa-undo-alt text-[10px]"></i> Dibatalkan
                                        </span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-medium text-white">{{ $log->actor?->name ?? 'Sistem / Admin' }}</div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <div class="font-medium text-white">{{ $log->user?->name ?? 'Staf Terhapus' }}</div>
                                    <div class="flex items-center gap-1.5 mt-0.5">
                                        <span class="text-xs text-sky-200/80">{{ $log->user?->role?->display_name ?? '-' }}</span>
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold uppercase {{ ($log->hospital ?? 'alta') === 'roxwood' ? 'bg-purple-500/25 text-purple-200' : 'bg-sky-500/25 text-sky-200' }}">
                                            {{ strtoupper($log->hospital ?? 'ALTA') }}
                                        </span>
                                    </div>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-sky-500/20 border border-sky-400/30 text-sky-100 text-xs font-semibold">
                                        <i class="fas fa-calendar-week text-sky-300"></i>
                                        {{ $log->period_description }}
                                    </span>
                                </td>
                                <td class="px-4 py-3.5 whitespace-nowrap text-right">
                                    @if($log->action === \App\Models\PayrollMoneyLog::ACTION_UNDONE)
                                        <span class="font-bold text-rose-300 line-through">{{ $log->formatted_amount }}</span>
                                    @else
                                        <span class="font-bold text-emerald-300">{{ $log->formatted_amount }}</span>
                                    @endif
                                </td>
                                <td class="px-4 py-3.5 text-xs text-sky-100/85 max-w-xs">
                                    @if($log->notes)
                                        <div class="truncate" title="{{ $log->notes }}">{{ $log->notes }}</div>
                                    @endif
                                    @if($log->payroll_id)
                                        <a href="{{ route('admin.payroll.show', $log->payroll_id) }}"
                                           class="inline-flex items-center gap-1 text-sky-300 hover:text-white mt-0.5 font-medium">
                                            <span>Slip #{{ $log->payroll_id }}</span>
                                            <i class="fas fa-external-link-alt text-[10px]"></i>
                                        </a>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="px-6 py-12 text-center text-sky-200/70">
                                    <i class="fas fa-receipt text-4xl mb-3 opacity-50"></i>
                                    <p class="text-sm font-medium">Belum ada log pergerakan uang gaji yang sesuai filter.</p>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if(method_exists($logs, 'hasPages') && $logs->hasPages())
                <div class="px-6 py-4 border-t border-white/10">
                    {{ $logs->links() }}
                </div>
            @endif
        </div>
    </div>
</div>

{{-- Modal: Catat Pemberian Dana / Sesi Uang Gaji --}}
<div id="fundModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm hidden items-center justify-center z-50 p-4">
    <div class="bg-slate-900 rounded-2xl max-w-lg w-full border border-sky-400/30 shadow-2xl overflow-hidden">
        <div class="px-6 py-4 bg-white/5 border-b border-white/10 flex items-center justify-between">
            <div>
                <h3 class="text-lg font-bold text-white"><i class="fas fa-hand-holding-usd text-emerald-400 mr-2"></i>Catat Pemberian Dana Gaji</h3>
                <p class="text-xs text-sky-200/80 mt-0.5">Tandai tanggal mulai &amp; uang yang diberikan agar langsung ter-track per periode gaji.</p>
            </div>
            <button type="button" onclick="closeFundModal()" class="text-slate-400 hover:text-white p-1">
                <i class="fas fa-times text-lg"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.salary-logs.funds.store') }}" class="p-6 space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-sky-200 mb-1.5">Judul / Label Sesi <span class="text-slate-400 font-normal">(opsional, otomatis diisi jika kosong)</span></label>
                <input type="text" name="title" value="{{ old('title') }}"
                    placeholder="Contoh: Dana Gaji Tgl 28 - Aurelya"
                    class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm placeholder-slate-400 focus:ring-2 focus:ring-emerald-400">
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Admin / Pemegang Dana</label>
                    <select name="recipient_id" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-400">
                        <option value="" class="bg-slate-800 text-white">Semua Pembayar (Kas Bersama)</option>
                        @foreach($payers as $payer)
                            <option value="{{ $payer->id }}" @selected(old('recipient_id') == $payer->id) class="bg-slate-800 text-white">
                                {{ $payer->name }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-sky-300/80 mt-1">Player yang dipilih akan otomatis menerima notifikasi &amp; rincian di akunnya.</p>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Sumber Dana</label>
                    <select name="fund_source" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-400">
                        <option value="dana_gaji" @selected(old('fund_source', 'dana_gaji') === 'dana_gaji') class="bg-slate-800 text-white">Dana Gaji (Reguler)</option>
                        <option value="uang_rs" @selected(old('fund_source') === 'uang_rs') class="bg-slate-800 text-white">Uang RS (Masuk ke Reimburse)</option>
                    </select>
                    <p class="text-[11px] text-amber-300/85 mt-1">Jika Uang RS, otomatis diberi label Reimburse &amp; masuk daftar Reimburse.</p>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Rumah Sakit</label>
                    <select name="hospital" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-400">
                        <option value="" class="bg-slate-800 text-white">Semua Rumah Sakit</option>
                        <option value="alta" @selected(old('hospital') === 'alta') class="bg-slate-800 text-white">Alta Hospital</option>
                        <option value="roxwood" @selected(old('hospital') === 'roxwood') class="bg-slate-800 text-white">Roxwood Hospital</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Nominal Uang Gaji Diberikan ($) <span class="text-slate-400 font-normal">(0 = penanda)</span></label>
                    <input type="text" name="amount" value="{{ old('amount', '0') }}" inputmode="numeric"
                        placeholder="Contoh: 500000"
                        class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm placeholder-slate-400 focus:ring-2 focus:ring-emerald-400">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Mulai Tanggal <span class="text-rose-400">*</span></label>
                    <input type="date" name="started_at" required
                        value="{{ old('started_at', now()->format('Y-m-d')) }}"
                        class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-400">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Sampai Tanggal <span class="text-slate-400 font-normal">(opsional)</span></label>
                    <input type="date" name="ended_at" value="{{ old('ended_at') }}"
                        class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-emerald-400">
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-sky-200 mb-1.5">Catatan Tambahan</label>
                <textarea name="notes" rows="2" placeholder="Contoh: Uang tunai/transfer diberikan tanggal 28 untuk bayar gaji mingguan..."
                    class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm placeholder-slate-400 focus:ring-2 focus:ring-emerald-400">{{ old('notes') }}</textarea>
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-2">
                <button type="button" onclick="closeFundModal()"
                    class="px-4 py-2.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-sm font-medium transition-all">
                    Batal
                </button>
                <button type="submit"
                    class="px-5 py-2.5 rounded-lg bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-600 hover:to-teal-600 text-white text-sm font-semibold shadow-lg transition-all">
                    <i class="fas fa-save mr-1.5"></i>Simpan &amp; Lacak
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openFundModal() {
        const modal = document.getElementById('fundModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }

    function closeFundModal() {
        const modal = document.getElementById('fundModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }

    document.getElementById('fundModal')?.addEventListener('click', function (e) {
        if (e.target === this) {
            closeFundModal();
        }
    });

    function formatUsd(num) {
        const abs = Math.abs(Math.round(num));
        return (num < 0 ? '-$' : '$') + abs.toLocaleString('en-US');
    }

    function selectMultiFunds(mode, recipientId = null) {
        const checks = Array.from(document.querySelectorAll('.fund-multi-check'));
        const mainChecks = checks.filter(c => c.dataset.isSub !== '1');

        checks.forEach(c => { c.checked = false; });

        if (mode === 'all') {
            mainChecks.forEach(c => { c.checked = true; });
        } else if (mode === 'last4') {
            mainChecks.slice(0, 4).forEach(c => { c.checked = true; });
        } else if (mode === 'last8') {
            mainChecks.slice(0, 8).forEach(c => { c.checked = true; });
        } else if (mode === 'recipient' && recipientId !== null) {
            mainChecks
                .filter(c => String(c.dataset.recipientId) === String(recipientId))
                .forEach(c => { c.checked = true; });
        }

        recalcMultiFunds();
    }

    function recalcMultiFunds() {
        const checks = Array.from(document.querySelectorAll('.fund-multi-check'));
        const selected = checks.filter(c => c.checked);

        checks.forEach(c => {
            const card = c.closest('.fund-card-item');
            if (!card) return;
            card.classList.toggle('ring-2', c.checked);
            card.classList.toggle('ring-cyan-400/70', c.checked);
        });

        let totalAllocated = 0;
        let totalSpent = 0;
        let totalPaidCount = 0;

        selected.forEach(c => {
            totalAllocated += parseInt(c.dataset.allocated || '0', 10);
            totalSpent += parseInt(c.dataset.spent || '0', 10);
            totalPaidCount += parseInt(c.dataset.paidCount || '0', 10);
        });

        const remaining = totalAllocated - totalSpent;
        const isOver = totalAllocated > 0 && remaining < 0;
        const pct = totalAllocated > 0 ? Math.round((totalSpent / totalAllocated) * 100) : 0;

        const countEl = document.getElementById('multiSelectedCount');
        const rangeEl = document.getElementById('multiSelectedRange');
        const allocEl = document.getElementById('multiTotalAllocated');
        const spentEl = document.getElementById('multiTotalSpent');
        const paidEl = document.getElementById('multiTotalPaidCount');
        const remLabelEl = document.getElementById('multiRemainingLabel');
        const remEl = document.getElementById('multiTotalRemaining');
        const pctEl = document.getElementById('multiUsagePercent');
        const wrapEl = document.getElementById('multiProgressWrap');
        const barEl = document.getElementById('multiProgressBar');
        const listEl = document.getElementById('multiBreakdownList');

        if (!countEl) return;

        countEl.textContent = `${selected.length} sesi`;
        if (selected.length === 0) {
            rangeEl.textContent = 'Centang kartu di bawah';
        } else {
            const newest = selected[0].dataset.startedLabel;
            const oldest = selected[selected.length - 1].dataset.startedLabel;
            rangeEl.textContent = selected.length === 1 ? `Mulai ${newest}` : `${oldest} s/d ${newest}`;
        }

        allocEl.textContent = formatUsd(totalAllocated);
        spentEl.textContent = formatUsd(totalSpent);
        paidEl.textContent = `${totalPaidCount.toLocaleString('en-US')} gaji dibayar`;

        remLabelEl.textContent = isOver ? 'Lebih Bayar Gabungan' : 'Sisa Dana Gabungan';
        remEl.textContent = formatUsd(Math.abs(remaining));
        remEl.className = 'text-lg sm:text-xl font-bold mt-0.5 ' + (isOver ? 'text-rose-300' : 'text-amber-200');
        pctEl.textContent = `${pct}% terpakai`;

        if (selected.length > 0) {
            wrapEl.classList.remove('hidden');
            barEl.style.width = `${Math.min(100, pct)}%`;
            barEl.className = 'h-full rounded-full transition-all duration-300 ' + (isOver ? 'bg-rose-500' : 'bg-gradient-to-r from-emerald-400 to-cyan-400');

            listEl.innerHTML = selected.map(c => {
                const a = parseInt(c.dataset.allocated || '0', 10);
                const s = parseInt(c.dataset.spent || '0', 10);
                const r = a - s;
                const rClass = r < 0 ? 'text-rose-300' : 'text-amber-200';
                const rText = r < 0 ? `Lebih ${formatUsd(Math.abs(r))}` : `Sisa ${formatUsd(r)}`;
                return `<div class="flex flex-wrap items-center justify-between gap-2 py-1 border-b border-white/5 last:border-0">
                    <span class="text-white font-medium truncate">${c.dataset.title}</span>
                    <span class="text-right whitespace-nowrap">
                        <span class="text-sky-200">Dana ${formatUsd(a)}</span>
                        <span class="text-white/30 mx-1">&middot;</span>
                        <span class="text-emerald-300">Pakai ${formatUsd(s)}</span>
                        <span class="text-white/30 mx-1">&middot;</span>
                        <span class="${rClass} font-bold">${rText}</span>
                    </span>
                </div>`;
            }).join('');
        } else {
            wrapEl.classList.add('hidden');
            listEl.innerHTML = '';
        }
    }
</script>
@endsection
