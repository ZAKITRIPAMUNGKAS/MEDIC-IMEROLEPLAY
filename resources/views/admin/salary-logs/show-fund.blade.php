@extends('layouts.app')

@section('title', 'Detail Sesi Dana Gaji - ' . $fund->title)

@section('content')
<div class="relative min-h-screen py-8 px-4 sm:px-6 lg:px-8">
    <div class="absolute inset-0 bg-gradient-to-br from-sky-900 via-sky-800 to-sky-700"></div>
    <div class="absolute inset-0 bg-black bg-opacity-20"></div>

    <div class="relative max-w-7xl w-full mx-auto text-white space-y-6">
        {{-- Back + Flash --}}
        <div class="flex items-center justify-between gap-3">
            <a href="{{ route('admin.salary-logs.index') }}"
               class="inline-flex items-center gap-2 text-sm font-medium text-sky-200 hover:text-white transition-colors">
                <i class="fas fa-arrow-left"></i>
                <span>Kembali ke Log Uang Gaji</span>
            </a>
        </div>

        @if(session('success'))
            <div class="p-4 rounded-xl bg-emerald-500/20 border border-emerald-400/40 text-emerald-100 flex items-center gap-3 shadow-lg">
                <i class="fas fa-check-circle text-emerald-300 text-lg"></i>
                <span class="text-sm font-medium">{{ session('success') }}</span>
            </div>
        @endif
        @if($errors->any())
            <div class="p-4 rounded-xl bg-rose-500/20 border border-rose-400/40 text-rose-100 shadow-lg">
                <ul class="list-disc list-inside text-xs space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Header Card --}}
        <div class="glass-effect rounded-2xl elegant-shadow-lg p-5 sm:p-7">
            <div class="flex flex-col lg:flex-row lg:items-start justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2 mb-2">
                        @if($fund->isSubAllocation())
                            <span class="px-2.5 py-0.5 text-xs font-bold uppercase rounded-full bg-indigo-500/25 text-indigo-200 border border-indigo-400/40">
                                <i class="fas fa-share-alt mr-1"></i>Sub-Bagi Dana
                            </span>
                        @endif
                        @if($fund->isHospitalFund())
                            <span class="px-2.5 py-0.5 text-xs font-bold uppercase rounded-full bg-amber-500/25 text-amber-200 border border-amber-400/40">
                                <i class="fas fa-file-invoice-dollar mr-1"></i>Reimburse (Uang RS)
                            </span>
                        @endif
                        @if($fund->isActive())
                            <span class="px-2.5 py-0.5 text-xs font-bold uppercase rounded-full bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">Sesi Aktif</span>
                        @else
                            <span class="px-2.5 py-0.5 text-xs font-bold uppercase rounded-full bg-slate-500/30 text-slate-200 border border-slate-400/30">Sesi Ditutup</span>
                        @endif
                        <span class="px-2.5 py-0.5 text-xs font-semibold rounded-full bg-sky-500/20 text-sky-200 border border-sky-400/30">
                            {{ $fund->hospital_label }}
                        </span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-bold text-white">{{ $fund->title }}</h1>
                    <div class="text-xs sm:text-sm text-sky-200 mt-2 flex flex-wrap gap-x-5 gap-y-1.5">
                        @if($fund->parentFund)
                            <span>
                                <i class="fas fa-level-up-alt text-indigo-300 mr-1.5"></i>Sesi Utama:
                                <a href="{{ route('admin.salary-logs.funds.show', $fund->parentFund) }}" class="text-indigo-200 underline hover:text-white font-semibold">{{ $fund->parentFund->title }}</a>
                            </span>
                        @endif
                        <span><i class="fas fa-user-tie text-amber-300 mr-1.5"></i>Pemegang Dana: <strong class="text-white">{{ $fund->recipient?->name ?? 'Semua Pembayar' }}</strong></span>
                        <span><i class="fas fa-user-shield text-sky-300 mr-1.5"></i>Diberikan Oleh: <strong class="text-white">{{ $fund->allocatedBy?->name ?? 'Administrator' }}</strong></span>
                        <span><i class="fas fa-clock text-emerald-300 mr-1.5"></i>Mulai: <strong class="text-white">{{ $fund->started_at?->format('d M Y H:i') }}</strong></span>
                        <span><i class="fas fa-hourglass-end text-cyan-300 mr-1.5"></i>Batas Akhir: <strong class="text-white">{{ $metrics['window']['label'] }}</strong></span>
                    </div>
                    @if($fund->notes)
                        <p class="mt-3 text-xs sm:text-sm text-sky-100/90 bg-white/5 border border-white/10 rounded-lg px-3.5 py-2.5">
                            <i class="fas fa-sticky-note text-amber-300 mr-1.5"></i>{{ $fund->notes }}
                        </p>
                    @endif
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <a href="{{ route('admin.salary-logs.export', ['fund_id' => $fund->id]) }}"
                       class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-emerald-500/20 hover:bg-emerald-500/30 border border-emerald-400/30 text-emerald-200 text-xs font-semibold transition-all">
                        <i class="fas fa-file-csv"></i>
                        <span>Export CSV</span>
                    </a>
                    <button type="button" onclick="openEditFundModal()"
                        class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-white/10 hover:bg-white/20 border border-white/20 text-white text-xs font-semibold transition-all">
                        <i class="fas fa-edit"></i>
                        <span>Edit</span>
                    </button>
                    <form method="POST" action="{{ route('admin.salary-logs.funds.toggle-status', $fund) }}" class="inline">
                        @csrf
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg text-xs font-semibold transition-all {{ $fund->isActive() ? 'bg-amber-500/25 hover:bg-amber-500/35 text-amber-200 border border-amber-400/30' : 'bg-sky-500/25 hover:bg-sky-500/35 text-sky-200 border border-sky-400/30' }}">
                            <i class="fas {{ $fund->isActive() ? 'fa-lock' : 'fa-lock-open' }}"></i>
                            <span>{{ $fund->isActive() ? 'Tutup Sesi' : 'Buka Kembali' }}</span>
                        </button>
                    </form>
                    <form method="POST" action="{{ route('admin.salary-logs.funds.destroy', $fund) }}" class="inline"
                          onsubmit="return confirm('Hapus catatan sesi dana ini? Data pembayaran gaji staf dan log audit tidak akan terhapus.');">
                        @csrf
                        @method('DELETE')
                        <button type="submit"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-lg bg-rose-500/20 hover:bg-rose-500/35 border border-rose-400/30 text-rose-200 text-xs font-semibold transition-all">
                            <i class="fas fa-trash-alt"></i>
                            <span>Hapus</span>
                        </button>
                    </form>
                </div>
            </div>
        </div>

        {{-- KPI Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="glass-effect rounded-xl p-5">
                <p class="text-xs text-sky-200">Dana Diberikan</p>
                <p class="text-2xl font-bold text-white mt-1">
                    {{ $metrics['allocated_amount'] > 0 ? \App\Helpers\PayrollHelper::formatCurrency($metrics['allocated_amount']) : 'Penanda Sesi' }}
                </p>
                <p class="text-xs text-sky-300 mt-1">Nominal modal awal sesi ini</p>
            </div>
            <div class="glass-effect rounded-xl p-5">
                <p class="text-xs text-sky-200">Total Terpakai</p>
                <p class="text-2xl font-bold text-emerald-300 mt-1">
                    {{ \App\Helpers\PayrollHelper::formatCurrency($metrics['total_spent']) }}
                </p>
                <p class="text-xs text-sky-300 mt-1">{{ $metrics['paid_count'] }} slip gaji dibayarkan</p>
            </div>
            <div class="glass-effect rounded-xl p-5">
                @if($metrics['allocated_amount'] > 0)
                    <p class="text-xs text-sky-200">{{ $metrics['is_over_budget'] ? 'Lebih Bayar (Defisit)' : 'Sisa Dana' }}</p>
                    <p class="text-2xl font-bold mt-1 {{ $metrics['is_over_budget'] ? 'text-rose-300' : 'text-amber-200' }}">
                        {{ \App\Helpers\PayrollHelper::formatCurrency(abs($metrics['remaining'])) }}
                    </p>
                    <p class="text-xs {{ $metrics['is_over_budget'] ? 'text-rose-300' : 'text-sky-300' }} mt-1">
                        {{ $metrics['usage_percent'] }}% dari dana terpakai
                    </p>
                @else
                    <p class="text-xs text-sky-200">Pembayar Aktif</p>
                    <p class="text-2xl font-bold text-amber-200 mt-1">{{ $metrics['payer_breakdown']->count() }} Admin</p>
                    <p class="text-xs text-sky-300 mt-1">Terlibat menyalurkan gaji</p>
                @endif
            </div>
            <div class="glass-effect rounded-xl p-5">
                <p class="text-xs text-sky-200">Periode Gaji Tercakup</p>
                <p class="text-2xl font-bold text-cyan-300 mt-1">{{ $metrics['period_breakdown']->count() }} Periode</p>
                <p class="text-xs text-sky-300 mt-1">{{ $metrics['daily_breakdown']->count() }} hari pembayaran</p>
            </div>
        </div>

        {{-- Breakdown per Periode Gaji + Harian --}}
        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
            <div class="lg:col-span-2 glass-effect rounded-2xl p-5 sm:p-6">
                <h2 class="text-lg font-bold text-white mb-1 flex items-center gap-2">
                    <i class="fas fa-calendar-check text-cyan-300"></i>
                    <span>Uang Ini Dipakai Untuk Gaji Periode Tanggal Berapa Saja?</span>
                </h2>
                <p class="text-xs text-sky-200/80 mb-4">Pengelompokan otomatis dari seluruh gaji yang dibayarkan sejak {{ $fund->started_at?->format('d M Y H:i') }}.</p>

                @if($metrics['period_breakdown']->isEmpty())
                    <div class="py-8 text-center text-sky-200/70 text-sm">Belum ada gaji yang dibayarkan pada rentang sesi ini.</div>
                @else
                    <div class="space-y-3">
                        @php $totalSpentSafe = max(1, $metrics['total_spent']); @endphp
                        @foreach($metrics['period_breakdown'] as $pb)
                            @php $pct = round(($pb['total'] / $totalSpentSafe) * 100, 1); @endphp
                            <div class="rounded-xl bg-slate-900/45 border border-white/10 p-4">
                                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-2">
                                    <div>
                                        <div class="font-bold text-white text-sm">
                                            <i class="fas fa-calendar-week text-sky-400 mr-1.5"></i>Periode {{ $pb['label'] }}
                                        </div>
                                        @if(!empty($pb['payers']))
                                            <div class="text-xs text-sky-300/80 mt-0.5">Pembayar: {{ implode(', ', $pb['payers']) }}</div>
                                        @endif
                                    </div>
                                    <div class="text-left sm:text-right">
                                        <div class="text-base font-bold text-emerald-300">{{ \App\Helpers\PayrollHelper::formatCurrency($pb['total']) }}</div>
                                        <div class="text-xs text-sky-200">{{ $pb['count'] }} staf &middot; {{ $pct }}%</div>
                                    </div>
                                </div>
                                <div class="w-full h-2 rounded-full bg-white/10 overflow-hidden">
                                    <div class="h-full rounded-full bg-gradient-to-r from-cyan-400 to-emerald-400" style="width: {{ min(100, $pct) }}%"></div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <div class="glass-effect rounded-2xl p-5 sm:p-6">
                <h2 class="text-base font-bold text-white mb-3 flex items-center gap-2">
                    <i class="fas fa-calendar-day text-amber-300"></i>
                    <span>Pengeluaran per Hari Bayar</span>
                </h2>
                @if($metrics['daily_breakdown']->isEmpty())
                    <p class="text-xs text-sky-200/70 italic">Belum ada pembayaran.</p>
                @else
                    <div class="space-y-2.5">
                        @foreach($metrics['daily_breakdown'] as $day)
                            <div class="flex items-center justify-between rounded-lg bg-slate-900/45 border border-white/10 px-3.5 py-2.5 text-xs">
                                <div>
                                    <div class="font-semibold text-white">{{ $day['label'] }}</div>
                                    <div class="text-sky-300/80">{{ $day['count'] }} staf dibayar</div>
                                </div>
                                <div class="font-bold text-emerald-300">{{ \App\Helpers\PayrollHelper::formatCurrency($day['total']) }}</div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>

        {{-- Complete Paid Payrolls Table --}}
        <div class="glass-effect rounded-2xl overflow-hidden">
            <div class="px-6 py-4 bg-white/5 border-b border-white/10 flex items-center justify-between">
                <h2 class="text-base sm:text-lg font-bold text-white flex items-center gap-2">
                    <i class="fas fa-list-ul text-emerald-300"></i>
                    <span>Daftar Lengkap Staf yang Digaji ({{ $metrics['payrolls']->count() }})</span>
                </h2>
            </div>

            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-white/10 text-sm">
                    <thead class="bg-slate-900/50">
                        <tr>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-sky-200 uppercase">Tanggal Bayar</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-sky-200 uppercase">Pembayar</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-sky-200 uppercase">Staf Penerima</th>
                            <th class="px-4 py-3 text-left text-xs font-semibold text-sky-200 uppercase">Periode Gaji</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold text-sky-200 uppercase">Nominal</th>
                            <th class="px-4 py-3 text-right text-xs font-semibold text-sky-200 uppercase">Slip</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                        @forelse($metrics['payrolls'] as $payroll)
                            <tr class="hover:bg-white/5 transition-colors">
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="font-medium text-white">{{ $payroll->paid_at?->format('d M Y') }}</div>
                                    <div class="text-xs text-sky-300">{{ $payroll->paid_at?->format('H:i') }}</div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-white">
                                    {{ $payroll->paidBy?->name ?? '-' }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="font-medium text-white">{{ $payroll->user?->name ?? 'Staf Terhapus' }}</div>
                                    <div class="text-xs text-sky-300">{{ $payroll->user?->role?->display_name ?? '-' }}</div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="px-2.5 py-1 rounded-lg bg-sky-500/20 border border-sky-400/30 text-sky-100 text-xs font-semibold">
                                        {{ $payroll->period_description }}
                                    </span>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-right font-bold text-emerald-300">
                                    {{ $payroll->formatted_salary }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-right">
                                    <a href="{{ route('admin.payroll.show', $payroll) }}" class="text-xs text-sky-300 hover:text-white underline">
                                        #{{ $payroll->id }}
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="px-6 py-10 text-center text-sky-200/70">Belum ada pembayaran gaji pada sesi ini.</td>
                            </tr>
                        @endforelse
                    </tbody>
                    @if($metrics['payrolls']->isNotEmpty())
                        <tfoot class="bg-white/5">
                            <tr>
                                <td colspan="4" class="px-4 py-3.5 text-right font-bold text-white">TOTAL TERPAKAI:</td>
                                <td class="px-4 py-3.5 text-right font-bold text-lg text-emerald-300">
                                    {{ \App\Helpers\PayrollHelper::formatCurrency($metrics['total_spent']) }}
                                </td>
                                <td class="px-4 py-3.5 text-right text-xs text-sky-200">{{ $metrics['paid_count'] }} gaji</td>
                            </tr>
                        </tfoot>
                    @endif
                </table>
            </div>
        </div>

        {{-- Undone Events in Window (Transparency) --}}
        @if($undoneLogs->isNotEmpty())
            <div class="glass-effect rounded-2xl overflow-hidden border border-rose-400/30">
                <div class="px-6 py-4 bg-rose-500/15 border-b border-rose-400/25">
                    <h2 class="text-base font-bold text-rose-200 flex items-center gap-2">
                        <i class="fas fa-undo-alt"></i>
                        <span>Riwayat Pembatalan Pembayaran (Undo) di Rentang Sesi Ini ({{ $undoneLogs->count() }})</span>
                    </h2>
                    <p class="text-xs text-rose-100/80 mt-0.5">Transaksi di bawah ini dibatalkan (dikembalikan ke Pending) sehingga tidak dihitung dalam Total Terpakai di atas.</p>
                </div>
                <div class="divide-y divide-white/10">
                    @foreach($undoneLogs as $uLog)
                        <div class="px-6 py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2 text-xs">
                            <div>
                                <span class="font-semibold text-white">{{ $uLog->user?->name ?? 'Staf' }}</span>
                                <span class="text-sky-300 mx-1">&middot;</span>
                                <span class="text-sky-200">Periode {{ $uLog->period_description }}</span>
                                <div class="text-rose-200/80 mt-0.5">{{ $uLog->notes }}</div>
                            </div>
                            <div class="text-left sm:text-right whitespace-nowrap">
                                <span class="font-bold text-rose-300 line-through">{{ $uLog->formatted_amount }}</span>
                                <div class="text-sky-300/80">{{ $uLog->occurred_at?->format('d M Y H:i') }}</div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif

        {{-- Sub-Allocations Distributed by Holder --}}
        @if(isset($subCards) && $subCards->isNotEmpty())
            <div class="glass-effect rounded-2xl p-5 sm:p-6">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-4">
                    <div>
                        <h2 class="text-lg font-bold text-white">
                            <i class="fas fa-share-alt text-indigo-300 mr-2"></i>Distribusi Dana oleh {{ $fund->recipient?->name ?? 'Pemegang Dana' }} ke Player Lain ({{ $subCards->count() }})
                        </h2>
                        <p class="text-xs text-sky-200/80 mt-0.5">
                            Total dibagikan: <strong class="text-indigo-200">{{ \App\Helpers\PayrollHelper::formatCurrency($distributedAmount ?? 0) }}</strong>
                            &middot; Total terpakai penerima bagi dana: <strong class="text-emerald-300">{{ \App\Helpers\PayrollHelper::formatCurrency($subTotalSpent ?? 0) }}</strong>
                            &middot; Gabungan terpakai semua: <strong class="text-amber-200">{{ \App\Helpers\PayrollHelper::formatCurrency($metrics['total_spent'] + ($subTotalSpent ?? 0)) }}</strong>
                        </p>
                    </div>
                </div>
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                    @foreach($subCards as $sc)
                        @php
                            $sub = $sc['fund'];
                            $sm = $sc['metrics'];
                        @endphp
                        <div class="rounded-xl bg-white/5 border border-white/15 p-4 space-y-2.5">
                            <div class="flex items-start justify-between gap-2">
                                <div>
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-bold text-white text-sm">{{ $sub->recipient?->name ?? 'Player' }}</span>
                                        @if($sub->isUnreadForRecipient())
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/25 text-amber-200">Belum Dibaca</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300">Sudah Dibaca</span>
                                        @endif
                                    </div>
                                    <div class="text-[11px] text-sky-300/80 mt-0.5">
                                        Dibagikan oleh {{ $sub->allocatedBy?->name ?? '-' }} &middot; {{ $sub->started_at?->format('d M Y H:i') }}
                                    </div>
                                </div>
                                <div class="text-right">
                                    <div class="text-sm font-bold text-indigo-200">{{ \App\Helpers\PayrollHelper::formatCurrency($sub->amount) }}</div>
                                    <div class="text-[10px] text-sky-300">diberikan</div>
                                </div>
                            </div>
                            <div class="grid grid-cols-2 gap-2 text-xs">
                                <div class="rounded-lg bg-black/25 px-3 py-2">
                                    <div class="text-[10px] text-sky-300/80">Terpakai</div>
                                    <div class="font-bold text-emerald-300">{{ \App\Helpers\PayrollHelper::formatCurrency($sm['total_spent']) }} ({{ $sm['paid_count'] }} gaji)</div>
                                </div>
                                <div class="rounded-lg bg-black/25 px-3 py-2">
                                    <div class="text-[10px] text-sky-300/80">{{ $sm['is_over_budget'] ? 'Lebih Bayar' : 'Sisa' }}</div>
                                    <div class="font-bold {{ $sm['is_over_budget'] ? 'text-rose-300' : 'text-amber-200' }}">
                                        {{ $sm['allocated_amount'] > 0 ? \App\Helpers\PayrollHelper::formatCurrency(abs($sm['remaining'])) : '-' }}
                                    </div>
                                </div>
                            </div>
                            <div class="flex items-center justify-between pt-1">
                                <span class="text-[11px] text-sky-200/75 truncate max-w-[65%]">{{ $sub->notes ?? '' }}</span>
                                <a href="{{ route('admin.salary-logs.funds.show', $sub) }}" class="text-xs font-semibold text-sky-300 hover:text-white">
                                    <i class="fas fa-external-link-alt mr-1"></i>Detail Sesi
                                </a>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>
</div>

{{-- Edit Fund Modal --}}
<div id="editFundModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm hidden items-center justify-center z-50 p-4">
    <div class="bg-slate-900 rounded-2xl max-w-lg w-full border border-sky-400/30 shadow-2xl overflow-hidden">
        <div class="px-6 py-4 bg-white/5 border-b border-white/10 flex items-center justify-between">
            <h3 class="text-lg font-bold text-white"><i class="fas fa-edit text-sky-300 mr-2"></i>Edit Sesi Dana Gaji</h3>
            <button type="button" onclick="closeEditFundModal()" class="text-slate-400 hover:text-white p-1">
                <i class="fas fa-times text-lg"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('admin.salary-logs.funds.update', $fund) }}" class="p-6 space-y-4">
            @csrf
            @method('PUT')
            <div>
                <label class="block text-xs font-semibold text-sky-200 mb-1.5">Judul Sesi</label>
                <input type="text" name="title" required value="{{ old('title', $fund->title) }}"
                    class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Pemegang Dana</label>
                    <select name="recipient_id" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm">
                        <option value="" class="bg-slate-800 text-white">Semua Pembayar</option>
                        @foreach($payers as $payer)
                            <option value="{{ $payer->id }}" @selected(old('recipient_id', $fund->recipient_id) == $payer->id) class="bg-slate-800 text-white">
                                {{ $payer->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Sumber Dana</label>
                    <select name="fund_source" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm">
                        <option value="dana_gaji" @selected(old('fund_source', $fund->fund_source ?? 'dana_gaji') === 'dana_gaji') class="bg-slate-800 text-white">Dana Gaji (Reguler)</option>
                        <option value="uang_rs" @selected(old('fund_source', $fund->fund_source) === 'uang_rs') class="bg-slate-800 text-white">Uang RS (Masuk ke Reimburse)</option>
                    </select>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Rumah Sakit</label>
                    <select name="hospital" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm">
                        <option value="" class="bg-slate-800 text-white">Semua Rumah Sakit</option>
                        <option value="alta" @selected(old('hospital', $fund->hospital) === 'alta') class="bg-slate-800 text-white">Alta Hospital</option>
                        <option value="roxwood" @selected(old('hospital', $fund->hospital) === 'roxwood') class="bg-slate-800 text-white">Roxwood Hospital</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Nominal Dana ($)</label>
                    <input type="text" name="amount" value="{{ old('amount', $fund->amount) }}" inputmode="numeric"
                        class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Mulai Tanggal</label>
                    <input type="date" name="started_at" required
                        value="{{ old('started_at', $fund->started_at?->format('Y-m-d')) }}"
                        class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm">
                </div>
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Sampai Tanggal <span class="text-slate-400 font-normal">(opsional)</span></label>
                    <input type="date" name="ended_at"
                        value="{{ old('ended_at', $fund->ended_at?->format('Y-m-d')) }}"
                        class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm">
                </div>
            </div>
            <div>
                <label class="block text-xs font-semibold text-sky-200 mb-1.5">Catatan</label>
                <textarea name="notes" rows="2" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm">{{ old('notes', $fund->notes) }}</textarea>
            </div>
            <div class="flex justify-end gap-2.5 pt-2">
                <button type="button" onclick="closeEditFundModal()" class="px-4 py-2 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-sm">Batal</button>
                <button type="submit" class="px-5 py-2 rounded-lg bg-sky-500 hover:bg-sky-600 text-white text-sm font-semibold">Simpan Perubahan</button>
            </div>
        </form>
    </div>
</div>

<script>
    function openEditFundModal() {
        const modal = document.getElementById('editFundModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
    function closeEditFundModal() {
        const modal = document.getElementById('editFundModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
    document.getElementById('editFundModal')?.addEventListener('click', function (e) {
        if (e.target === this) closeEditFundModal();
    });
</script>
@endsection
