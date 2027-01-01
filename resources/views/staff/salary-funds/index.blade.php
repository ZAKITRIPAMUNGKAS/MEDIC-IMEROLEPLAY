@extends('layouts.app')

@section('title', 'Dana Gaji Diterima - Portal Medis iMe Roleplay')

@section('content')
<div class="relative min-h-screen py-8 px-4 sm:px-6 lg:px-8">
    <div class="absolute inset-0 bg-gradient-to-br from-sky-900 via-sky-800 to-sky-700"></div>
    <div class="absolute inset-0 bg-black bg-opacity-20"></div>

    <div class="relative max-w-6xl w-full mx-auto text-white space-y-6">
        {{-- Header --}}
        <div class="glass-effect rounded-2xl p-5 sm:p-7">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                <div>
                    <div class="inline-flex items-center gap-2 px-3 py-1 rounded-full bg-emerald-500/20 border border-emerald-400/30 text-emerald-200 text-xs font-semibold mb-2">
                        <i class="fas fa-hand-holding-usd"></i>
                        <span>Notifikasi &amp; Rincian Dana</span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-bold text-white">Dana Gaji yang Anda Terima</h1>
                    <p class="text-sky-200 text-sm mt-1">
                        Pantau nominal dana yang diberikan kepada Anda, rincian pemakaian gaji per periode, serta sisa dananya.
                    </p>
                </div>
                <a href="{{ route('staff.dashboard') }}"
                   class="inline-flex items-center gap-2 px-4 py-2.5 bg-slate-800/80 hover:bg-slate-700 text-white rounded-xl font-medium text-sm border border-white/10 transition self-start sm:self-center">
                    <i class="fas fa-arrow-left"></i>
                    <span>Kembali ke Dashboard</span>
                </a>
            </div>
        </div>

        @if(!$hasTables || $fundCards->isEmpty())
            <div class="glass-effect rounded-2xl p-10 text-center">
                <div class="w-16 h-16 rounded-2xl bg-sky-500/20 border border-sky-400/30 flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-wallet text-2xl text-sky-300"></i>
                </div>
                <h2 class="text-lg font-bold text-white">Belum Ada Dana Gaji yang Diberikan</h2>
                <p class="text-sm text-sky-200/80 mt-1">
                    Jika Administrator mencatat pemberian dana gaji atau Uang RS (Reimburse) ke akun Anda, notifikasi dan rinciannya akan otomatis muncul di sini.
                </p>
            </div>
        @else
            <div class="grid grid-cols-1 lg:grid-cols-2 gap-5">
                @foreach($fundCards as $card)
                    @php
                        $fund = $card['fund'];
                        $m = $card['metrics'];
                    @endphp
                    <div class="glass-effect rounded-2xl p-5 border {{ $fund->isUnreadForRecipient() ? 'border-amber-400/60 shadow-lg shadow-amber-950/30' : 'border-white/15' }}">
                        <div class="flex items-start justify-between gap-3 mb-3">
                            <div class="min-w-0">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-base font-bold text-white truncate">{{ $fund->title }}</h3>
                                    @if($fund->isUnreadForRecipient())
                                        <span class="px-2 py-0.5 text-[10px] font-bold uppercase tracking-wider rounded-full bg-amber-400 text-slate-950">Baru</span>
                                    @endif
                                    @if($fund->isHospitalFund())
                                        <span class="px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider rounded-full bg-amber-500/25 text-amber-200 border border-amber-400/40">
                                            <i class="fas fa-file-invoice-dollar mr-1"></i>Reimburse (Uang RS)
                                        </span>
                                    @else
                                        <span class="px-2.5 py-0.5 text-[10px] font-bold uppercase tracking-wider rounded-full bg-sky-500/25 text-sky-200 border border-sky-400/30">
                                            Dana Gaji
                                        </span>
                                    @endif
                                    @if($fund->isActive())
                                        <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded-full bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">Aktif</span>
                                    @else
                                        <span class="px-2 py-0.5 text-[10px] font-bold uppercase rounded-full bg-slate-500/30 text-slate-200 border border-slate-400/30">Selesai</span>
                                    @endif
                                </div>
                                <div class="text-xs text-sky-200/90 mt-1.5 flex flex-wrap items-center gap-x-3 gap-y-1">
                                    @if($fund->allocatedBy)
                                        <span><i class="fas fa-user-shield mr-1 text-emerald-300"></i>Dari: <strong class="text-white">{{ $fund->allocatedBy->name }}</strong></span>
                                    @endif
                                    <span><i class="fas fa-clock mr-1 text-sky-300"></i>Mulai: <strong class="text-white">{{ $fund->started_at?->format('d M Y H:i') }}</strong></span>
                                    @if($fund->hospital)
                                        <span class="uppercase font-bold text-sky-300">{{ $fund->hospital_label }}</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="grid grid-cols-3 gap-2.5 mb-3">
                            <div class="rounded-xl bg-white/5 border border-white/10 p-3">
                                <div class="text-[11px] text-sky-200/80">Dana Diberikan</div>
                                <div class="text-sm sm:text-base font-bold text-white mt-0.5">
                                    {{ $m['allocated_amount'] > 0 ? \App\Helpers\PayrollHelper::formatCurrency($m['allocated_amount']) : 'Penanda Sesi' }}
                                </div>
                            </div>
                            <div class="rounded-xl bg-white/5 border border-white/10 p-3">
                                <div class="text-[11px] text-sky-200/80">Sudah Terpakai</div>
                                <div class="text-sm sm:text-base font-bold text-emerald-300 mt-0.5">
                                    {{ \App\Helpers\PayrollHelper::formatCurrency($m['total_spent']) }}
                                </div>
                                <div class="text-[10px] text-sky-300">{{ $m['paid_count'] }} gaji dibayar</div>
                            </div>
                            <div class="rounded-xl bg-white/5 border border-white/10 p-3">
                                @if($m['allocated_amount'] > 0)
                                    <div class="text-[11px] text-sky-200/80">{{ $m['is_over_budget'] ? 'Lebih Bayar' : 'Sisa Dana' }}</div>
                                    <div class="text-sm sm:text-base font-bold mt-0.5 {{ $m['is_over_budget'] ? 'text-rose-300' : 'text-amber-200' }}">
                                        {{ \App\Helpers\PayrollHelper::formatCurrency(abs($m['remaining'])) }}
                                    </div>
                                    <div class="text-[10px] {{ $m['is_over_budget'] ? 'text-rose-300' : 'text-sky-300' }}">{{ $m['usage_percent'] }}% terpakai</div>
                                @else
                                    <div class="text-[11px] text-sky-200/80">Periode Gaji</div>
                                    <div class="text-sm sm:text-base font-bold text-sky-200 mt-0.5">{{ $m['period_breakdown']->count() }} Periode</div>
                                @endif
                            </div>
                        </div>

                        @if($fund->notes)
                            <div class="rounded-xl bg-black/20 border border-white/10 px-3 py-2 text-xs text-sky-100/85 mb-3">
                                <i class="fas fa-sticky-note text-amber-300 mr-1.5"></i>{{ $fund->notes }}
                            </div>
                        @endif

                        <div class="flex items-center justify-between pt-1">
                            <span class="text-[11px] text-sky-300/80">Rentang: {{ $m['window']['label'] }}</span>
                            <a href="{{ route('staff.salary-funds.show', $fund) }}"
                               class="inline-flex items-center gap-1.5 px-4 py-2 rounded-xl bg-emerald-500 hover:bg-emerald-400 text-slate-950 font-bold text-xs shadow transition">
                                <i class="fas fa-list-ul"></i>
                                <span>Lihat Rincian</span>
                            </a>
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
@endsection
