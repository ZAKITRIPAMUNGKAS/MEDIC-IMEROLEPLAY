@extends('layouts.app')

@section('title', 'Rincian Dana Gaji: ' . $fund->title)

@section('content')
<div class="relative min-h-screen py-8 px-4 sm:px-6 lg:px-8">
    <div class="absolute inset-0 bg-gradient-to-br from-sky-900 via-sky-800 to-sky-700"></div>
    <div class="absolute inset-0 bg-black bg-opacity-20"></div>

    <div class="relative max-w-6xl w-full mx-auto text-white space-y-6">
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
                <ul class="list-disc list-inside text-xs space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- Header --}}
        <div class="glass-effect rounded-2xl p-5 sm:p-7">
            <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4">
                <div>
                    <div class="flex flex-wrap items-center gap-2 mb-2">
                        @if($fund->isSubAllocation())
                            <span class="px-3 py-1 text-xs font-bold uppercase tracking-wider rounded-full bg-indigo-500/25 text-indigo-200 border border-indigo-400/40">
                                <i class="fas fa-share-alt mr-1.5"></i>Bagi Dana
                            </span>
                        @endif
                        @if($fund->isHospitalFund())
                            <span class="px-3 py-1 text-xs font-bold uppercase tracking-wider rounded-full bg-amber-500/25 text-amber-200 border border-amber-400/40">
                                <i class="fas fa-file-invoice-dollar mr-1.5"></i>Reimburse (Uang RS)
                            </span>
                        @else
                            <span class="px-3 py-1 text-xs font-bold uppercase tracking-wider rounded-full bg-sky-500/25 text-sky-200 border border-sky-400/30">
                                <i class="fas fa-hand-holding-usd mr-1.5"></i>Dana Gaji
                            </span>
                        @endif
                        @if($fund->isActive())
                            <span class="px-2.5 py-1 text-xs font-bold uppercase rounded-full bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">Aktif</span>
                        @else
                            <span class="px-2.5 py-1 text-xs font-bold uppercase rounded-full bg-slate-500/30 text-slate-200 border border-slate-400/30">Selesai</span>
                        @endif
                        <span class="px-2.5 py-1 text-xs font-semibold rounded-full bg-white/10 text-sky-100">
                            {{ $fund->hospital_label }}
                        </span>
                    </div>
                    <h1 class="text-2xl sm:text-3xl font-bold text-white">{{ $fund->title }}</h1>
                    <div class="text-sm text-sky-200 mt-1.5 flex flex-wrap gap-x-4 gap-y-1">
                        @if($fund->allocatedBy)
                            <span><i class="fas fa-user-shield mr-1 text-emerald-300"></i>Diberikan oleh: <strong class="text-white">{{ $fund->allocatedBy->name }}</strong></span>
                        @endif
                        <span><i class="fas fa-user-tie mr-1 text-amber-300"></i>Pemegang Dana: <strong class="text-white">{{ $fund->recipient?->name ?? '-' }}</strong></span>
                        <span><i class="fas fa-clock mr-1 text-sky-300"></i>Rentang: <strong class="text-white">{{ $metrics['window']['label'] }}</strong></span>
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @if($canDistribute)
                        <button type="button" onclick="openDistributeModal()"
                            class="inline-flex items-center gap-2 px-4 py-2.5 bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-600 hover:to-teal-600 text-white rounded-xl font-bold text-sm shadow-lg transition">
                            <i class="fas fa-share-alt"></i>
                            <span>Bagi Dana ke Player Lain</span>
                        </button>
                    @endif
                    @if($fund->parentFund)
                        <a href="{{ route('staff.salary-funds.show', $fund->parentFund) }}"
                           class="inline-flex items-center gap-2 px-4 py-2.5 bg-indigo-600/70 hover:bg-indigo-500 text-white rounded-xl font-medium text-sm transition">
                            <i class="fas fa-level-up-alt"></i>
                            <span>Sesi Utama</span>
                        </a>
                    @endif
                    <a href="{{ route('staff.salary-funds.index') }}"
                       class="inline-flex items-center gap-2 px-4 py-2.5 bg-slate-800/80 hover:bg-slate-700 text-white rounded-xl font-medium text-sm border border-white/10 transition">
                        <i class="fas fa-arrow-left"></i>
                        <span>Daftar Dana</span>
                    </a>
                </div>
            </div>

            @if($fund->notes)
                <div class="mt-4 p-3.5 rounded-xl bg-black/25 border border-white/10 text-sm text-sky-100">
                    <span class="font-semibold text-amber-300"><i class="fas fa-sticky-note mr-1.5"></i>Catatan:</span>
                    {{ $fund->notes }}
                </div>
            @endif

            @if($fund->isHospitalFund())
                <div class="mt-3 p-3.5 rounded-xl bg-amber-500/15 border border-amber-400/35 text-xs sm:text-sm text-amber-100 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <i class="fas fa-info-circle text-amber-300 mr-1.5"></i>
                        Sumber dana ini menggunakan <strong>Uang RS</strong> dan otomatis tercatat dalam kategori <strong>Reimburse</strong>.
                    </div>
                    @if($fund->reimbursement)
                        <span class="px-2.5 py-1 rounded-full text-xs font-bold {{ $fund->reimbursement->is_reimbursed ? 'bg-emerald-500/25 text-emerald-200 border border-emerald-400/40' : 'bg-yellow-500/25 text-yellow-200 border border-yellow-400/40' }}">
                            Status Reimburse: {{ $fund->reimbursement->is_reimbursed ? 'Sudah Direimburse' : 'Pending Reimburse' }}
                        </span>
                    @endif
                </div>
            @endif
        </div>

        {{-- Summary Cards --}}
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
            <div class="glass-effect rounded-2xl p-5">
                <div class="text-xs font-semibold uppercase tracking-wider text-sky-200/80">Nominal Diterima</div>
                <div class="text-2xl font-bold text-white mt-1.5">
                    {{ $metrics['allocated_amount'] > 0 ? \App\Helpers\PayrollHelper::formatCurrency($metrics['allocated_amount']) : 'Penanda Sesi' }}
                </div>
                <div class="text-xs text-sky-300 mt-1">{{ $fund->fund_source_label }}</div>
            </div>
            <div class="glass-effect rounded-2xl p-5">
                <div class="text-xs font-semibold uppercase tracking-wider text-sky-200/80">Dibagikan ke Lainnya</div>
                <div class="text-2xl font-bold text-indigo-300 mt-1.5">
                    {{ \App\Helpers\PayrollHelper::formatCurrency($distributedAmount) }}
                </div>
                <div class="text-xs text-sky-300 mt-1">{{ $subCards->count() }} player penerima bagi dana</div>
            </div>
            <div class="glass-effect rounded-2xl p-5">
                <div class="text-xs font-semibold uppercase tracking-wider text-sky-200/80">Dipakai Sendiri</div>
                <div class="text-2xl font-bold text-emerald-300 mt-1.5">
                    {{ \App\Helpers\PayrollHelper::formatCurrency($metrics['total_spent']) }}
                </div>
                <div class="text-xs text-sky-300 mt-1">{{ $metrics['paid_count'] }} slip gaji dibayarkan</div>
            </div>
            <div class="glass-effect rounded-2xl p-5">
                <div class="text-xs font-semibold uppercase tracking-wider text-sky-200/80">
                    {{ $remainingInHand < 0 ? 'Lebih Bayar / Bagi' : 'Sisa di Tangan' }}
                </div>
                <div class="text-2xl font-bold mt-1.5 {{ $remainingInHand < 0 ? 'text-rose-300' : 'text-amber-200' }}">
                    {{ $metrics['allocated_amount'] > 0 ? \App\Helpers\PayrollHelper::formatCurrency(abs($remainingInHand)) : '-' }}
                </div>
                <div class="text-xs text-sky-300 mt-1">
                    @if($subCards->isNotEmpty())
                        Total terpakai tim: {{ \App\Helpers\PayrollHelper::formatCurrency($metrics['total_spent'] + $subTotalSpent) }}
                    @else
                        {{ $metrics['allocated_amount'] > 0 ? $metrics['usage_percent'] . '% terpakai' : $metrics['period_breakdown']->count() . ' periode' }}
                    @endif
                </div>
            </div>
        </div>

        {{-- Sub-Allocations: Dana yang Dibagikan ke Player Lain --}}
        @if($subCards->isNotEmpty() || $canDistribute)
            <div class="glass-effect rounded-2xl p-5 sm:p-6">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-4">
                    <div>
                        <h2 class="text-lg font-bold text-white">
                            <i class="fas fa-users text-indigo-300 mr-2"></i>Distribusi Dana ke Player Lain ({{ $subCards->count() }})
                        </h2>
                        <p class="text-xs text-sky-200/80 mt-0.5">
                            Bagikan sebagian dana ke rekan lain untuk bantu membayarkan gaji — otomatis muncul di akun mereka dan terpantau oleh Administrator.
                        </p>
                    </div>
                    @if($canDistribute)
                        <button type="button" onclick="openDistributeModal()"
                            class="inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl bg-indigo-500/25 hover:bg-indigo-500/40 border border-indigo-400/40 text-indigo-100 text-xs font-bold transition self-start sm:self-center">
                            <i class="fas fa-plus"></i>
                            <span>Tambah Bagi Dana</span>
                        </button>
                    @endif
                </div>

                @if($subCards->isEmpty())
                    <div class="rounded-xl bg-black/20 border border-dashed border-white/15 p-6 text-center text-xs text-sky-200/75">
                        Belum ada dana yang dibagikan ke player lain. Klik <strong>"Bagi Dana ke Player Lain"</strong> jika ingin meneruskan sebagian dana ke rekan untuk membantu pembagian gaji.
                    </div>
                @else
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3.5">
                        @foreach($subCards as $sc)
                            @php
                                $sub = $sc['fund'];
                                $sm = $sc['metrics'];
                            @endphp
                            <div class="rounded-xl bg-white/5 border border-white/15 p-4 space-y-3">
                                <div class="flex items-start justify-between gap-2">
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-bold text-white text-sm">{{ $sub->recipient?->name ?? 'Player' }}</span>
                                            @if($sub->isUnreadForRecipient())
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-500/25 text-amber-200 border border-amber-400/30">Belum Dibaca</span>
                                            @else
                                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/20 text-emerald-300 border border-emerald-400/30">Sudah Dibaca</span>
                                            @endif
                                        </div>
                                        <div class="text-[11px] text-sky-300/80 mt-0.5">
                                            Mulai {{ $sub->started_at?->format('d M Y H:i') }} &middot; {{ $sub->hospital_label }}
                                        </div>
                                    </div>
                                    <div class="text-right">
                                        <div class="text-sm font-bold text-indigo-200">{{ \App\Helpers\PayrollHelper::formatCurrency($sub->amount) }}</div>
                                        <div class="text-[10px] text-sky-300">diberikan</div>
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 gap-2 text-xs">
                                    <div class="rounded-lg bg-black/25 px-3 py-2">
                                        <div class="text-[10px] text-sky-300/80">Sudah Dipakai</div>
                                        <div class="font-bold text-emerald-300">{{ \App\Helpers\PayrollHelper::formatCurrency($sm['total_spent']) }} ({{ $sm['paid_count'] }} gaji)</div>
                                    </div>
                                    <div class="rounded-lg bg-black/25 px-3 py-2">
                                        <div class="text-[10px] text-sky-300/80">{{ $sm['is_over_budget'] ? 'Lebih Bayar' : 'Sisa' }}</div>
                                        <div class="font-bold {{ $sm['is_over_budget'] ? 'text-rose-300' : 'text-amber-200' }}">
                                            {{ $sm['allocated_amount'] > 0 ? \App\Helpers\PayrollHelper::formatCurrency(abs($sm['remaining'])) : '-' }}
                                        </div>
                                    </div>
                                </div>

                                @if($sub->notes)
                                    <p class="text-[11px] text-sky-100/80 italic">"{{ $sub->notes }}"</p>
                                @endif

                                <div class="flex items-center justify-between pt-1">
                                    <a href="{{ route('staff.salary-funds.show', $sub) }}"
                                       class="text-xs font-semibold text-sky-300 hover:text-white transition">
                                        <i class="fas fa-eye mr-1"></i>Lihat Rincian
                                    </a>
                                    @if(auth()->user()->isAdmin())
                                        <form method="POST" action="{{ route('staff.salary-funds.sub.destroy', [$fund, $sub]) }}"
                                              onsubmit="return confirm('Hapus catatan pembagian dana ke {{ addslashes($sub->recipient?->name ?? 'player') }}?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="text-xs font-semibold text-rose-300 hover:text-rose-200 transition">
                                                <i class="fas fa-trash-alt mr-1"></i>Hapus
                                            </button>
                                        </form>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>
        @endif

        {{-- Breakdown per Periode Gaji --}}
        <div class="glass-effect rounded-2xl p-5 sm:p-6">
            <h2 class="text-lg font-bold text-white mb-4">
                <i class="fas fa-calendar-check text-sky-300 mr-2"></i>Ringkasan Pemakaian Sendiri per Periode Gaji
            </h2>
            @if($metrics['period_breakdown']->isEmpty())
                <p class="text-sm text-sky-200/75 italic">Belum ada pembayaran gaji yang tercatat langsung oleh pemegang dana ini.</p>
            @else
                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                    @foreach($metrics['period_breakdown'] as $pb)
                        <div class="rounded-xl bg-white/5 border border-white/10 p-4 flex items-center justify-between gap-3">
                            <div>
                                <div class="text-sm font-bold text-white">
                                    <i class="fas fa-calendar-week text-sky-400 mr-1.5"></i>{{ $pb['label'] }}
                                </div>
                                <div class="text-xs text-sky-200/80 mt-0.5">{{ $pb['count'] }} staf dibayarkan</div>
                            </div>
                            <div class="text-right font-bold text-emerald-300 text-base">
                                {{ \App\Helpers\PayrollHelper::formatCurrency($pb['total']) }}
                            </div>
                        </div>
                    @endforeach
                </div>
            @endif
        </div>

        {{-- Daftar Rincian Pembayaran Gaji --}}
        <div class="glass-effect rounded-2xl overflow-hidden">
            <div class="px-5 sm:px-6 py-4 border-b border-white/10 flex items-center justify-between">
                <h2 class="text-lg font-bold text-white">
                    <i class="fas fa-receipt text-emerald-300 mr-2"></i>Rincian Gaji yang Dibayarkan ({{ $metrics['paid_count'] }})
                </h2>
            </div>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-white/10 text-sm">
                    <thead class="bg-white/5 text-sky-200 text-xs uppercase tracking-wider">
                        <tr>
                            <th class="px-4 py-3 text-left">Tanggal Bayar</th>
                            <th class="px-4 py-3 text-left">Staf Penerima Gaji</th>
                            <th class="px-4 py-3 text-left">Periode Gaji</th>
                            <th class="px-4 py-3 text-right">Nominal</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/10">
                        @forelse($metrics['payrolls'] as $payroll)
                            <tr class="hover:bg-white/5">
                                <td class="px-4 py-3 whitespace-nowrap text-sky-100">
                                    {{ $payroll->paid_at?->format('d M Y H:i') ?? '-' }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <div class="font-semibold text-white">{{ $payroll->user?->name ?? 'Staf' }}</div>
                                    <div class="text-xs text-sky-300">{{ strtoupper($payroll->user?->hospital ?? 'ALTA') }}</div>
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-sky-200">
                                    {{ $payroll->period_start?->format('d M Y') }} – {{ $payroll->period_end?->format('d M Y') }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-right font-bold text-emerald-300">
                                    {{ \App\Helpers\PayrollHelper::formatCurrency((int) $payroll->calculated_salary) }}
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-6 py-10 text-center text-sky-200/70">
                                    Belum ada gaji yang dibayarkan dalam sesi dana ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

{{-- Modal: Bagi Dana ke Player Lain --}}
@if($canDistribute)
<div id="distributeModal" class="fixed inset-0 bg-black/70 backdrop-blur-sm hidden items-center justify-center z-50 p-4">
    <div class="bg-slate-900 rounded-2xl max-w-lg w-full border border-indigo-400/30 shadow-2xl overflow-hidden">
        <div class="px-6 py-4 bg-white/5 border-b border-white/10 flex items-center justify-between">
            <div>
                <h3 class="text-lg font-bold text-white"><i class="fas fa-share-alt text-indigo-300 mr-2"></i>Bagi Dana ke Player Lain</h3>
                <p class="text-xs text-sky-200/80 mt-0.5">Notifikasi &amp; rincian otomatis masuk ke akun player tujuan dan terpantau oleh Administrator.</p>
            </div>
            <button type="button" onclick="closeDistributeModal()" class="text-slate-400 hover:text-white p-1">
                <i class="fas fa-times text-lg"></i>
            </button>
        </div>

        <form method="POST" action="{{ route('staff.salary-funds.distribute', $fund) }}" class="p-6 space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-sky-200 mb-1.5">Pilih Player Penerima <span class="text-rose-400">*</span></label>
                <select name="recipient_id" required class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-indigo-400">
                    <option value="" class="bg-slate-800 text-white">-- Pilih Player --</option>
                    @foreach($eligibleRecipients as $player)
                        <option value="{{ $player->id }}" class="bg-slate-800 text-white">
                            {{ $player->name }} {{ $player->hospital ? '(' . strtoupper($player->hospital) . ')' : '' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Nominal Dibagikan ($) <span class="text-rose-400">*</span></label>
                    <input type="text" name="amount" required inputmode="numeric" placeholder="Contoh: 250000"
                        class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm placeholder-slate-400 focus:ring-2 focus:ring-indigo-400">
                    @if($metrics['allocated_amount'] > 0)
                        <p class="text-[11px] text-amber-200/85 mt-1">Sisa di tangan saat ini: {{ \App\Helpers\PayrollHelper::formatCurrency(max(0, $remainingInHand)) }}</p>
                    @endif
                </div>
                <div>
                    <label class="block text-xs font-semibold text-sky-200 mb-1.5">Rumah Sakit</label>
                    <select name="hospital" class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm">
                        <option value="" @selected(!$fund->hospital) class="bg-slate-800 text-white">Semua Rumah Sakit</option>
                        <option value="alta" @selected($fund->hospital === 'alta') class="bg-slate-800 text-white">Alta Hospital</option>
                        <option value="roxwood" @selected($fund->hospital === 'roxwood') class="bg-slate-800 text-white">Roxwood Hospital</option>
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-semibold text-sky-200 mb-1.5">Mulai Tanggal</label>
                <input type="date" name="started_at" value="{{ $fund->isActive() ? now()->format('Y-m-d') : ($fund->started_at?->format('Y-m-d') ?? now()->format('Y-m-d')) }}"
                    class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm">
            </div>

            <div>
                <label class="block text-xs font-semibold text-sky-200 mb-1.5">Catatan (opsional)</label>
                <textarea name="notes" rows="2" placeholder="Contoh: Bantu bayar gaji staf Roxwood minggu ini..."
                    class="w-full bg-white/10 text-white border border-white/20 rounded-lg px-3.5 py-2.5 text-sm placeholder-slate-400"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-2">
                <button type="button" onclick="closeDistributeModal()"
                    class="px-4 py-2.5 rounded-lg bg-slate-700 hover:bg-slate-600 text-white text-sm font-medium transition">
                    Batal
                </button>
                <button type="submit"
                    class="px-5 py-2.5 rounded-lg bg-gradient-to-r from-indigo-500 to-sky-500 hover:from-indigo-600 hover:to-sky-600 text-white text-sm font-semibold shadow-lg transition">
                    <i class="fas fa-paper-plane mr-1.5"></i>Bagikan Sekarang
                </button>
            </div>
        </form>
    </div>
</div>

<script>
    function openDistributeModal() {
        const modal = document.getElementById('distributeModal');
        modal.classList.remove('hidden');
        modal.classList.add('flex');
    }
    function closeDistributeModal() {
        const modal = document.getElementById('distributeModal');
        modal.classList.add('hidden');
        modal.classList.remove('flex');
    }
    document.getElementById('distributeModal')?.addEventListener('click', function (e) {
        if (e.target === this) closeDistributeModal();
    });
</script>
@endif
@endsection
