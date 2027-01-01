@extends('layouts.app')

@section('title', 'Daftar Formulir - Portal Medis')

@section('content')
<div class="relative min-h-screen py-8 px-4 sm:px-6 lg:px-8">
    <div class="absolute inset-0 bg-gradient-to-br from-sky-900 via-sky-800 to-sky-700"></div>
    <div class="absolute inset-0 bg-black bg-opacity-20"></div>

    @if((optional(auth()->user()->role)->level ?? 0) < 2 && !auth()->user()->isAdmin())
        <div class="relative max-w-4xl w-full mx-auto mt-20 text-center">
            <div class="backdrop-blur-xl border-2 border-red-400/60 rounded-2xl shadow-2xl p-8 md:p-12 bg-red-900/40">
                <div class="w-24 h-24 bg-red-500/20 rounded-full flex items-center justify-center mx-auto mb-6 animate-pulse">
                    <i class="fas fa-lock text-red-400 text-5xl"></i>
                </div>
                <h1 class="text-3xl md:text-4xl font-bold text-white mb-4">Akses Ditolak</h1>
                <p class="text-red-200 text-lg md:text-xl mb-8">
                    Maaf, Anda tidak memiliki akses untuk melihat halaman ini.<br>
                    Halaman ini hanya dapat diakses oleh Staff Co-ass (Level 2) ke atas.
                </p>
                <a href="{{ route('staff.dashboard') }}" class="inline-flex items-center px-6 py-3 bg-red-600 hover:bg-red-700 text-white font-bold rounded-xl transition-all duration-300 transform hover:scale-105 shadow-lg">
                    <i class="fas fa-arrow-left mr-2"></i>Kembali ke Dashboard
                </a>
            </div>
        </div>
    @else
        <div class="relative max-w-7xl w-full mx-auto">
            <!-- Header Section -->
            <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-2xl shadow-2xl p-6 md:p-8 mb-6" style="background-color: rgba(7, 89, 133, 0.9);">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-6">
                    <div class="mb-4 sm:mb-0">
                        <h1 class="text-3xl md:text-4xl font-bold text-white mb-2">Daftar Formulir Medis</h1>
                        <p class="text-sky-200 text-lg">Kelola semua formulir dari pemain dan publik</p>
                    </div>
                    <div class="flex items-center gap-4">
                        <div class="text-right">
                            <p class="text-gray-300 text-sm">Total Formulir</p>
                            <p class="text-2xl font-bold text-white">{{ $forms->total() }}</p>
                        </div>
                    </div>
                </div>

                <!-- Filter Section -->
                <form method="GET" action="{{ route('staff.forms') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5 items-center">
                    <div>
                        <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama karakter atau deskripsi..." class="w-full bg-slate-900/75 text-white placeholder-slate-400 border border-sky-400/35 rounded-xl px-4 py-3 focus:ring-2 focus:ring-sky-500 focus:border-sky-500 text-sm font-medium shadow-md transition-all duration-200">
                    </div>
                    <div>
                        <select name="status" class="w-full bg-slate-900/75 text-white border border-sky-400/35 rounded-xl px-4 py-3 focus:ring-2 focus:ring-sky-500 focus:border-sky-500 text-sm font-medium shadow-md transition-all duration-200">
                            <option value="" class="bg-slate-800 text-slate-300">Semua Status</option>
                            <option value="pending" class="bg-slate-800 text-slate-300" {{ request('status') == 'pending' ? 'selected' : '' }}>Pending</option>
                            <option value="approved" class="bg-slate-800 text-slate-300" {{ request('status') == 'approved' ? 'selected' : '' }}>Approved</option>
                            <option value="rejected" class="bg-slate-800 text-slate-300" {{ request('status') == 'rejected' ? 'selected' : '' }}>Rejected</option>
                        </select>
                    </div>
                    <div>
                        <select name="type" class="w-full bg-slate-900/75 text-white border border-sky-400/35 rounded-xl px-4 py-3 focus:ring-2 focus:ring-sky-500 focus:border-sky-500 text-sm font-medium shadow-md transition-all duration-200">
                            <option value="" class="bg-slate-800 text-slate-300">Jenis Surat</option>
                            @if(auth()->user()->isAdmin() || (optional(auth()->user()->role)->level ?? 0) >= 3)
                                <option value="janji_temu" class="bg-slate-800 text-slate-300" {{ request('type') == 'janji_temu' ? 'selected' : '' }}>Janji Temu</option>
                            @endif
                            
                            @if(auth()->user()->isAdmin() || (optional(auth()->user()->role)->level ?? 0) >= 2)
                                <option value="surat_kesehatan" class="bg-slate-800 text-slate-300" {{ request('type') == 'surat_kesehatan' ? 'selected' : '' }}>Surat Kesehatan</option>
                                <option value="tes_psikologi" class="bg-slate-800 text-slate-300" {{ request('type') == 'tes_psikologi' ? 'selected' : '' }}>Tes Psikologi</option>
                            @endif
                            
                            @if(auth()->user()->isAdmin() || (optional(auth()->user()->role)->level ?? 0) >= 3)
                                <option value="operasi_plastik" class="bg-slate-800 text-slate-300" {{ request('type') == 'operasi_plastik' ? 'selected' : '' }}>Operasi Plastik</option>
                            @endif
                        </select>
                    </div>
                    <div>
                        <select name="category" class="w-full bg-slate-900/75 text-white border border-sky-400/35 rounded-xl px-4 py-3 focus:ring-2 focus:ring-sky-500 focus:border-sky-500 text-sm font-medium shadow-md transition-all duration-200">
                            <option value="" class="bg-slate-800 text-slate-300">Semua Kategori</option>
                            <option value="konsultasi" class="bg-slate-800 text-slate-300" {{ request('category') == 'konsultasi' ? 'selected' : '' }}>Konsultasi</option>
                            <option value="pemeriksaan" class="bg-slate-800 text-slate-300" {{ request('category') == 'pemeriksaan' ? 'selected' : '' }}>Pemeriksaan</option>
                            @if(auth()->user()->isAdmin() || (optional(auth()->user()->role)->level ?? 0) >= 3)
                                <option value="janji_temu" class="bg-slate-800 text-slate-300" {{ request('category') == 'janji_temu' ? 'selected' : '' }}>Janji Temu</option>
                            @endif
                            <option value="karakter_kill" class="bg-slate-800 text-slate-300" {{ request('category') == 'karakter_kill' ? 'selected' : '' }}>Karakter Kill</option>
                        </select>
                    </div>
                    <div class="flex gap-2">
                        <button type="submit" class="flex-1 inline-flex items-center justify-center bg-gradient-to-r from-sky-500 to-cyan-500 text-white py-3 px-4 rounded-xl font-semibold text-sm hover:from-sky-600 hover:to-cyan-600 transition-all duration-200 shadow-lg">
                            <i class="fas fa-search mr-2"></i>Filter
                        </button>
                        <a href="{{ route('staff.forms') }}" class="flex-1 inline-flex items-center justify-center bg-slate-800/80 text-white py-3 px-4 rounded-xl font-medium text-sm hover:bg-slate-700 transition-all duration-200 border border-sky-400/35 shadow-md">
                            <i class="fas fa-times mr-2"></i>Reset
                        </a>
                    </div>
                </form>
            </div>

            <!-- Stats Cards -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-6">
                <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-xl shadow-2xl p-6" style="background-color: rgba(7, 89, 133, 0.9);">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-amber-500/20 rounded-lg flex items-center justify-center mr-4">
                            <i class="fas fa-clock text-amber-400 text-xl"></i>
                        </div>
                        <div>
                            <p class="text-gray-300 text-sm">Pending</p>
                            <p class="text-2xl font-bold text-white">{{ $stats['pending'] }}</p>
                        </div>
                    </div>
                </div>
                
                <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-xl shadow-2xl p-6" style="background-color: rgba(7, 89, 133, 0.9);">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-sky-500/20 rounded-lg flex items-center justify-center mr-4">
                            <i class="fas fa-check-circle text-sky-400 text-xl"></i>
                        </div>
                        <div>
                            <p class="text-gray-300 text-sm">Approved</p>
                            <p class="text-2xl font-bold text-white">{{ $stats['approved'] }}</p>
                        </div>
                    </div>
                </div>
                
                <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-xl shadow-2xl p-6" style="background-color: rgba(7, 89, 133, 0.9);">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-red-500/20 rounded-lg flex items-center justify-center mr-4">
                            <i class="fas fa-times-circle text-red-400 text-xl"></i>
                        </div>
                        <div>
                            <p class="text-gray-300 text-sm">Rejected</p>
                            <p class="text-2xl font-bold text-white">{{ $stats['rejected'] }}</p>
                        </div>
                    </div>
                </div>
                
                <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-xl shadow-2xl p-6" style="background-color: rgba(7, 89, 133, 0.9);">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-cyan-500/20 rounded-lg flex items-center justify-center mr-4">
                            <i class="fas fa-chart-line text-cyan-400 text-xl"></i>
                        </div>
                        <div>
                            <p class="text-gray-300 text-sm">Hari Ini</p>
                            <p class="text-2xl font-bold text-white">{{ $stats['today'] }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Forms List -->
            <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-2xl shadow-2xl overflow-hidden" style="background-color: rgba(7, 89, 133, 0.9);">
                <div class="px-6 py-4 border-b-2 border-sky-400/50" style="background-color: rgba(14, 165, 233, 0.3);">
                    <h3 class="text-xl font-bold text-white flex items-center">
                        <i class="fas fa-list mr-2 text-sky-400"></i>Daftar Formulir
                    </h3>
                </div>
                <div class="overflow-x-auto">
                    <table class="min-w-full">
                        <thead class="border-b-2 border-sky-400/50" style="background-color: rgba(14, 165, 233, 0.4);">
                            <tr>
                                <th class="px-6 py-4 text-left text-xs font-bold text-sky-200 uppercase tracking-wider">Formulir</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-sky-200 uppercase tracking-wider">Status</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-sky-200 uppercase tracking-wider">Diproses Oleh</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-sky-200 uppercase tracking-wider">Tanggal</th>
                                <th class="px-6 py-4 text-left text-xs font-bold text-sky-200 uppercase tracking-wider">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-sky-400/30">
                            @forelse($forms as $form)
                                <tr class="hover:bg-sky-700/40 transition-colors border-b border-sky-400/30">
                                    <td class="px-6 py-4">
                                        <div class="flex items-center">
                                            <div class="w-12 h-12 bg-gradient-to-br from-blue-500 to-cyan-500 rounded-lg flex items-center justify-center mr-4">
                                                <i class="fas fa-file-medical text-white text-lg"></i>
                                            </div>
                                            <div>
                                                <p class="text-white font-semibold text-lg">{{ $form->character_name }}</p>
                                                <p class="text-gray-300 text-sm">
                                                    @if($form->form_type === 'janji_temu' && is_array($form->form_data) && !empty($form->form_data['poli']))
                                                        Poli {{ ucwords(str_replace(['_', '-'], ' ', $form->form_data['poli'])) }}
                                                    @else
                                                        {{ Str::of($form->form_type)->replace('_',' ')->title() }}
                                                    @endif
                                                    @if($form->form_type === 'tes_psikologi')
                                                        @php
                                                            $data = is_array($form->form_data ?? null) ? $form->form_data : [];
                                                            $answers = [];
                                                            $hasAny = false;
                                                            for ($i = 1; $i <= 10; $i++) {
                                                                $key = 'stress' . $i;
                                                                $raw = $data[$key] ?? null;
                                                                if ($raw !== null && $raw !== '') { $hasAny = true; }
                                                                $val = is_numeric($raw) ? (int)$raw : 0;
                                                                if (in_array($i, [4,5,7,9], true)) { $val = 4 - $val; }
                                                                $answers[] = $val;
                                                            }
                                                            $total = array_sum($answers);
                                                            $level = $total <= 13 ? 'Rendah' : ($total <= 26 ? 'Sedang' : 'Tinggi');
                                                            $cls = [
                                                                'Rendah' => 'bg-green-500/20 text-green-300 border border-green-500/30',
                                                                'Sedang' => 'bg-yellow-500/20 text-yellow-300 border border-yellow-500/30',
                                                                'Tinggi' => 'bg-red-500/20 text-red-300 border border-red-500/30',
                                                            ][$level] ?? 'bg-white/10 text-white border border-white/20';
                                                        @endphp
                                                        @if($hasAny)
                                                            <span class="ml-2 px-2 py-0.5 rounded-full text-[11px] font-bold align-middle {{ $cls }}">Stres: {{ $level }} ({{ $total }})</span>
                                                        @endif
                                                    @endif
                                                </p>
                                                <p class="text-gray-400 text-xs max-w-md truncate" title="{{ $form->description }}">{{ $form->description }}</p>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        @php
                                            $isAppointment = in_array($form->form_type, ['janji_temu', 'poli_umum', 'penyakit_dalam', 'spesialis_anak', 'spesialis_bedah', 'spesialis_mata', 'spesialis_saraf', 'spesialis_urologi', 'spesialis_tht', 'spesialis_ortopedi']);
                                        @endphp
                                        
                                        @if($form->status === 'pending')
                                            <div class="inline-flex items-center px-3 py-1 bg-yellow-500/20 text-yellow-300 rounded-full text-sm font-medium border border-yellow-500/30">
                                                <i class="fas fa-clock mr-2"></i>Pending
                                            </div>
                                        @elseif($form->status === 'approved')
                                            <div class="inline-flex items-center px-3 py-1 bg-green-500/20 text-green-300 rounded-full text-sm font-medium border border-green-500/30">
                                                <i class="fas fa-check-circle mr-2"></i>{{ $isAppointment ? 'Sudah Ditemui' : 'Approved' }}
                                            </div>
                                        @elseif($form->status === 'cancelled')
                                            <div class="inline-flex items-center px-3 py-1 bg-slate-500/20 text-slate-300 rounded-full text-sm font-medium border border-slate-500/30">
                                                <i class="fas fa-ban mr-2"></i>Dibatalkan
                                            </div>
                                        @else
                                            <div class="inline-flex items-center px-3 py-1 bg-red-500/20 text-red-300 rounded-full text-sm font-medium border border-red-500/30">
                                                <i class="fas fa-times-circle mr-2"></i>{{ $isAppointment ? 'Tolak Formulir' : 'Rejected' }}
                                            </div>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4">
                                        @if($form->processedBy && $form->status !== 'pending')
                                            <div class="flex flex-col">
                                                <span class="font-semibold text-white">{{ $form->processedBy->name }}</span>
                                                @if($form->processed_at)
                                                    <span class="text-xs text-sky-400">{{ $form->processed_at->format('d/m/Y H:i') }}</span>
                                                @endif
                                            </div>
                                        @else
                                            <span class="text-slate-400">-</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4">
                                        <div>
                                            <p class="text-white font-medium">{{ $form->created_at->format('d M Y') }}</p>
                                            <p class="text-gray-400 text-sm">{{ $form->created_at->setTimezone('Asia/Jakarta')->format('H:i') }} WIB</p>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4">
                                        @php
                                            $canApprove = $form->status === 'pending' && $user->canApproveForm($form->form_type);
                                        @endphp
                                        <div class="flex flex-col sm:flex-row flex-wrap gap-2">
                                            <a href="{{ route('staff.forms.show', $form->id) }}" class="inline-flex items-center justify-center px-3 py-2 bg-gradient-to-r from-sky-500 to-cyan-500 text-white text-xs sm:text-sm font-bold rounded-xl hover:from-sky-600 hover:to-cyan-600 transition-all duration-300 transform hover:scale-105 shadow-lg">
                                                <i class="fas fa-eye mr-2"></i>Lihat
                                            </a>
                                            @if($form->form_type === 'operasi_plastik')
                                                <button type="button"
                                                    onclick="copyOplasStatement(this)"
                                                    data-statement="{{ $form->buildOplasStatementText($user->name ?? null) }}"
                                                    class="inline-flex items-center justify-center px-3 py-2 bg-gradient-to-r from-purple-500 to-indigo-500 text-white text-xs sm:text-sm font-bold rounded-xl hover:from-purple-600 hover:to-indigo-600 transition-all duration-300 transform hover:scale-105 shadow-lg"
                                                    title="Copy Surat Pernyataan Operasi Plastik untuk FiveM">
                                                    <i class="fas fa-copy mr-2"></i><span>Copy Surat</span>
                                                </button>
                                            @endif
                                            
                                            @if($form->status === 'pending')
                                                @if($canApprove)
                                                    <form method="POST" action="{{ route('staff.forms.approve', $form->id) }}" onsubmit="return confirm('{{ $isAppointment ? 'Yakin ingin menandai janji temu sudah ditemui?' : 'Yakin ingin menyetujui formulir ini?' }}');" class="inline">
                                                        @csrf
                                                        <button class="w-full inline-flex items-center justify-center px-3 py-2 bg-gradient-to-r from-green-500 to-emerald-500 text-white text-xs sm:text-sm font-bold rounded-xl hover:from-green-600 hover:to-emerald-600 transition-all duration-300 transform hover:scale-105 shadow-lg">
                                                            <i class="fas fa-check mr-2"></i>{{ $isAppointment ? 'Sudah Ditemui' : 'Setujui' }}
                                                        </button>
                                                    </form>
                                                @else
                                                    <button disabled class="w-full inline-flex items-center justify-center px-3 py-2 bg-gray-500/50 text-gray-300 text-xs sm:text-sm font-bold rounded-xl cursor-not-allowed opacity-60" title="Level role Anda tidak mencukupi untuk menyetujui formulir ini">
                                                        <i class="fas fa-lock mr-2"></i>{{ $isAppointment ? 'Sudah Ditemui' : 'Setujui' }}
                                                    </button>
                                                @endif
                                                
                                                <form method="POST" action="{{ route('staff.forms.reject', $form->id) }}" onsubmit="return confirm('Yakin ingin menolak formulir ini?');" class="inline">
                                                    @csrf
                                                    <button class="w-full inline-flex items-center justify-center px-3 py-2 bg-gradient-to-r from-red-500 to-pink-500 text-white text-xs sm:text-sm font-bold rounded-xl hover:from-red-600 hover:to-pink-600 transition-all duration-300 transform hover:scale-105 shadow-lg">
                                                        <i class="fas fa-times mr-2"></i>Tolak
                                                    </button>
                                                </form>

                                                <form method="POST" action="{{ route('staff.forms.cancel', $form->id) }}" onsubmit="return confirm('Yakin ingin membatalkan formulir ini? (Sesi/Antrian akan hangus)');" class="inline mt-2 sm:mt-0">
                                                    @csrf
                                                    <button class="w-full inline-flex items-center justify-center px-3 py-2 bg-gradient-to-r from-slate-500 to-gray-500 text-white text-xs sm:text-sm font-bold rounded-xl hover:from-slate-600 hover:to-gray-600 transition-all duration-300 transform hover:scale-105 shadow-lg">
                                                        <i class="fas fa-ban mr-2"></i>Batalkan
                                                    </button>
                                                </form>
                                            @else
                                                <div class="flex flex-col gap-2">
                                                    @if($form->processed_at && $form->processed_at->diffInMinutes(now()) <= 60)
                                                        <form method="POST" action="{{ route('staff.forms.undo', $form->id) }}" onsubmit="return confirm('Yakin ingin membatalkan aksi dan mengembalikan ke status Pending?');" class="inline">
                                                            @csrf
                                                            <button class="w-full inline-flex items-center justify-center px-3 py-2 bg-gradient-to-r from-amber-500 to-orange-500 text-white text-xs sm:text-sm font-bold rounded-xl hover:from-amber-600 hover:to-orange-600 transition-all duration-300 transform hover:scale-105 shadow-lg">
                                                                <i class="fas fa-undo mr-2"></i>Batalkan Aksi
                                                            </button>
                                                        </form>
                                                    @else
                                                        <span class="text-sky-300 font-medium text-sm">Selesai</span>
                                                    @endif
                                                </div>
                                            @endif
                                        </div>
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="5" class="px-6 py-12 text-center">
                                        <div class="flex flex-col items-center">
                                            <div class="w-16 h-16 bg-gray-500/20 rounded-full flex items-center justify-center mb-4">
                                                <i class="fas fa-inbox text-gray-400 text-2xl"></i>
                                            </div>
                                            <p class="text-gray-300 text-lg font-medium">Belum ada formulir</p>
                                            <p class="text-gray-400 text-sm">Formulir yang masuk akan muncul di sini</p>
                                        </div>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                
                @if($forms->hasPages())
                    <div class="px-6 py-4 border-t-2 border-sky-400/50" style="background-color: rgba(14, 165, 233, 0.3);">
                        <div class="flex items-center justify-between">
                            <div class="text-sm text-gray-300">
                                Menampilkan {{ $forms->firstItem() }} - {{ $forms->lastItem() }} dari {{ $forms->total() }} formulir
                            </div>
                            <div class="flex items-center space-x-2">
                                {{ $forms->appends(request()->query())->links() }}
                            </div>
                        </div>
                    </div>
                @endif
            </div>
        </div>
    @endif
</div>

@push('scripts')
<script>
    function copyOplasStatement(btn) {
        const text = btn.getAttribute('data-statement') || '';
        const span = btn.querySelector('span');
        const originalText = span ? span.textContent : 'Copy Surat';

        const onCopied = () => {
            if (span) span.textContent = 'Tersalin!';
            btn.classList.add('ring-2', 'ring-emerald-300');
            setTimeout(() => {
                if (span) span.textContent = originalText;
                btn.classList.remove('ring-2', 'ring-emerald-300');
            }, 1800);
        };

        if (navigator.clipboard && window.isSecureContext) {
            navigator.clipboard.writeText(text).then(onCopied).catch(() => fallbackCopyOplas(text, onCopied));
        } else {
            fallbackCopyOplas(text, onCopied);
        }
    }

    function fallbackCopyOplas(text, onCopied) {
        const ta = document.createElement('textarea');
        ta.value = text;
        ta.style.position = 'fixed';
        ta.style.opacity = '0';
        document.body.appendChild(ta);
        ta.focus();
        ta.select();
        try {
            document.execCommand('copy');
            onCopied();
        } catch (e) {
            alert('Gagal menyalin otomatis. Silakan buka Detail Formulir untuk menyalin manual.');
        }
        document.body.removeChild(ta);
    }

    // Auto-sync Jenis Surat dan Kategori dropdown
    document.addEventListener('DOMContentLoaded', function() {
        const typeSelect = document.querySelector('select[name="type"]');
        const categorySelect = document.querySelector('select[name="category"]');
        
        if (typeSelect && categorySelect) {
            typeSelect.addEventListener('change', function() {
                if (this.value === 'janji_temu') {
                    // Set kategori ke janji_temu jika opsi tersedia
                    const janjiTemuOption = categorySelect.querySelector('option[value="janji_temu"]');
                    if (janjiTemuOption) {
                        categorySelect.value = 'janji_temu';
                    }
                }
            });
        }
    });
</script>
@endpush

@endsection