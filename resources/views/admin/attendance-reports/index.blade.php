@extends('layouts.app')

@section('title', 'Laporan Absensi - Portal Medis MPK-BA')

@section('content')
    <div class="relative min-h-screen py-8 px-4 sm:px-6 lg:px-8">
        <div class="absolute inset-0 bg-gradient-to-br from-sky-900 via-sky-800 to-sky-700"></div>
        <div class="absolute inset-0 bg-black bg-opacity-20"></div>

        <div class="relative max-w-7xl w-full mx-auto text-white">
            <!-- Header Section -->
            <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-2xl shadow-2xl p-4 sm:p-6 md:p-8 mb-6 sm:mb-8"
                style="background-color: rgba(7, 89, 133, 0.9);">
                <div class="flex flex-col space-y-4 sm:space-y-0 sm:flex-row sm:items-center justify-between mb-6">
                    <div class="mb-4 sm:mb-0">
                        <h1 class="text-2xl sm:text-3xl md:text-4xl font-bold text-white mb-2">Laporan Absensi</h1>
                        <p class="text-sky-200 text-base sm:text-lg">Lihat dan download rekapan absensi staf</p>
                        @if(!auth()->user()->hasPermission('manage_attendance_advanced'))
                            <span class="inline-flex items-center px-3 py-1 mt-2 bg-yellow-500/20 text-yellow-300 rounded-full text-xs font-medium border border-yellow-500/30">
                                <i class="fas fa-eye mr-1"></i> Mode View-Only
                            </span>
                        @endif
                    </div>
                    <div class="flex flex-col sm:flex-row items-start sm:items-center gap-4">
                        <div class="text-right">
                            <p class="text-gray-300 text-sm">Total Data</p>
                            <p class="text-xl sm:text-2xl font-bold text-white">{{ $attendances->count() }}</p>
                        </div>
                        @if(auth()->user()->hasPermission('manage_attendance_advanced'))
                        <button type="button" onclick="openDiscordPullModal()"
                            class="w-full sm:w-auto inline-flex items-center justify-center px-4 sm:px-5 py-3 bg-gradient-to-r from-indigo-500 to-violet-600 hover:from-indigo-600 hover:to-violet-700 text-white rounded-lg font-semibold transition-all duration-300 shadow-lg border border-indigo-300/40">
                            <i class="fab fa-discord mr-2 text-lg"></i><span>Pulihkan dari Discord</span>
                        </button>
                        <button onclick="openManualEntryModal()"
                            class="w-full sm:w-auto inline-flex items-center justify-center px-4 sm:px-6 py-3 bg-gradient-to-r from-blue-500 to-cyan-500 hover:from-blue-600 hover:to-cyan-600 text-white rounded-lg font-semibold transition-all duration-300 shadow-lg">
                            <i class="fas fa-plus mr-2"></i><span class="hidden xs:inline">Tambah Manual</span><span
                                class="xs:hidden">Tambah</span>
                        </button>
                        @endif
                        <a href="{{ route('admin.attendance-reports.index', array_merge(request()->query(), ['export' => 'csv'])) }}"
                            class="w-full sm:w-auto inline-flex items-center justify-center px-4 sm:px-6 py-3 bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600 text-white rounded-lg font-semibold transition-all duration-300 shadow-lg">
                            <i class="fas fa-download mr-2"></i><span class="hidden xs:inline">Download CSV</span><span
                                class="xs:hidden">Download</span>
                        </a>
                    </div>
                </div>

                <!-- Filter Section -->
                <form method="GET" action="{{ route('admin.attendance-reports.index') }}"
                    class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-300 mb-2">Tanggal Mulai</label>
                        <input type="date" name="date_from" value="{{ $filters['date_from'] ?? '' }}"
                            class="w-full bg-white/30 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400 text-sm shadow-xl">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-300 mb-2">Tanggal Selesai</label>
                        <input type="date" name="date_to" value="{{ $filters['date_to'] ?? '' }}"
                            class="w-full bg-white/30 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400 text-sm shadow-xl">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-300 mb-2">Cari Staf</label>
                        <input type="text" name="q" value="{{ request('q') }}" placeholder="Nama staf..."
                            class="w-full bg-white/30 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400 text-sm shadow-xl">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-300 mb-2">Status</label>
                        <select name="clock_in_only"
                            class="w-full bg-white/30 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400 appearance-none text-sm shadow-xl">
                            <option value="" class="bg-slate-800 text-slate-100">Semua</option>
                            <option value="1" @selected(request('clock_in_only') == '1') class="bg-slate-800 text-slate-100">
                                Hanya yang Masih Clock In</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-300 mb-2">Hospital</label>
                        <select name="hospital"
                            class="w-full bg-white/30 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400 appearance-none text-sm shadow-xl">
                            <option value="" class="bg-slate-800 text-slate-100">Semua Hospital</option>
                            <option value="alta" @selected(request('hospital') == 'alta') class="bg-slate-800 text-slate-100">
                                Alta Hospital</option>
                            <option value="roxwood" @selected(request('hospital') == 'roxwood') class="bg-slate-800 text-slate-100">
                                Roxwood Hospital</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2 lg:col-span-1 flex gap-2">
                        <button type="submit"
                            class="flex-1 inline-flex items-center justify-center px-4 py-3 bg-gradient-to-r from-sky-500 to-cyan-500 hover:from-sky-600 hover:to-cyan-600 text-white rounded-lg font-semibold transition-all duration-300 text-sm">
                            <i class="fas fa-search mr-2"></i><span class="hidden xs:inline">Filter</span>
                        </button>
                        <a href="{{ route('admin.attendance-reports.index') }}"
                            class="inline-flex items-center justify-center px-4 py-3 bg-white/30 text-white rounded-lg border-2 border-sky-400/40 hover:bg-white/40 transition-all duration-300 shadow-xl">
                            <i class="fas fa-times"></i>
                        </a>
                    </div>
                </form>
            </div>

            <!-- Auto-Refresh Bar -->
            <div class="backdrop-blur-xl border-2 border-sky-400/40 rounded-xl shadow-lg p-3 mb-6 flex flex-col sm:flex-row items-center justify-between gap-3"
                style="background-color: rgba(7, 89, 133, 0.7);" id="autoRefreshBar">
                <div class="flex items-center gap-3">
                    <div class="w-8 h-8 bg-sky-500/20 rounded-lg flex items-center justify-center">
                        <i class="fas fa-sync-alt text-sky-400 text-sm" id="refreshIcon"></i>
                    </div>
                    <div>
                        <p class="text-white text-sm font-medium">Auto-Refresh Aktif</p>
                        <p class="text-sky-300 text-xs" id="refreshCountdown">Update berikutnya dalam 60:00</p>
                    </div>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-gray-400 text-xs hidden sm:inline" id="lastRefreshed">Terakhir: {{ now()->setTimezone('Asia/Jakarta')->format('H:i:s') }} WIB</span>
                    <button onclick="manualRefresh()" 
                        class="inline-flex items-center px-4 py-2 bg-sky-500/20 hover:bg-sky-500/30 text-sky-300 hover:text-white rounded-lg text-sm font-medium border border-sky-500/30 hover:border-sky-400/50 transition-all duration-200">
                        <i class="fas fa-redo mr-2"></i>Refresh Sekarang
                    </button>
                </div>
            </div>

            <!-- Summary Statistics -->
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-2xl shadow-2xl p-6"
                    style="background-color: rgba(7, 89, 133, 0.9);">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-blue-500/20 rounded-lg flex items-center justify-center mr-4">
                            <i class="fas fa-calendar-day text-blue-400 text-xl"></i>
                        </div>
                        <div>
                            <p class="text-gray-300 text-sm">Total Hari Kerja</p>
                            <p class="text-2xl font-bold text-white">{{ $summary['total_days'] }}</p>
                        </div>
                    </div>
                </div>

                <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-2xl shadow-2xl p-6"
                    style="background-color: rgba(7, 89, 133, 0.9);">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-green-500/20 rounded-lg flex items-center justify-center mr-4">
                            <i class="fas fa-clock text-green-400 text-xl"></i>
                        </div>
                        <div>
                            <p class="text-gray-300 text-sm">Total Jam Kerja</p>
                            <p class="text-2xl font-bold text-white">
                                {{ \App\Helpers\TimeHelper::formatDuration($summary['total_hours']) }}</p>
                        </div>
                    </div>
                </div>

                <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-2xl shadow-2xl p-6"
                    style="background-color: rgba(7, 89, 133, 0.9);">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-yellow-500/20 rounded-lg flex items-center justify-center mr-4">
                            <i class="fas fa-chart-line text-yellow-400 text-xl"></i>
                        </div>
                        <div>
                            <p class="text-gray-300 text-sm">Rata-rata/Hari</p>
                            <p class="text-2xl font-bold text-white">
                                {{ \App\Helpers\TimeHelper::formatDuration($summary['average_hours']) }}</p>
                        </div>
                    </div>
                </div>

                <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-2xl shadow-2xl p-6"
                    style="background-color: rgba(7, 89, 133, 0.9);">
                    <div class="flex items-center">
                        <div class="w-12 h-12 bg-purple-500/20 rounded-lg flex items-center justify-center mr-4">
                            <i class="fas fa-users text-purple-400 text-xl"></i>
                        </div>
                        <div>
                            <p class="text-gray-300 text-sm">Staf Aktif</p>
                            <p class="text-2xl font-bold text-white">{{ $summary['user_stats']->count() }}</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Tab Navigation -->
            <div class="backdrop-blur-xl border-2 border-sky-400/60 rounded-2xl shadow-2xl mb-8"
                style="background-color: rgba(7, 89, 133, 0.9);">
                <div class="border-b border-sky-400/20">
                    <nav class="flex space-x-4 sm:space-x-8 px-4 sm:px-6 overflow-x-auto whitespace-nowrap scrollbar-thin" aria-label="Tabs">
                        <button onclick="showTab('daily')" id="daily-tab"
                            class="tab-button active py-4 px-1 border-b-2 border-sky-400 font-medium text-sm text-sky-400 flex-shrink-0">
                            <i class="fas fa-calendar-day mr-2"></i>Laporan Harian
                        </button>
                        <button onclick="showTab('weekly')" id="weekly-tab"
                            class="tab-button py-4 px-1 border-b-2 border-transparent font-medium text-sm text-gray-300 hover:text-white hover:border-gray-300 flex-shrink-0">
                            <i class="fas fa-calendar-week mr-2"></i>Laporan Mingguan
                        </button>
                        <button onclick="showTab('monthly')" id="monthly-tab"
                            class="tab-button py-4 px-1 border-b-2 border-transparent font-medium text-sm text-gray-300 hover:text-white hover:border-gray-300 flex-shrink-0">
                            <i class="fas fa-calendar-alt mr-2"></i>Laporan Bulanan
                        </button>
                    </nav>
                </div>

                <!-- Tab Content -->
                <div class="p-6">
                    <!-- Daily Report Tab -->
                    <div id="daily-content" class="tab-content">
                        <div class="mb-6">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-4">
                                <div>
                                    <h3 class="text-xl font-bold text-white mb-2 flex items-center">
                                        <i class="fas fa-calendar-day mr-2 text-sky-400"></i>
                                        Laporan Absensi Harian
                                    </h3>
                                    <p class="text-gray-300 text-sm">Detail absensi per hari untuk periode
                                        {{ $filters['date_from'] }} - {{ $filters['date_to'] }}</p>
                                </div>
                                <div class="mt-4 sm:mt-0">
                                    <a href="{{ route('admin.attendance-reports.index', array_merge(request()->query(), ['export' => 'csv', 'period' => 'daily'])) }}"
                                        class="inline-flex items-center px-4 py-2 bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600 text-white rounded-lg font-semibold transition-all duration-300 shadow-lg text-sm">
                                        <i class="fas fa-download mr-2"></i>Export Harian
                                    </a>
                                </div>
                            </div>
                        </div>

                        @if($attendances->count() > 0)
                            <div class="overflow-x-auto">
                                <table class="min-w-full bg-white/5 rounded-lg overflow-hidden">
                                    <thead class="bg-black/30">
                                        <tr>
                                            <th
                                                class="px-4 py-3 text-left text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Tanggal</th>
                                            <th
                                                class="px-4 py-3 text-left text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Staf</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Clock In</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Clock Out</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Durasi Terjadwal</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Waktu Tersisa/Berjalan</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Total Jam</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Status</th>
                                            @if(auth()->user()->hasPermission('manage_attendance_advanced'))
                                            <th
                                                class="px-4 py-3 text-left text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Catatan</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Aksi</th>
                                            @endif
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-white/10">
                                        @foreach($attendances as $attendance)
                                            <tr class="table-row-hover transition-all duration-200">
                                                <td class="px-4 py-4">
                                                    <div class="text-white font-medium">
                                                        {{ $attendance->work_date->format('d/m/Y') }}</div>
                                                    <div class="text-gray-400 text-sm">{{ $attendance->work_date->format('l') }}
                                                    </div>
                                                </td>
                                                <td class="px-4 py-4">
                                                    <div class="flex items-center">
                                                        <div
                                                            class="w-10 h-10 bg-gradient-to-br from-blue-500 to-cyan-500 rounded-lg flex items-center justify-center mr-3">
                                                            <i class="fas fa-user text-white text-sm"></i>
                                                        </div>
                                                        <div>
                                                            <p class="text-white font-semibold">
                                                                {{ $attendance->user->name ?? 'User #' . $attendance->user_id }}</p>
                                                            <p class="text-sky-300 text-xs">{{ $attendance->user->role->display_name ?? '-' }}</p>
                                                            <span class="inline-flex items-center px-2 py-0.5 mt-1 rounded text-xs font-medium {{ $attendance->session_type === 'meeting' ? 'bg-purple-500/20 text-purple-300 border border-purple-500/30' : 'bg-green-500/20 text-green-300 border border-green-500/30' }}">
                                                                <i class="fas {{ $attendance->session_type === 'meeting' ? 'fa-users' : 'fa-briefcase' }} mr-1 text-[10px]"></i>
                                                                {{ $attendance->session_type === 'meeting' ? 'Meeting' : 'Kerja' }}
                                                            </span>
                                                        </div>
                                                    </div>
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    @if($attendance->clock_in)
                                                        <div class="text-white font-medium">
                                                            {{ $attendance->clock_in->setTimezone('Asia/Jakarta')->format('H:i') }}
                                                        </div>
                                                        <div class="text-gray-400 text-sm">WIB</div>
                                                    @else
                                                        <span class="text-gray-400">-</span>
                                                    @endif
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    @if($attendance->clock_out)
                                                        <div class="text-white font-medium">
                                                            {{ $attendance->clock_out->setTimezone('Asia/Jakarta')->format('H:i') }}
                                                        </div>
                                                        <div class="text-gray-400 text-sm">WIB</div>
                                                    @else
                                                        <span class="text-gray-400">-</span>
                                                    @endif
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    @if($attendance->scheduled_duty_minutes)
                                                        <div class="text-white font-medium">{{ $attendance->scheduled_duty_minutes }}
                                                            menit</div>
                                                        <div class="text-gray-400 text-xs">Terjadwal</div>
                                                    @else
                                                        <span class="text-gray-400 text-sm">-</span>
                                                    @endif
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    @if($attendance->scheduled_duty_minutes && $attendance->is_active)
                                                        @php
                                                            $remainingTime = $attendance->getRemainingTime();
                                                        @endphp
                                                        @if($remainingTime !== null && $remainingTime > 0)
                                                            <div class="text-yellow-300 font-medium"
                                                                id="remaining-time-{{ $attendance->id }}"
                                                                data-end-time="{{ $attendance->scheduled_end_time ? $attendance->scheduled_end_time->toISOString() : '' }}">
                                                                {{ \App\Helpers\TimeHelper::formatDuration($remainingTime) }}
                                                            </div>
                                                            <div class="text-yellow-400 text-xs">Tersisa</div>
                                                        @else
                                                            <div class="text-red-300 font-medium">00:00:00</div>
                                                            <div class="text-red-400 text-xs">Habis</div>
                                                        @endif
                                                    @elseif($attendance->scheduled_duty_minutes && $attendance->clock_out)
                                                        @php
                                                            $elapsedTime = $attendance->clock_in->diffInSeconds($attendance->clock_out);
                                                        @endphp
                                                        <div class="text-white font-medium">
                                                            {{ \App\Helpers\TimeHelper::formatDuration($elapsedTime) }}</div>
                                                        <div class="text-gray-400 text-xs">Berjalan</div>
                                                    @elseif($attendance->is_active && !$attendance->scheduled_duty_minutes)
                                                        @php
                                                            $elapsedTime = $attendance->clock_in->diffInSeconds(\Carbon\Carbon::now('Asia/Jakarta'));
                                                        @endphp
                                                        <div class="text-white font-medium" id="elapsed-time-{{ $attendance->id }}"
                                                            data-clock-in="{{ $attendance->clock_in->toISOString() }}">
                                                            {{ \App\Helpers\TimeHelper::formatDuration($elapsedTime) }}
                                                        </div>
                                                        <div class="text-gray-400 text-xs">Berjalan</div>
                                                    @else
                                                        <span class="text-gray-400 text-sm">-</span>
                                                    @endif
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    <div class="text-white font-medium">
                                                        @if($attendance->session_duration)
                                                            {{ \App\Helpers\TimeHelper::formatDuration($attendance->session_duration) }}
                                                        @else
                                                            {{ \App\Helpers\TimeHelper::formatDuration($attendance->total_hours * 60) }}
                                                        @endif
                                                    </div>
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    @if($attendance->clock_out)
                                                        <span
                                                            class="status-badge inline-flex items-center px-3 py-1 bg-green-500/20 text-green-300 rounded-full text-sm font-medium border border-green-500/30">
                                                            <i class="fas fa-check-circle mr-1"></i>Selesai
                                                        </span>
                                                    @else
                                                        <span
                                                            class="status-badge inline-flex items-center px-3 py-1 bg-yellow-500/20 text-yellow-300 rounded-full text-sm font-medium border border-yellow-500/30">
                                                            <i class="fas fa-clock mr-1"></i>Belum Selesai
                                                        </span>
                                                    @endif
                                                </td>
                                                @if(auth()->user()->hasPermission('manage_attendance_advanced'))
                                                <td class="px-4 py-4">
                                                    @if($attendance->notes)
                                                        <div x-data="{ expanded: false }">
                                                            <div class="text-white text-sm max-w-[200px]" 
                                                                 :class="expanded ? '' : 'line-clamp-2'" 
                                                                 title="{{ $attendance->notes }}">
                                                                {{ $attendance->notes }}
                                                            </div>
                                                            @if(strlen($attendance->notes) > 50)
                                                                <button @click="expanded = !expanded" 
                                                                        class="text-xs text-sky-400 hover:text-sky-300 mt-1 focus:outline-none hover:underline">
                                                                    <span x-text="expanded ? 'Sembunyikan' : 'Selengkapnya'"></span>
                                                                </button>
                                                            @endif
                                                        </div>
                                                    @else
                                                        <span class="text-gray-500">-</span>
                                                    @endif
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    <div class="flex items-center justify-center gap-2">
                                                        @if(!$attendance->clock_out)
                                                            <button
                                                                onclick="forceCheckOut(event, {{ $attendance->id }}, {{ json_encode($attendance->user->name ?? 'User #' . $attendance->user_id) }})"
                                                                class="force-checkout-btn inline-flex items-center px-2 py-1.5 bg-red-500/20 hover:bg-red-500/30 text-red-300 hover:text-red-200 rounded-lg text-xs font-medium border border-red-500/30 hover:border-red-500/50 transition-all duration-200"
                                                                title="Force Check Out">
                                                                <i class="fas fa-power-off mr-1"></i>Force
                                                            </button>
                                                        @endif

                                                        <!-- Edit Button -->
                                                        <button
                                                            onclick="openEditModal({{ $attendance->id }}, '{{ $attendance->clock_in->format('H:i') }}', '{{ $attendance->clock_out ? $attendance->clock_out->format('H:i') : '' }}', {{ json_encode($attendance->user->name ?? 'User #' . $attendance->user_id) }}, '{{ $attendance->work_date->format('d/m/Y') }}')"
                                                            class="inline-flex items-center px-2 py-1.5 bg-sky-500/20 hover:bg-sky-500/30 text-sky-300 hover:text-sky-200 rounded-lg text-xs font-medium border border-sky-500/30 hover:border-sky-500/50 transition-all duration-200"
                                                            title="Edit Jam Kerja">
                                                            <i class="fas fa-edit mr-1"></i>Edit
                                                        </button>

                                                        <!-- Delete Button -->
                                                        <button
                                                            onclick="deleteAttendance({{ $attendance->id }}, {{ json_encode($attendance->user->name ?? 'User #' . $attendance->user_id) }})"
                                                            class="inline-flex items-center px-2 py-1.5 bg-red-500/20 hover:bg-red-500/30 text-red-300 hover:text-red-200 rounded-lg text-xs font-medium border border-red-500/30 hover:border-red-500/50 transition-all duration-200"
                                                            title="Hapus Data">
                                                            <i class="fas fa-trash mr-1"></i>Hapus
                                                        </button>
                                                    </div>
                                                </td>
                                                @endif
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>

                            <!-- Pagination Links -->
                            @if($attendances->hasPages())
                                <div class="mt-6 flex flex-col sm:flex-row items-center justify-between gap-4">
                                    <div class="text-sm text-gray-300">
                                        Menampilkan {{ $attendances->firstItem() }} - {{ $attendances->lastItem() }} dari
                                        {{ $attendances->total() }} data
                                    </div>
                                    <div class="flex items-center space-x-2">
                                        @if($attendances->onFirstPage())
                                            <span class="px-3 py-2 bg-white/10 text-gray-400 rounded-lg cursor-not-allowed">
                                                <i class="fas fa-chevron-left"></i>
                                            </span>
                                        @else
                                            <a href="{{ $attendances->previousPageUrl() }}"
                                                class="px-3 py-2 bg-white/20 text-white rounded-lg hover:bg-white/30 transition-all">
                                                <i class="fas fa-chevron-left"></i>
                                            </a>
                                        @endif

                                        <span class="px-4 py-2 bg-sky-500/30 text-white rounded-lg font-medium">
                                            {{ $attendances->currentPage() }} / {{ $attendances->lastPage() }}
                                        </span>

                                        @if($attendances->hasMorePages())
                                            <a href="{{ $attendances->nextPageUrl() }}"
                                                class="px-3 py-2 bg-white/20 text-white rounded-lg hover:bg-white/30 transition-all">
                                                <i class="fas fa-chevron-right"></i>
                                            </a>
                                        @else
                                            <span class="px-3 py-2 bg-white/10 text-gray-400 rounded-lg cursor-not-allowed">
                                                <i class="fas fa-chevron-right"></i>
                                            </span>
                                        @endif
                                    </div>
                                </div>
                            @endif
                        @else
                            <div class="text-center py-12">
                                <div
                                    class="w-16 h-16 bg-sky-700/40 rounded-full flex items-center justify-center mx-auto mb-4 border border-sky-400/30">
                                    <i class="fas fa-calendar-times text-white text-2xl"></i>
                                </div>
                                <h3 class="text-xl font-semibold text-white mb-2">Tidak Ada Data</h3>
                                <p class="text-sky-200">Tidak ada data absensi untuk periode yang dipilih</p>
                            </div>
                        @endif
                    </div>

                    <!-- Weekly Report Tab -->
                    <div id="weekly-content" class="tab-content hidden">
                        <div class="mb-6">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-4">
                                <div>
                                    <h3 class="text-xl font-bold text-white mb-2 flex items-center">
                                        <i class="fas fa-calendar-week mr-2 text-sky-400"></i>
                                        Laporan Absensi Mingguan
                                    </h3>
                                    <p class="text-gray-300 text-sm">Rekap absensi per minggu untuk periode
                                        {{ $filters['date_from'] }} - {{ $filters['date_to'] }}</p>
                                </div>
                                <div class="mt-4 sm:mt-0">
                                    <a href="{{ route('admin.attendance-reports.index', array_merge(request()->query(), ['export' => 'weekly'])) }}"
                                        class="inline-flex items-center px-4 py-2 bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600 text-white rounded-lg font-semibold transition-all duration-300 shadow-lg text-sm">
                                        <i class="fas fa-download mr-2"></i>Export Mingguan
                                    </a>
                                </div>
                            </div>
                        </div>

                        @php
                            $weeklyData = $attendances->groupBy(function ($attendance) {
                                return $attendance->work_date->startOfWeek()->format('Y-m-d');
                            });
                        @endphp

                        @if($weeklyData->count() > 0)
                            <div class="overflow-x-auto">
                                <table class="min-w-full bg-white/5 rounded-lg overflow-hidden">
                                    <thead class="bg-black/30">
                                        <tr>
                                            <th
                                                class="px-4 py-3 text-left text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Minggu</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Total Hari</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Total Jam</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Rata-rata/Hari</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Staf Aktif</th>
                                            <th
                                                class="px-4 py-3 text-left text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Per Staf (Total Jam)</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-white/10">
                                        @foreach($weeklyData as $weekStart => $weekAttendances)
                                            @php
                                                $weekEnd = \Carbon\Carbon::parse($weekStart)->endOfWeek();
                                                $totalHours = $weekAttendances->sum('session_duration');
                                                $totalDays = $weekAttendances->count();
                                                $averageHours = $totalDays > 0 ? $totalHours / $totalDays : 0;
                                                $activeStaff = $weekAttendances->pluck('user_id')->unique()->count();
                                            @endphp
                                            <tr class="table-row-hover transition-all duration-200">
                                                <td class="px-4 py-4">
                                                    <div class="text-white font-medium">
                                                        {{ \Carbon\Carbon::parse($weekStart)->format('d/m') }} -
                                                        {{ $weekEnd->format('d/m/Y') }}
                                                    </div>
                                                    <div class="text-gray-400 text-sm">Minggu
                                                        ke-{{ \Carbon\Carbon::parse($weekStart)->weekOfYear }}</div>
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    <div class="text-white font-medium text-lg">{{ $totalDays }}</div>
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    <div class="text-white font-medium text-lg">
                                                        {{ \App\Helpers\TimeHelper::formatDuration($totalHours) }}</div>
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    <div class="text-white font-medium text-lg">
                                                        {{ \App\Helpers\TimeHelper::formatDuration($averageHours) }}</div>
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    <div class="text-white font-medium text-lg">{{ $activeStaff }}</div>
                                                </td>
                                                <td class="px-4 py-4">
                                                    @php
                                                        $byUser = $weekAttendances->groupBy('user_id');
                                                    @endphp
                                                    <div class="space-y-2">
                                                        @foreach($byUser as $userId => $items)
                                                            @php
                                                                $uTotal = $items->sum('session_duration');
                                                                $u = $items->first()->user;
                                                                $uDays = $items->count();
                                                                $uAvg = $uDays > 0 ? $uTotal / $uDays : 0;
                                                            @endphp
                                                            <div class="bg-white/5 rounded-lg p-3 border border-white/10">
                                                                <div class="flex items-center justify-between mb-1">
                                                                    <span
                                                                        class="font-semibold text-white text-sm">{{ $u?->name ?? 'User #' . $userId }}</span>
                                                                    <span class="text-xs text-gray-400">{{ $uDays }} hari</span>
                                                                </div>
                                                                <div class="text-xs text-gray-300">
                                                                    Total: <span
                                                                        class="text-white font-medium">{{ \App\Helpers\TimeHelper::formatDuration($uTotal) }}</span>
                                                                    | Rata: <span
                                                                        class="text-white font-medium">{{ \App\Helpers\TimeHelper::formatDuration($uAvg) }}</span>
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="text-center py-12">
                                <div
                                    class="w-16 h-16 bg-sky-700/40 rounded-full flex items-center justify-center mx-auto mb-4 border border-sky-400/30">
                                    <i class="fas fa-calendar-times text-white text-2xl"></i>
                                </div>
                                <h3 class="text-xl font-semibold text-white mb-2">Tidak Ada Data</h3>
                                <p class="text-sky-200">Tidak ada data absensi untuk periode yang dipilih</p>
                            </div>
                        @endif
                    </div>

                    <!-- Monthly Report Tab -->
                    <div id="monthly-content" class="tab-content hidden">
                        <div class="mb-6">
                            <div class="flex flex-col sm:flex-row sm:items-center justify-between mb-4">
                                <div>
                                    <h3 class="text-xl font-bold text-white mb-2 flex items-center">
                                        <i class="fas fa-calendar-alt mr-2 text-sky-400"></i>
                                        Laporan Absensi Bulanan
                                    </h3>
                                    <p class="text-gray-300 text-sm">Rekap absensi per bulan untuk periode
                                        {{ $filters['date_from'] }} - {{ $filters['date_to'] }}</p>
                                </div>
                                <div class="mt-4 sm:mt-0">
                                    <a href="{{ route('admin.attendance-reports.index', array_merge(request()->query(), ['export' => 'csv', 'period' => 'monthly'])) }}"
                                        class="inline-flex items-center px-4 py-2 bg-gradient-to-r from-green-500 to-emerald-500 hover:from-green-600 hover:to-emerald-600 text-white rounded-lg font-semibold transition-all duration-300 shadow-lg text-sm">
                                        <i class="fas fa-download mr-2"></i>Export Bulanan
                                    </a>
                                </div>
                            </div>
                        </div>

                        @php
                            $monthlyData = $attendances->groupBy(function ($attendance) {
                                return $attendance->work_date->format('Y-m');
                            });
                        @endphp

                        @if($monthlyData->count() > 0)
                            <div class="overflow-x-auto">
                                <table class="min-w-full bg-white/5 rounded-lg overflow-hidden">
                                    <thead class="bg-black/30">
                                        <tr>
                                            <th
                                                class="px-4 py-3 text-left text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Bulan</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Total Hari</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Total Jam</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Rata-rata/Hari</th>
                                            <th
                                                class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Staf Aktif</th>
                                            <th
                                                class="px-4 py-3 text-left text-sm font-medium text-gray-300 uppercase tracking-wider">
                                                Per Staf (Total Jam)</th>
                                        </tr>
                                    </thead>
                                    <tbody class="divide-y divide-white/10">
                                        @foreach($monthlyData as $month => $monthAttendances)
                                            @php
                                                $totalHours = $monthAttendances->sum('session_duration');
                                                $uniqueDaysCount = $monthAttendances->unique('work_date')->count();
                                                $averageHours = $uniqueDaysCount > 0 ? $totalHours / $uniqueDaysCount : 0;
                                                $activeStaff = $monthAttendances->pluck('user_id')->unique()->count();
                                            @endphp
                                            <tr class="table-row-hover transition-all duration-200">
                                                <td class="px-4 py-4">
                                                    <div class="text-white font-medium text-lg">
                                                        {{ \Carbon\Carbon::createFromFormat('Y-m', $month)->format('F Y') }}
                                                    </div>
                                                    <div class="text-gray-400 text-sm">
                                                        {{ \Carbon\Carbon::createFromFormat('Y-m', $month)->format('M Y') }}
                                                    </div>
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    <div class="text-white font-medium text-lg">{{ $monthAttendances->count() }}
                                                    </div>
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    <div class="text-white font-medium text-lg">
                                                        {{ \App\Helpers\TimeHelper::formatDuration($totalHours) }}</div>
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    <div class="text-white font-medium text-lg">
                                                        {{ \App\Helpers\TimeHelper::formatDuration($averageHours) }}</div>
                                                </td>
                                                <td class="px-4 py-4 text-center">
                                                    <div class="text-white font-medium text-lg">{{ $activeStaff }}</div>
                                                </td>
                                                <td class="px-4 py-4">
                                                    @php
                                                        $byUser = $monthAttendances->groupBy('user_id');
                                                    @endphp
                                                    <div class="space-y-2">
                                                        @foreach($byUser as $userId => $items)
                                                            @php
                                                                $uTotal = $items->sum('session_duration');
                                                                $u = $items->first()->user;
                                                                $uDays = $items->count();
                                                                $uAvg = $uDays > 0 ? $uTotal / $uDays : 0;
                                                            @endphp
                                                            <div class="bg-white/5 rounded-lg p-3 border border-white/10">
                                                                <div class="flex items-center justify-between mb-1">
                                                                    <span
                                                                        class="font-semibold text-white text-sm">{{ $u?->name ?? 'User #' . $userId }}</span>
                                                                    <span class="text-xs text-gray-400">{{ $uDays }} hari</span>
                                                                </div>
                                                                <div class="text-xs text-gray-300">
                                                                    Total: <span
                                                                        class="text-white font-medium">{{ \App\Helpers\TimeHelper::formatDuration($uTotal) }}</span>
                                                                    | Rata: <span
                                                                        class="text-white font-medium">{{ \App\Helpers\TimeHelper::formatDuration($uAvg) }}</span>
                                                                </div>
                                                            </div>
                                                        @endforeach
                                                    </div>
                                                </td>
                                            </tr>
                                        @endforeach
                                    </tbody>
                                </table>
                            </div>
                        @else
                            <div class="text-center py-12">
                                <div
                                    class="w-16 h-16 bg-sky-700/40 rounded-full flex items-center justify-center mx-auto mb-4 border border-sky-400/30">
                                    <i class="fas fa-calendar-times text-white text-2xl"></i>
                                </div>
                                <h3 class="text-xl font-semibold text-white mb-2">Tidak Ada Data</h3>
                                <p class="text-sky-200">Tidak ada data absensi untuk periode yang dipilih</p>
                            </div>
                        @endif
                    </div>
                </div>
            </div>

            <!-- User Statistics -->
            @if($summary['user_stats']->count() > 0)
                <div class="glass-effect rounded-2xl elegant-shadow-lg p-6 mb-8">
                    <h3 class="text-xl font-bold text-white mb-6 flex items-center">
                        <i class="fas fa-chart-bar mr-2 text-sky-400"></i>
                        Statistik per Staf
                    </h3>
                    <div class="overflow-x-auto">
                        <table class="min-w-full bg-white/5 rounded-lg overflow-hidden">
                            <thead class="bg-black/30">
                                <tr>
                                    <th class="px-4 py-3 text-left text-sm font-medium text-gray-300 uppercase tracking-wider">
                                        Staf</th>
                                    <th
                                        class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                        Total Hari</th>
                                    <th
                                        class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                        Total Jam</th>
                                    <th
                                        class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                        Rata-rata/Hari</th>
                                    <th
                                        class="px-4 py-3 text-center text-sm font-medium text-gray-300 uppercase tracking-wider">
                                        Periode</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-white/10">
                                @foreach($summary['user_stats'] as $userStat)
                                    <tr class="hover:bg-white/5 transition-colors duration-200">
                                        <td class="px-4 py-4">
                                            <div class="flex items-center">
                                                <div
                                                    class="w-10 h-10 bg-gradient-to-br from-blue-500 to-cyan-500 rounded-lg flex items-center justify-center mr-3">
                                                    <i class="fas fa-user text-white text-sm"></i>
                                                </div>
                                                <div>
                                                    <p class="text-white font-semibold">{{ $userStat['user']->name }}</p>
                                                </div>
                                            </div>
                                        </td>
                                        <td class="px-4 py-4 text-center text-white font-medium">{{ $userStat['total_days'] }}</td>
                                        <td class="px-4 py-4 text-center text-white font-medium">
                                            {{ \App\Helpers\TimeHelper::formatDuration($userStat['total_hours']) }}</td>
                                        <td class="px-4 py-4 text-center text-white font-medium">
                                            {{ \App\Helpers\TimeHelper::formatDuration($userStat['average_hours']) }}</td>
                                        <td class="px-4 py-4 text-center text-gray-300 text-sm">
                                            {{ \Carbon\Carbon::parse($userStat['first_attendance'])->format('d/m') }} -
                                            {{ \Carbon\Carbon::parse($userStat['last_attendance'])->format('d/m/Y') }}
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                </div>
            @endif

            <!-- Manual Entry Modal -->
            <div id="manualEntryModal"
                class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-50 p-4">
                <div
                    class="bg-gradient-to-br from-sky-900 to-sky-800 rounded-2xl shadow-2xl max-w-2xl w-full border-2 border-sky-400/60">
                    <!-- Modal Header -->
                    <div class="p-6 border-b border-sky-400/20">
                        <div class="flex items-center justify-between">
                            <h3 class="text-2xl font-bold text-white flex items-center">
                                <i class="fas fa-clock mr-3 text-sky-400"></i>
                                Tambah Jam Kerja Manual
                            </h3>
                            <button onclick="closeManualEntryModal()"
                                class="w-10 h-10 bg-white/10 hover:bg-white/20 rounded-lg flex items-center justify-center transition-all">
                                <i class="fas fa-times text-white"></i>
                            </button>
                        </div>
                    </div>

                    <!-- Modal Body -->
                    <form id="manualEntryForm" class="p-6 space-y-4">
                        @csrf

                        <!-- Staff Selection -->
                        <div>
                            <label class="block text-sm font-medium text-gray-300 mb-2">
                                <i class="fas fa-user mr-1"></i> Pilih Staff
                            </label>
                            <select name="user_id" id="user_id" required
                                class="w-full bg-white/20 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400">
                                <option value="" class="bg-slate-800">-- Pilih Staff --</option>
                                @foreach($users as $user)
                                    <option value="{{ $user->id }}" class="bg-slate-800">{{ $user->name }}</option>
                                @endforeach
                            </select>
                            <p class="text-red-400 text-sm mt-1 hidden" id="error-user_id"></p>
                        </div>

                        <!-- Date -->
                        <div>
                            <label class="block text-sm font-medium text-gray-300 mb-2">
                                <i class="fas fa-calendar mr-1"></i> Tanggal
                            </label>
                            <input type="date" name="work_date" id="work_date" required
                                class="w-full bg-white/20 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400">
                            <p class="text-red-400 text-sm mt-1 hidden" id="error-work_date"></p>
                        </div>

                        <!-- Time Range -->
                        <div class="grid grid-cols-2 gap-4">
                            <div>
                                <label class="block text-sm font-medium text-gray-300 mb-2">
                                    <i class="fas fa-sign-in-alt mr-1"></i> Waktu Mulai
                                </label>
                                <input type="time" name="clock_in_time" id="clock_in_time" required
                                    class="w-full bg-white/20 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400"
                                    onchange="calculateDuration()">
                                <p class="text-red-400 text-sm mt-1 hidden" id="error-clock_in_time"></p>
                            </div>
                            <div>
                                <label class="block text-sm font-medium text-gray-300 mb-2">
                                    <i class="fas fa-sign-out-alt mr-1"></i> Waktu Berakhir
                                </label>
                                <input type="time" name="clock_out_time" id="clock_out_time" required
                                    class="w-full bg-white/20 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400"
                                    onchange="calculateDuration()">
                                <p class="text-red-400 text-sm mt-1 hidden" id="error-clock_out_time"></p>
                            </div>
                        </div>

                        <!-- Duration Preview -->
                        <div id="durationPreview" class="hidden bg-sky-500/20 border border-sky-400/40 rounded-lg p-4">
                            <div class="flex items-center justify-between">
                                <span class="text-gray-300">Durasi:</span>
                                <span class="text-xl font-bold text-white" id="durationText">-</span>
                            </div>
                        </div>

                        <!-- Session Type (Hidden - defaults to work) -->
                        <input type="hidden" name="session_type" id="session_type" value="work">

                        <!-- Notes -->
                        <div>
                            <label class="block text-sm font-medium text-gray-300 mb-2">
                                <i class="fas fa-sticky-note mr-1"></i> Catatan (Opsional)
                            </label>
                            <textarea name="notes" id="notes" rows="3"
                                class="w-full bg-white/20 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400"
                                placeholder="Contoh: Lupa clock in/out"></textarea>
                        </div>

                        <!-- Error Message -->
                        <div id="formError"
                            class="hidden bg-red-500/20 border border-red-400/40 rounded-lg p-4 text-red-300 text-sm"></div>

                        <!-- Buttons -->
                        <div class="flex gap-3 pt-4">
                            <button type="button" onclick="closeManualEntryModal()"
                                class="flex-1 px-6 py-3 bg-white/10 text-white rounded-lg font-semibold hover:bg-white/20 transition-all duration-300 border-2 border-sky-400/40">
                                Batal
                            </button>
                            <button type="submit" id="submitBtn"
                                class="flex-1 px-6 py-3 bg-gradient-to-r from-sky-500 to-cyan-500 hover:from-sky-600 hover:to-cyan-600 text-white rounded-lg font-semibold transition-all duration-300 shadow-lg">
                                <i class="fas fa-save mr-2"></i>Simpan
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <!-- Edit Attendance Modal -->
    <div id="editModal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-[100] p-4">
        <div class="bg-gradient-to-br from-sky-900 to-sky-800 rounded-2xl shadow-2xl max-w-lg w-full border-2 border-sky-400/60">
            <!-- Modal Header -->
            <div class="p-6 border-b border-sky-400/20">
                <div class="flex items-center justify-between">
                    <h3 class="text-2xl font-bold text-white flex items-center">
                        <i class="fas fa-edit mr-3 text-sky-400"></i>
                        Edit Jam Kerja
                    </h3>
                    <button onclick="closeEditModal()" class="w-10 h-10 bg-white/10 hover:bg-white/20 rounded-lg flex items-center justify-center transition-all">
                        <i class="fas fa-times text-white"></i>
                    </button>
                </div>
                <p class="text-sky-200 mt-2" id="editModalInfo">-</p>
            </div>

            <!-- Modal Body -->
            <form id="editForm" class="p-6 space-y-4">
                <input type="hidden" id="editAttendanceId" name="attendance_id">

                <!-- Time Range -->
                <div class="grid grid-cols-2 gap-4">
                    <div>
                        <label class="block text-sm font-medium text-gray-300 mb-2">
                            <i class="fas fa-sign-in-alt mr-1"></i> Waktu Mulai
                        </label>
                        <input type="time" name="clock_in_time" id="edit_clock_in_time" required
                               class="w-full bg-white/20 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400"
                               onchange="calculateEditDuration()">
                    </div>
                    <div>
                        <label class="block text-sm font-medium text-gray-300 mb-2">
                            <i class="fas fa-sign-out-alt mr-1"></i> Waktu Berakhir
                        </label>
                        <input type="time" name="clock_out_time" id="edit_clock_out_time" required
                               class="w-full bg-white/20 backdrop-blur-xl text-white border-2 border-sky-400/40 rounded-lg px-4 py-3 focus:ring-2 focus:ring-sky-400 focus:border-sky-400"
                               onchange="calculateEditDuration()">
                    </div>
                </div>

                <!-- Duration Preview -->
                <div id="editDurationPreview" class="bg-sky-500/20 border border-sky-400/40 rounded-lg p-4">
                    <div class="flex items-center justify-between">
                        <span class="text-gray-300">Durasi Baru:</span>
                        <span class="text-xl font-bold text-white" id="editDurationText">-</span>
                    </div>
                </div>

                <!-- Warning -->
                <div class="bg-yellow-500/20 border border-yellow-400/40 rounded-lg p-4 text-yellow-300 text-sm">
                    <i class="fas fa-exclamation-triangle mr-2"></i>
                    Perubahan akan tercatat di audit log. Durasi payroll akan dihitung ulang.
                </div>

                <!-- Buttons -->
                <div class="flex gap-3 pt-4">
                    <button type="button" onclick="closeEditModal()"
                            class="flex-1 px-6 py-3 bg-white/10 text-white rounded-lg font-semibold hover:bg-white/20 transition-all duration-300 border-2 border-sky-400/40">
                        Batal
                    </button>
                    <button type="submit" id="editSubmitBtn"
                            class="flex-1 px-6 py-3 bg-gradient-to-r from-sky-500 to-cyan-500 hover:from-sky-600 hover:to-cyan-600 text-white rounded-lg font-semibold transition-all duration-300 shadow-lg">
                        <i class="fas fa-save mr-2"></i>Simpan Perubahan
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div id="deleteModal" class="hidden fixed inset-0 bg-black/60 backdrop-blur-sm flex items-center justify-center z-[100] p-4">
        <div class="bg-gradient-to-br from-red-900 to-red-800 rounded-2xl shadow-2xl max-w-md w-full border-2 border-red-400/60">
            <div class="p-6 text-center">
                <div class="w-16 h-16 bg-red-500/30 rounded-full flex items-center justify-center mx-auto mb-4">
                    <i class="fas fa-trash-alt text-3xl text-red-300"></i>
                </div>
                <h3 class="text-2xl font-bold text-white mb-2">Hapus Data Absensi?</h3>
                <p class="text-red-200 mb-6" id="deleteModalInfo">Data ini akan dihapus permanen.</p>
                <input type="hidden" id="deleteAttendanceId">

                <div class="flex gap-3">
                    <button type="button" onclick="closeDeleteModal()"
                            class="flex-1 px-6 py-3 bg-white/10 text-white rounded-lg font-semibold hover:bg-white/20 transition-all duration-300 border-2 border-red-400/40">
                        Batal
                    </button>
                    <button type="button" onclick="confirmDelete()" id="deleteConfirmBtn"
                            class="flex-1 px-6 py-3 bg-gradient-to-r from-red-500 to-pink-500 hover:from-red-600 hover:to-pink-600 text-white rounded-lg font-semibold transition-all duration-300 shadow-lg">
                        <i class="fas fa-trash mr-2"></i>Hapus
                    </button>
                </div>
            </div>
        </div>
    </div>

    @if(auth()->user()->hasPermission('manage_attendance_advanced'))
    <!-- Discord / Historical Attendance Recovery Modal -->
    <div id="discordPullModal" class="hidden fixed inset-0 bg-black/70 backdrop-blur-sm flex items-center justify-center z-[110] p-3 sm:p-6">
        <div class="bg-gradient-to-br from-slate-900 via-sky-950 to-indigo-950 rounded-2xl shadow-2xl max-w-4xl w-full max-h-[92vh] flex flex-col border-2 border-indigo-400/50 text-white overflow-hidden">
            <!-- Modal Header -->
            <div class="flex items-center justify-between px-5 sm:px-6 py-4 border-b border-indigo-400/30 bg-indigo-950/60">
                <div class="flex items-center gap-3">
                    <div class="w-11 h-11 rounded-xl bg-indigo-500/30 border border-indigo-400/40 flex items-center justify-center">
                        <i class="fab fa-discord text-2xl text-indigo-300"></i>
                    </div>
                    <div>
                        <h3 class="text-lg sm:text-xl font-bold text-white">Pulihkan Riwayat Absensi (Discord / Backfill)</h3>
                        <p class="text-xs sm:text-sm text-indigo-200">Tarik ulang jam duty yang tidak tercatat saat domain/web sedang maintenance (aman & anti-duplikat)</p>
                    </div>
                </div>
                <button type="button" onclick="closeDiscordPullModal()" class="w-9 h-9 rounded-lg bg-white/10 hover:bg-white/20 flex items-center justify-center text-gray-300 hover:text-white transition">
                    <i class="fas fa-times"></i>
                </button>
            </div>

            <!-- Modal Body (Scrollable) -->
            <div class="p-5 sm:p-6 overflow-y-auto space-y-5 flex-1">
                <!-- Date Range + Quick Presets -->
                <div class="bg-white/5 border border-sky-400/30 rounded-xl p-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-3">
                        <label class="text-sm font-semibold text-sky-200">
                            <i class="fas fa-calendar-alt mr-1.5 text-sky-400"></i>1. Pilih Periode Absensi yang Ingin Dipulihkan
                        </label>
                        <div class="flex flex-wrap gap-1.5">
                            <button type="button" onclick="setPullDatePreset('last_week')" class="px-2.5 py-1 text-xs font-semibold rounded-md bg-indigo-500/30 hover:bg-indigo-500/50 border border-indigo-400/40 text-indigo-100 transition">
                                Minggu Kemarin
                            </button>
                            <button type="button" onclick="setPullDatePreset('last_7')" class="px-2.5 py-1 text-xs font-semibold rounded-md bg-sky-500/20 hover:bg-sky-500/40 border border-sky-400/30 text-sky-100 transition">
                                7 Hari Terakhir
                            </button>
                            <button type="button" onclick="setPullDatePreset('last_14')" class="px-2.5 py-1 text-xs font-semibold rounded-md bg-sky-500/20 hover:bg-sky-500/40 border border-sky-400/30 text-sky-100 transition">
                                14 Hari Terakhir
                            </button>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-gray-300 mb-1">Dari Tanggal</label>
                            <input type="date" id="pull_date_from" value="{{ $discordPullConfig['default_from'] ?? now()->subWeek()->startOfWeek()->format('Y-m-d') }}"
                                class="w-full bg-slate-900/80 text-white border border-sky-400/40 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs text-gray-300 mb-1">Sampai Tanggal</label>
                            <input type="date" id="pull_date_to" value="{{ $discordPullConfig['default_to'] ?? now()->subWeek()->endOfWeek()->format('Y-m-d') }}"
                                class="w-full bg-slate-900/80 text-white border border-sky-400/40 rounded-lg px-3.5 py-2.5 text-sm focus:ring-2 focus:ring-indigo-400">
                        </div>
                    </div>
                </div>

                <!-- Source Mode Tabs -->
                <div>
                    <label class="block text-sm font-semibold text-sky-200 mb-2.5">
                        <i class="fas fa-database mr-1.5 text-indigo-400"></i>2. Pilih Sumber Penarikan Data
                    </label>
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                        <button type="button" id="pullTabBtn-ime_api" onclick="switchDiscordPullMode('ime_api')"
                            class="pull-mode-btn px-3.5 py-3 rounded-xl border-2 border-indigo-400 bg-indigo-500/30 text-left transition">
                            <div class="font-bold text-sm text-white"><i class="fas fa-bolt mr-1.5 text-amber-300"></i>API IME (Otomatis)</div>
                            <div class="text-xs text-indigo-200 mt-0.5">Langsung Alta &amp; Roxwood</div>
                        </button>
                        <button type="button" id="pullTabBtn-discord_paste" onclick="switchDiscordPullMode('discord_paste')"
                            class="pull-mode-btn px-3.5 py-3 rounded-xl border-2 border-white/15 bg-white/5 hover:bg-white/10 text-left transition">
                            <div class="font-bold text-sm text-white"><i class="fas fa-paste mr-1.5 text-indigo-300"></i>Copy-Paste Discord</div>
                            <div class="text-xs text-gray-300 mt-0.5">Tempel chat log manual</div>
                        </button>
                        <button type="button" id="pullTabBtn-discord_bot" onclick="switchDiscordPullMode('discord_bot')"
                            class="pull-mode-btn px-3.5 py-3 rounded-xl border-2 border-white/15 bg-white/5 hover:bg-white/10 text-left transition">
                            <div class="font-bold text-sm text-white"><i class="fab fa-discord mr-1.5 text-sky-300"></i>Bot Discord</div>
                            <div class="text-xs text-gray-300 mt-0.5">Pakai Channel ID &amp; Token</div>
                        </button>
                        <button type="button" id="pullTabBtn-file_upload" onclick="switchDiscordPullMode('file_upload')"
                            class="pull-mode-btn px-3.5 py-3 rounded-xl border-2 border-white/15 bg-white/5 hover:bg-white/10 text-left transition">
                            <div class="font-bold text-sm text-white"><i class="fas fa-file-upload mr-1.5 text-emerald-300"></i>Upload File</div>
                            <div class="text-xs text-gray-300 mt-0.5">File .JSON, .CSV, .TXT</div>
                        </button>
                    </div>
                </div>

                <!-- Mode Panel 0: API IME (Otomatis Alta + Roxwood) -->
                <div id="pullPanel-ime_api" class="pull-mode-panel space-y-3">
                    <div class="bg-amber-500/15 border border-amber-400/35 rounded-lg p-3 text-xs text-amber-100 leading-relaxed">
                        <strong>Tarik otomatis dari API Log Medic IME (`imeroleplay.com/api/medic`):</strong>
                        Sistem otomatis membaca riwayat log duty <strong>Medic Alta</strong> dan/atau <strong>Roxwood</strong> secara bertahap (cursor pagination) sampai rentang tanggal yang kamu pilih, tanpa perlu invite bot Discord dan 100% anti-duplikat.
                        @if(!empty($discordPullConfig['has_api_key']))
                            <span class="inline-block mt-1 px-2 py-0.5 rounded bg-emerald-500/30 border border-emerald-400/40 text-emerald-200 font-semibold">
                                <i class="fas fa-check-circle mr-1"></i>API Key sudah tersimpan di Server (.env) — boleh dikosongkan
                            </span>
                        @endif
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <div>
                            <label class="block text-xs text-gray-300 mb-1">Channel Hospital</label>
                            <select id="pull_api_channel" onchange="syncImeApiUrlPreview()"
                                class="w-full bg-slate-950/90 text-white border border-sky-400/40 rounded-lg px-3 py-2.5 text-sm focus:ring-2 focus:ring-indigo-400">
                                <option value="all" class="bg-slate-900">Semua (Medic Alta + Roxwood)</option>
                                <option value="medic" class="bg-slate-900">Medic Alta saja</option>
                                <option value="roxwood" class="bg-slate-900">Roxwood saja</option>
                            </select>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-300 mb-1">Endpoint URL API</label>
                            <input type="text" id="pull_api_url" autocomplete="off" data-lpignore="true"
                                value="{{ $discordPullConfig['api_url'] ?? 'https://imeroleplay.com/api/medic/all' }}"
                                placeholder="https://imeroleplay.com/api/medic/all"
                                class="w-full bg-slate-950/80 text-white border border-sky-400/40 rounded-lg px-3 py-2.5 text-xs sm:text-sm font-mono focus:ring-2 focus:ring-indigo-400">
                        </div>
                        <div>
                            <label class="block text-xs text-gray-300 mb-1">
                                API Key
                                @if(!empty($discordPullConfig['has_api_key']))
                                    <span class="text-emerald-300">(Opsional)</span>
                                @endif
                            </label>
                            <input type="password" id="pull_api_key" autocomplete="new-password" data-lpignore="true"
                                placeholder="{{ !empty($discordPullConfig['has_api_key']) ? '•••••••• (Pakai key server)' : 'Masukkan X-API-Key dari admin IME' }}"
                                class="w-full bg-slate-950/80 text-white border border-sky-400/40 rounded-lg px-3 py-2.5 text-sm font-mono focus:ring-2 focus:ring-indigo-400">
                        </div>
                    </div>
                </div>

                <!-- Mode Panel 1: Copy-Paste Discord -->
                <div id="pullPanel-discord_paste" class="pull-mode-panel hidden space-y-2">
                    <div class="bg-indigo-500/15 border border-indigo-400/30 rounded-lg p-3 text-xs text-indigo-100 leading-relaxed">
                        <strong>Cara pakai (30 detik, tanpa perlu buat Bot Discord):</strong>
                        Buka channel <em>Log Duty EMS</em> di Discord → blok/sorot pesan minggu kemarin → tekan <strong>Ctrl+C</strong> → tempel (<strong>Ctrl+V</strong>) di kotak bawah ini. Sistem otomatis membaca embed Clock-In/Out, Citizen ID, Nama Medis, dan memasangkan jam masuk & keluarnya.
                    </div>
                    <textarea id="pull_raw_text" rows="7"
                        placeholder="Paste (Ctrl+V) hasil copy chat log duty dari channel Discord di sini..."
                        class="w-full bg-slate-950/80 text-gray-100 border border-indigo-400/40 rounded-xl p-3.5 text-xs sm:text-sm font-mono focus:ring-2 focus:ring-indigo-400 placeholder-gray-500"></textarea>
                </div>

                <!-- Mode Panel 2: Discord Bot API -->
                <div id="pullPanel-discord_bot" class="pull-mode-panel hidden space-y-3">
                    <div class="bg-sky-500/15 border border-sky-400/30 rounded-lg p-3 text-xs text-sky-100 leading-relaxed">
                        <strong>Tarik otomatis ribuan pesan langsung dari API Discord:</strong>
                        Pastikan Bot Discord sudah masuk ke server EMS dan diberi izin <strong>View Channel</strong> + <strong>Read Message History</strong> di channel log duty.
                        @if(!empty($discordPullConfig['has_bot_token']))
                            <span class="inline-block mt-1 px-2 py-0.5 rounded bg-emerald-500/30 border border-emerald-400/40 text-emerald-200 font-semibold">
                                <i class="fas fa-check-circle mr-1"></i>Bot Token sudah tersimpan di Server (.env) — boleh dikosongkan
                            </span>
                        @endif
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-xs text-gray-300 mb-1">Discord Channel ID (Channel Log Duty)</label>
                            <input type="text" id="pull_channel_id" autocomplete="off" data-lpignore="true" value="{{ $discordPullConfig['channel_id'] ?? '' }}"
                                placeholder="Contoh: 123456789012345678"
                                class="w-full bg-slate-950/80 text-white border border-sky-400/40 rounded-lg px-3.5 py-2.5 text-sm font-mono focus:ring-2 focus:ring-indigo-400">
                            <p class="text-[11px] text-gray-400 mt-1">Klik kanan channel log duty di Discord → <em>Copy Channel ID</em></p>
                        </div>
                        <div>
                            <label class="block text-xs text-gray-300 mb-1">
                                Discord Bot Token
                                @if(!empty($discordPullConfig['has_bot_token']))
                                    <span class="text-emerald-300">(Opsional — sudah ada di .env)</span>
                                @endif
                            </label>
                            <input type="password" id="pull_bot_token" autocomplete="new-password" data-lpignore="true"
                                placeholder="{{ !empty($discordPullConfig['has_bot_token']) ? '•••••••••••••••• (Pakai token server)' : 'Paste Bot Token dari Discord Developer Portal' }}"
                                class="w-full bg-slate-950/80 text-white border border-sky-400/40 rounded-lg px-3.5 py-2.5 text-sm font-mono focus:ring-2 focus:ring-indigo-400">
                        </div>
                    </div>
                </div>

                <!-- Mode Panel 3: File Upload -->
                <div id="pullPanel-file_upload" class="pull-mode-panel hidden space-y-2">
                    <div class="bg-emerald-500/15 border border-emerald-400/30 rounded-lg p-3 text-xs text-emerald-100 leading-relaxed">
                        Mendukung file hasil export <strong>DiscordChatExporter</strong> (<code>.json</code> / <code>.txt</code> / <code>.csv</code>), export database FiveM <code>mi-bossmenu</code> (<code>.json</code> / <code>.csv</code>), maupun rekapan Excel CSV (kolom <code>citizen_id, nama, clock_in, clock_out</code>).
                    </div>
                    <input type="file" id="pull_import_file" accept=".json,.csv,.txt,.log"
                        class="w-full bg-slate-950/80 text-gray-200 border border-emerald-400/40 rounded-xl p-3 text-sm file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-emerald-500/30 file:text-emerald-100 hover:file:bg-emerald-500/50">
                </div>

                <!-- Options -->
                <div class="flex items-center gap-2 pt-1">
                    <input type="checkbox" id="pull_ignore_leave" class="w-4 h-4 rounded border-sky-400/50 bg-slate-900 text-indigo-500 focus:ring-indigo-400">
                    <label for="pull_ignore_leave" class="text-xs sm:text-sm text-gray-300 cursor-pointer">
                        Tetap impor jam kerja walaupun staf tercatat sedang cuti pada tanggal tersebut
                    </label>
                </div>

                <!-- Error Banner -->
                <div id="pullErrorBox" class="hidden bg-red-500/20 border border-red-400/50 rounded-xl p-3.5 text-sm text-red-200"></div>

                <!-- Live Chunk Progress Banner -->
                <div id="pullProgressBox" class="hidden bg-indigo-500/20 border border-indigo-400/50 rounded-xl p-3.5 text-xs sm:text-sm text-indigo-100 flex items-center gap-3">
                    <i class="fas fa-spinner fa-spin text-indigo-300 text-base"></i>
                    <div id="pullProgressText" class="flex-1">Memulai penarikan data...</div>
                </div>

                <!-- Results & Preview Box -->
                <div id="pullResultBox" class="hidden space-y-4 bg-slate-950/70 border border-indigo-400/40 rounded-xl p-4">
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <div id="pullResultHeadline" class="font-bold text-sm sm:text-base text-white"></div>
                        <span id="pullResultModeBadge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold"></span>
                    </div>

                    <!-- Metrics Grid -->
                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-2.5 text-center">
                        <div class="bg-white/5 rounded-lg p-2.5 border border-white/10">
                            <div class="text-[11px] text-gray-400">Sesi Terbaca</div>
                            <div id="pullStatParsed" class="text-lg font-bold text-white">0</div>
                        </div>
                        <div class="bg-emerald-500/15 rounded-lg p-2.5 border border-emerald-400/30">
                            <div id="pullStatImportedLabel" class="text-[11px] text-emerald-200">Siap Diimpor</div>
                            <div id="pullStatImported" class="text-lg font-bold text-emerald-300">0</div>
                        </div>
                        <div class="bg-sky-500/15 rounded-lg p-2.5 border border-sky-400/30">
                            <div class="text-[11px] text-sky-200">Update Clock-Out</div>
                            <div id="pullStatUpdated" class="text-lg font-bold text-sky-300">0</div>
                        </div>
                        <div class="bg-slate-500/20 rounded-lg p-2.5 border border-slate-400/30">
                            <div class="text-[11px] text-gray-300">Duplikat (Aman)</div>
                            <div id="pullStatSkipped" class="text-lg font-bold text-gray-200">0</div>
                        </div>
                        <div class="bg-amber-500/15 rounded-lg p-2.5 border border-amber-400/30 col-span-2 sm:col-span-1">
                            <div class="text-[11px] text-amber-200">Unmapped Profil</div>
                            <div id="pullStatUnmapped" class="text-lg font-bold text-amber-300">0</div>
                        </div>
                    </div>

                    <!-- Payroll Regenerate Tip -->
                    <div id="pullPayrollTip" class="hidden bg-emerald-500/15 border border-emerald-400/40 rounded-lg p-3 text-xs text-emerald-100">
                        <i class="fas fa-check-circle mr-1.5 text-emerald-300"></i>
                        <strong>Berhasil masuk ke database!</strong> Jika Payroll minggu kemarin sudah terlanjur di-generate sebelumnya, silakan buka menu <strong>Admin → Payroll → Regenerate Week</strong> agar gaji minggu kemarin ikut terhitung otomatis.
                    </div>

                    <!-- Grouped Unmapped Players Box -->
                    <div id="pullUnmappedBox" class="hidden bg-amber-500/10 border border-amber-400/40 rounded-xl p-3.5 space-y-2.5">
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                            <div>
                                <div class="text-xs sm:text-sm font-bold text-amber-200">
                                    <i class="fas fa-user-slash mr-1.5 text-amber-400"></i>Daftar Nama Unmapped (Belum Cocok Akun Web)
                                    <span id="pullUnmappedCountBadge" class="ml-1.5 px-2 py-0.5 rounded-full text-[11px] bg-amber-500/30 text-amber-100">0 orang</span>
                                </div>
                                <p class="text-[11px] text-amber-200/80 mt-0.5">Samakan nama profil akun staf di web (atau minta staf daftar dulu), lalu klik Simpan ulang — data lain otomatis dilewati anti-duplikat.</p>
                            </div>
                            <button type="button" onclick="copyUnmappedList()"
                                class="inline-flex items-center justify-center px-3 py-1.5 rounded-lg text-xs font-semibold bg-amber-500/25 hover:bg-amber-500/40 text-amber-100 border border-amber-400/40 transition shrink-0">
                                <i class="fas fa-copy mr-1.5"></i>Copy Daftar Nama
                            </button>
                        </div>
                        <div class="max-h-52 overflow-y-auto rounded-lg border border-amber-400/25">
                            <table class="w-full text-xs text-left">
                                <thead class="bg-slate-900/95 text-amber-200 sticky top-0">
                                    <tr>
                                        <th class="px-3 py-2">#</th>
                                        <th class="px-3 py-2">Nama di Log Game</th>
                                        <th class="px-3 py-2 text-center">Jumlah Sesi</th>
                                        <th class="px-3 py-2">Total Durasi</th>
                                        <th class="px-3 py-2">Rentang Tanggal</th>
                                    </tr>
                                </thead>
                                <tbody id="pullUnmappedBody" class="divide-y divide-amber-400/15 text-amber-100"></tbody>
                            </table>
                        </div>
                    </div>

                    <!-- Preview Table -->
                    <div id="pullSamplesWrap" class="hidden">
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-2">
                            <div class="text-xs font-semibold text-sky-200">Daftar Sesi Terdeteksi:</div>
                            <div class="flex gap-1.5">
                                <button type="button" onclick="setPullSampleFilter('all')" id="pullFilter-all"
                                    class="pull-sample-filter px-2.5 py-1 rounded text-[11px] font-semibold bg-indigo-500/40 text-white border border-indigo-400/50">Semua</button>
                                <button type="button" onclick="setPullSampleFilter('unmapped')" id="pullFilter-unmapped"
                                    class="pull-sample-filter px-2.5 py-1 rounded text-[11px] font-semibold bg-white/10 text-amber-200 border border-white/15">Hanya Unmapped</button>
                                <button type="button" onclick="setPullSampleFilter('imported')" id="pullFilter-imported"
                                    class="pull-sample-filter px-2.5 py-1 rounded text-[11px] font-semibold bg-white/10 text-emerald-200 border border-white/15">Siap / Diimpor</button>
                            </div>
                        </div>
                        <div class="max-h-60 overflow-y-auto rounded-lg border border-white/10">
                            <table class="w-full text-xs text-left">
                                <thead class="bg-slate-900/95 text-gray-300 sticky top-0">
                                    <tr>
                                        <th class="px-3 py-2">Nama Log / CID</th>
                                        <th class="px-3 py-2">Akun Web</th>
                                        <th class="px-3 py-2">Clock In</th>
                                        <th class="px-3 py-2">Clock Out</th>
                                        <th class="px-3 py-2">Durasi</th>
                                        <th class="px-3 py-2">Status</th>
                                    </tr>
                                </thead>
                                <tbody id="pullSamplesBody" class="divide-y divide-white/10 text-gray-200"></tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Modal Footer -->
            <div class="px-5 sm:px-6 py-4 border-t border-indigo-400/30 bg-slate-950/80 flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                <div class="flex flex-col sm:flex-row gap-2">
                    <button type="button" onclick="closeDiscordPullModal()"
                        class="px-4 py-2.5 bg-white/10 hover:bg-white/20 text-gray-200 rounded-lg text-sm font-semibold border border-white/15 transition">
                        Tutup
                    </button>
                    <button type="button" id="btnRollbackPull" onclick="rollbackPulledAttendance()"
                        class="inline-flex items-center justify-center px-3.5 py-2.5 bg-red-500/20 hover:bg-red-500/35 text-red-200 rounded-lg text-xs sm:text-sm font-semibold border border-red-400/40 transition"
                        title="Hapus khusus data hasil pull di periode terpilih (data absensi asli/manual tidak disentuh)">
                        <i class="fas fa-undo-alt mr-1.5"></i>Bersihkan Hasil Pull
                    </button>
                </div>
                <div class="flex flex-col sm:flex-row gap-2.5">
                    <button type="button" id="btnPullDryRun" onclick="submitDiscordPull(true)"
                        class="inline-flex items-center justify-center px-4 py-2.5 bg-sky-500/25 hover:bg-sky-500/40 text-sky-100 rounded-lg text-sm font-semibold border border-sky-400/50 transition">
                        <i class="fas fa-search mr-2"></i>Simulasi & Preview (Dry-Run)
                    </button>
                    <button type="button" id="btnPullExecute" onclick="submitDiscordPull(false)"
                        class="inline-flex items-center justify-center px-5 py-2.5 bg-gradient-to-r from-emerald-500 to-teal-500 hover:from-emerald-600 hover:to-teal-600 text-white rounded-lg text-sm font-bold shadow-lg transition">
                        <i class="fas fa-cloud-download-alt mr-2"></i>Simpan & Pulihkan Absensi
                    </button>
                </div>
            </div>
        </div>
    </div>
    @endif

    <!-- Toast Notification Container -->
    <div id="toastContainer" class="fixed top-32 left-0 right-0 z-[100000] flex flex-col items-center gap-3 pointer-events-none"></div>

    <!-- Toast Template Styles -->
    <style>
    .toast {
        pointer-events: auto;
        min-width: 320px;
        max-width: 450px;
        padding: 1rem 1.25rem;
        border-radius: 1rem;
        backdrop-filter: blur(20px);
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.3), 0 0 0 1px rgba(255, 255, 255, 0.1);
        animation: toastSlideIn 0.4s cubic-bezier(0.16, 1, 0.3, 1);
        display: flex;
        align-items: flex-start;
        gap: 0.75rem;
    }
    .toast.hiding {
        animation: toastSlideOut 0.3s ease-in forwards;
    }
    .toast-success {
        background: linear-gradient(135deg, rgba(16, 185, 129, 0.95), rgba(5, 150, 105, 0.95));
        border: 2px solid rgba(52, 211, 153, 0.5);
    }
    .toast-error {
        background: linear-gradient(135deg, rgba(239, 68, 68, 0.95), rgba(220, 38, 38, 0.95));
        border: 2px solid rgba(248, 113, 113, 0.5);
    }
    .toast-warning {
        background: linear-gradient(135deg, rgba(245, 158, 11, 0.95), rgba(217, 119, 6, 0.95));
        border: 2px solid rgba(251, 191, 36, 0.5);
    }
    .toast-info {
        background: linear-gradient(135deg, rgba(14, 165, 233, 0.95), rgba(6, 182, 212, 0.95));
        border: 2px solid rgba(56, 189, 248, 0.5);
    }
    .toast-icon {
        width: 2.5rem;
        height: 2.5rem;
        border-radius: 0.75rem;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.2);
        flex-shrink: 0;
    }
    .toast-content {
        flex: 1;
    }
    .toast-title {
        font-weight: 700;
        font-size: 1rem;
        color: white;
        margin-bottom: 0.25rem;
    }
    .toast-message {
        font-size: 0.875rem;
        color: rgba(255, 255, 255, 0.9);
        line-height: 1.4;
    }
    .toast-close {
        width: 1.75rem;
        height: 1.75rem;
        border-radius: 0.5rem;
        display: flex;
        align-items: center;
        justify-content: center;
        background: rgba(255, 255, 255, 0.15);
        color: white;
        cursor: pointer;
        transition: background 0.2s;
        flex-shrink: 0;
    }
    .toast-close:hover {
        background: rgba(255, 255, 255, 0.3);
    }
    .toast-progress {
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        height: 4px;
        background: rgba(255, 255, 255, 0.3);
        border-radius: 0 0 1rem 1rem;
        overflow: hidden;
    }
    .toast-progress-bar {
        height: 100%;
        background: rgba(255, 255, 255, 0.6);
        animation: toastProgress var(--duration) linear forwards;
    }
    @keyframes toastSlideIn {
        from { transform: translateY(-20px); opacity: 0; }
        to { transform: translateY(0); opacity: 1; }
    }
    @keyframes toastSlideOut {
        from { transform: translateY(0); opacity: 1; }
        to { transform: translateY(-20px); opacity: 0; }
    }
    @keyframes toastProgress {
        from { width: 100%; }
        to { width: 0%; }
    }
    </style>
@endsection

@push('scripts')
    <script>
    // Toast Notification System
    function showToast(type, title, message, duration = 5000) {
        const container = document.getElementById('toastContainer');
        const icons = {
            success: 'fa-check-circle',
            error: 'fa-times-circle',
            warning: 'fa-exclamation-triangle',
            info: 'fa-info-circle'
        };

        const toast = document.createElement('div');
        toast.className = `toast toast-${type}`;
        toast.style.setProperty('--duration', `${duration}ms`);
        toast.innerHTML = `
            <div class="toast-icon">
                <i class="fas ${icons[type]} text-white text-lg"></i>
            </div>
            <div class="toast-content">
                <div class="toast-title">${title}</div>
                <div class="toast-message">${message}</div>
            </div>
            <button class="toast-close" onclick="closeToast(this.parentElement)">
                <i class="fas fa-times text-sm"></i>
            </button>
            <div class="toast-progress">
                <div class="toast-progress-bar"></div>
            </div>
        `;

        container.appendChild(toast);

        // Auto dismiss
        setTimeout(() => closeToast(toast), duration);
    }

    function closeToast(toast) {
        if (!toast || toast.classList.contains('hiding')) return;
        toast.classList.add('hiding');
        setTimeout(() => toast.remove(), 300);
    }

    // Edit Modal Functions
    function openEditModal(attendanceId, clockIn, clockOut, userName, workDate) {
        document.getElementById('editModal').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        
        document.getElementById('editAttendanceId').value = attendanceId;
        document.getElementById('edit_clock_in_time').value = clockIn;
        document.getElementById('edit_clock_out_time').value = clockOut || '';
        document.getElementById('editModalInfo').textContent = `${userName} - ${workDate}`;
        
        calculateEditDuration();
    }

    function closeEditModal() {
        document.getElementById('editModal').classList.add('hidden');
        document.body.style.overflow = 'auto';
    }

    function calculateEditDuration() {
        const clockIn = document.getElementById('edit_clock_in_time').value;
        const clockOut = document.getElementById('edit_clock_out_time').value;
        
        if (clockIn && clockOut) {
            const [inHours, inMinutes] = clockIn.split(':').map(Number);
            const [outHours, outMinutes] = clockOut.split(':').map(Number);
            
            let durationMinutes = (outHours * 60 + outMinutes) - (inHours * 60 + inMinutes);
            
            if (durationMinutes < 0) {
                durationMinutes += 24 * 60;
            }
            
            const hours = Math.floor(durationMinutes / 60);
            const minutes = durationMinutes % 60;
            
            document.getElementById('editDurationText').textContent = `${hours} jam ${minutes} menit`;
        } else {
            document.getElementById('editDurationText').textContent = '-';
        }
    }

    // Edit Form Submission
    document.getElementById('editForm').addEventListener('submit', async function(e) {
        e.preventDefault();
        
        const submitBtn = document.getElementById('editSubmitBtn');
        const originalText = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Menyimpan...';
        
        const attendanceId = document.getElementById('editAttendanceId').value;
        const data = {
            clock_in_time: document.getElementById('edit_clock_in_time').value,
            clock_out_time: document.getElementById('edit_clock_out_time').value
        };
        
        try {
            const response = await fetch(`/admin/attendance-reports/${attendanceId}`, {
                method: 'PUT',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(data)
            });
            
            const result = await response.json();
            
            if (result.success) {
                showToast('success', 'Berhasil!', `${result.message}\nDurasi baru: ${result.data.duration}`);
                closeEditModal();
                setTimeout(() => location.reload(), 1500);
            } else {
                throw new Error(result.message || 'Terjadi kesalahan');
            }
        } catch (error) {
            showToast('error', 'Gagal', error.message || 'Terjadi kesalahan saat menyimpan');
            submitBtn.disabled = false;
            submitBtn.innerHTML = originalText;
        }
    });

    // Delete Functions
    function deleteAttendance(attendanceId, userName) {
        document.getElementById('deleteModal').classList.remove('hidden');
        document.body.style.overflow = 'hidden';
        document.getElementById('deleteAttendanceId').value = attendanceId;
        document.getElementById('deleteModalInfo').textContent = `Data absensi ${userName} akan dihapus permanen.`;
    }

    function closeDeleteModal() {
        document.getElementById('deleteModal').classList.add('hidden');
        document.body.style.overflow = 'auto';
    }

    async function confirmDelete() {
        const deleteBtn = document.getElementById('deleteConfirmBtn');
        const originalText = deleteBtn.innerHTML;
        deleteBtn.disabled = true;
        deleteBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Menghapus...';
        
        const attendanceId = document.getElementById('deleteAttendanceId').value;
        
        try {
            const response = await fetch(`/admin/attendance-reports/${attendanceId}`, {
                method: 'DELETE',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                    'Accept': 'application/json'
                }
            });
            
            const result = await response.json();
            
            if (result.success) {
                showToast('success', 'Berhasil!', result.message);
                closeDeleteModal();
                setTimeout(() => location.reload(), 1500);
            } else {
                throw new Error(result.message || 'Terjadi kesalahan');
            }
        } catch (error) {
            showToast('error', 'Gagal', error.message || 'Terjadi kesalahan saat menghapus');
            deleteBtn.disabled = false;
            deleteBtn.innerHTML = originalText;
        }
    }

    // Update remaining time for active sessions with timer
    function updateRemainingTimeInReport() {
        const remainingTimeElements = document.querySelectorAll('[id^="remaining-time-"]');

        remainingTimeElements.forEach(element => {
            const endTimeStr = element.getAttribute('data-end-time');
            if (endTimeStr && endTimeStr !== '' && endTimeStr !== 'null') {
                const endTime = new Date(endTimeStr);
                const now = new Date();
                const diffMs = endTime - now;
                const diffSeconds = Math.max(0, Math.floor(diffMs / 1000));

                if (diffSeconds <= 0) {
                    element.textContent = '00:00:00';
                    element.classList.remove('text-yellow-300');
                    element.classList.add('text-red-300');
                } else {
                    const hours = String(Math.floor(diffSeconds / 3600)).padStart(2, '0');
                    const minutes = String(Math.floor((diffSeconds % 3600) / 60)).padStart(2, '0');
                    const seconds = String(diffSeconds % 60).padStart(2, '0');

                    element.textContent = `${hours}:${minutes}:${seconds}`;

                    // Warning styling jika < 10 menit (600 detik)
                    if (diffSeconds < 600) {
                        element.classList.remove('text-yellow-300');
                        element.classList.add('text-red-300');
                    } else {
                        element.classList.remove('text-red-300');
                        element.classList.add('text-yellow-300');
                    }
                }
            }
        });
    }

    // Update elapsed time for active sessions without timer
    function updateElapsedTimeInReport() {
        const elapsedTimeElements = document.querySelectorAll('[id^="elapsed-time-"]');

        elapsedTimeElements.forEach(element => {
            const clockInTimeStr = element.getAttribute('data-clock-in');
            if (clockInTimeStr && clockInTimeStr !== '' && clockInTimeStr !== 'null') {
                const clockIn = new Date(clockInTimeStr);
                const now = new Date();
                const diffMs = now - clockIn;
                const diffSeconds = Math.max(0, Math.floor(diffMs / 1000));

                const hours = String(Math.floor(diffSeconds / 3600)).padStart(2, '0');
                const minutes = String(Math.floor((diffSeconds % 3600) / 60)).padStart(2, '0');
                const seconds = String(diffSeconds % 60).padStart(2, '0');

                element.textContent = `${hours}:${minutes}:${seconds}`;
            }
        });
    }

    // Update time displays every second
    setInterval(function() {
        updateRemainingTimeInReport();
        updateElapsedTimeInReport();
    }, 1000);

    // Initial update
    updateRemainingTimeInReport();
    updateElapsedTimeInReport();

    // Force Check Out function
    async function forceCheckOut(event, attendanceId, userName) {
        console.log('forceCheckOut called', {attendanceId, userName});
        event.preventDefault();
        event.stopPropagation();

        const result = await window.confirmAction({
            title: 'Force Check Out',
            text: `Apakah Anda yakin ingin melakukan Force Check Out untuk ${userName}?\n\nPerhatian: Tindakan ini akan menutup sesi absensi secara paksa.`,
            icon: 'warning',
            confirmText: 'Ya, Force Check Out'
        });

        if (!result.isConfirmed) {
            return;
        }

        const button = event.target.closest('.force-checkout-btn');
        const originalText = button.innerHTML;
        button.disabled = true;
        button.innerHTML = '<i class="fas fa-spinner fa-spin mr-1.5"></i>Memproses...';

        try {
            // Get CSRF token from meta tag or use csrf_token() helper
            const csrfToken = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '{{ csrf_token() }}';

            const response = await fetch('/admin/attendance-reports/force-checkout', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-Requested-With': 'XMLHttpRequest',
                    'X-CSRF-TOKEN': csrfToken,
                    'Accept': 'application/json'
                },
                credentials: 'same-origin',
                body: JSON.stringify({
                    attendance_id: attendanceId
                })
            });

            // Check if response is ok
            if (!response.ok) {
                // Try to get error message from response
                let errorMessage = 'Terjadi kesalahan saat melakukan Force Check Out.';
                try {
                    const errorData = await response.json();
                    errorMessage = errorData.message || errorMessage;
                } catch (e) {
                    // If can't parse JSON, use default message
                    errorMessage = `Terjadi kesalahan (Status: ${response.status}). Silakan coba lagi.`;
                }
                throw new Error(errorMessage);
            }

            const data = await response.json();

            if (data.success) {
                // Show success message
                showToast('success', 'Force Check Out Berhasil', 'Absensi ' + userName + ' telah selesai.\nDurasi: ' + data.data.duration);
                // Reload after short delay
                setTimeout(() => location.reload(), 1500);
            } else {
                throw new Error(data.message || 'Terjadi kesalahan saat melakukan Force Check Out.');
            }
        } catch (error) {
            console.error('Force Check Out Error:', error);
            showToast('error', 'Gagal', error.message || 'Terjadi kesalahan saat melakukan Force Check Out.');
            button.disabled = false;
            button.innerHTML = originalText;
        }
    }

    // Tab functionality
    function showTab(tabName) {
        // Hide all tab contents
        const contents = document.querySelectorAll('.tab-content');
        contents.forEach(content => content.classList.add('hidden'));

        // Remove active class from all tabs
        const tabs = document.querySelectorAll('.tab-button');
        tabs.forEach(tab => {
            tab.classList.remove('active', 'border-sky-400', 'text-sky-400');
            tab.classList.add('border-transparent', 'text-gray-300');
        });

        // Show selected tab content
        document.getElementById(tabName + '-content').classList.remove('hidden');

        // Add active class to selected tab
        const activeTab = document.getElementById(tabName + '-tab');
        activeTab.classList.add('active', 'border-sky-400', 'text-sky-400');
        activeTab.classList.remove('border-transparent', 'text-gray-300');

        // Save active tab to localStorage
        localStorage.setItem('activeTab', tabName);
    }

    // Load active tab from localStorage on page load
    document.addEventListener('DOMContentLoaded', function() {
        const activeTab = localStorage.getItem('activeTab') || 'daily';
        showTab(activeTab);
    });

    // ===== Auto-Refresh System (1 hour interval) =====
    const REFRESH_INTERVAL = 60 * 60; // 1 hour in seconds
    let refreshCountdownSeconds = REFRESH_INTERVAL;

    function updateRefreshCountdown() {
        refreshCountdownSeconds--;
        
        if (refreshCountdownSeconds <= 0) {
            // Full page reload 
            document.getElementById('refreshIcon').classList.add('fa-spin');
            document.getElementById('refreshCountdown').textContent = 'Sedang memuat ulang...';
            location.reload();
            return;
        }

        const minutes = Math.floor(refreshCountdownSeconds / 60);
        const seconds = refreshCountdownSeconds % 60;
        const countdownText = `Update berikutnya dalam ${String(minutes).padStart(2, '0')}:${String(seconds).padStart(2, '0')}`;
        document.getElementById('refreshCountdown').textContent = countdownText;
    }

    // Start countdown timer
    setInterval(updateRefreshCountdown, 1000);

    function manualRefresh() {
        const icon = document.getElementById('refreshIcon');
        icon.classList.add('fa-spin');
        document.getElementById('refreshCountdown').textContent = 'Sedang memuat ulang...';
        location.reload();
    }

    // Also update live elapsed timers every second
    setInterval(function() {
        // Update elapsed time counters for active sessions
        document.querySelectorAll('[id^="elapsed-time-"]').forEach(el => {
            const clockIn = new Date(el.dataset.clockIn);
            const now = new Date();
            const diffSeconds = Math.floor((now - clockIn) / 1000);
            const hours = Math.floor(diffSeconds / 3600);
            const minutes = Math.floor((diffSeconds % 3600) / 60);
            const secs = diffSeconds % 60;
            el.textContent = `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
        });

        // Update remaining time counters
        document.querySelectorAll('[id^="remaining-time-"]').forEach(el => {
            const endTime = new Date(el.dataset.endTime);
            const now = new Date();
            const diffSeconds = Math.max(0, Math.floor((endTime - now) / 1000));
            const hours = Math.floor(diffSeconds / 3600);
            const minutes = Math.floor((diffSeconds % 3600) / 60);
            const secs = diffSeconds % 60;
            el.textContent = `${String(hours).padStart(2, '0')}:${String(minutes).padStart(2, '0')}:${String(secs).padStart(2, '0')}`;
            
            if (diffSeconds <= 0) {
                el.textContent = '00:00:00';
                el.classList.remove('text-yellow-300');
                el.classList.add('text-red-300');
            }
        });
    }, 1000);


    // Add smooth scrolling for better UX
    document.querySelectorAll('a[href^="#"]').forEach(anchor => {
        anchor.addEventListener('click', function (e) {
            e.preventDefault();
            const target = document.querySelector(this.getAttribute('href'));
            if (target) {
                target.scrollIntoView({
                    behavior: 'smooth',
                    block: 'start'
                });
            }
        });
    });

    // Manual Entry Modal Functions
    function openManualEntryModal() {
        document.getElementById('manualEntryModal').classList.remove('hidden');
        document.body.style.overflow = 'hidden';

        // Set default date to today
        const today = new Date().toISOString().split('T')[0];
        document.getElementById('work_date').value = today;
    }

    function closeManualEntryModal() {
        document.getElementById('manualEntryModal').classList.add('hidden');
        document.body.style.overflow = 'auto';
        document.getElementById('manualEntryForm').reset();
        document.getElementById('durationPreview').classList.add('hidden');
        // Hide all error messages
        document.querySelectorAll('[id^="error-"]').forEach(el => el.classList.add('hidden'));
        document.getElementById('formError').classList.add('hidden');
    }

    // Calculate duration when times change
    function calculateDuration() {
        const clockIn = document.getElementById('clock_in_time').value;
        const clockOut = document.getElementById('clock_out_time').value;

        if (clockIn && clockOut) {
            const [inHours, inMinutes] = clockIn.split(':').map(Number);
            const [outHours, outMinutes] = clockOut.split(':').map(Number);

            let durationMinutes = (outHours * 60 + outMinutes) - (inHours * 60 + inMinutes);

            // Handle cross-day scenario
            if (durationMinutes < 0) {
                durationMinutes += 24 * 60; // Add 24 hours
            }

            const hours = Math.floor(durationMinutes / 60);
            const minutes = durationMinutes % 60;

            document.getElementById('durationText').textContent = `${hours} jam ${minutes} menit`;
            document.getElementById('durationPreview').classList.remove('hidden');
        } else {
            document.getElementById('durationPreview').classList.add('hidden');
        }
    }

    // Form submission
    document.getElementById('manualEntryForm').addEventListener('submit', async function(e) {
        e.preventDefault();

        const submitBtn = document.getElementById('submitBtn');
        const originalText = submitBtn.innerHTML;
        submitBtn.disabled = true;
        submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Menyimpan...';

        // Hide previous errors
        document.querySelectorAll('[id^="error-"]').forEach(el => el.classList.add('hidden'));
        document.getElementById('formError').classList.add('hidden');

        const formData = new FormData(this);
        const data = Object.fromEntries(formData.entries());

        try {
            const response = await fetch('{{ route("admin.attendance-reports.manual") }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify(data)
            });

            const result = await response.json();

            if (result.success) {
                showToast('success', 'Jam Kerja Ditambahkan', `${result.message}\nDurasi: ${result.data.duration}`);
                closeManualEntryModal();
                setTimeout(() => location.reload(), 1500); // Reload after toast shown
            } else {
                throw new Error(result.message || 'Terjadi kesalahan');
            }
        } catch (error) {
            console.error('Error:', error);

            // Handle validation errors
            if (error.response && error.response.status === 422) {
                const errors = await error.response.json();
                if (errors.errors) {
                    Object.keys(errors.errors).forEach(field => {
                        const errorEl = document.getElementById(`error-${field}`);
                        if (errorEl) {
                            errorEl.textContent = errors.errors[field][0];
                            errorEl.classList.remove('hidden');
                        }
                    });
                }
            } else {
                showToast('error', 'Gagal Menyimpan', error.message || 'Terjadi kesalahan saat menyimpan data');
            }

            submitBtn.disabled = false;
            submitBtn.innerHTML = originalText;
        }
    });

    // Auto-Refresh Logic
    let autoRefreshTimer;
    let timeLeft = 3600; // 60 minutes in seconds

    function updateRefreshCountdown() {
        const minutes = Math.floor(timeLeft / 60);
        const seconds = timeLeft % 60;
        const countdownEl = document.getElementById('refreshCountdown');
        if (countdownEl) {
            countdownEl.textContent = `Update berikutnya dalam ${minutes.toString().padStart(2, '0')}:${seconds.toString().padStart(2, '0')}`;
        }
        
        if (timeLeft <= 0) {
            manualRefresh();
        } else {
            timeLeft--;
        }
    }

    function manualRefresh() {
        const icon = document.getElementById('refreshIcon');
        if (icon) icon.classList.add('fa-spin');
        
        // Preserve current URL params but reload
        window.location.reload();
    }

    // Start auto-refresh countdown
    if (document.getElementById('autoRefreshBar')) {
        updateRefreshCountdown(); // Initialize immediately
        autoRefreshTimer = setInterval(updateRefreshCountdown, 1000);
    }

    // ===== Discord / Historical Attendance Recovery Modal JS =====
    let currentDiscordPullMode = 'ime_api';

    function syncImeApiUrlPreview() {
        const ch = document.getElementById('pull_api_channel')?.value || 'all';
        const urlEl = document.getElementById('pull_api_url');
        if (!urlEl) return;
        const m = urlEl.value.trim().match(/^(https?:\/\/[^/]+\/api\/medic)(?:\/(?:all|roxwood))?\/?$/i);
        if (m) {
            urlEl.value = ch === 'medic' ? m[1] : (ch === 'roxwood' ? m[1] + '/roxwood' : m[1] + '/all');
        }
    }

    function openDiscordPullModal() {
        const modal = document.getElementById('discordPullModal');
        if (!modal) return;
        modal.classList.remove('hidden');
        document.body.style.overflow = 'hidden';
    }

    function closeDiscordPullModal() {
        const modal = document.getElementById('discordPullModal');
        if (!modal) return;
        modal.classList.add('hidden');
        document.body.style.overflow = 'auto';
    }

    function switchDiscordPullMode(mode) {
        currentDiscordPullMode = mode;
        document.querySelectorAll('.pull-mode-panel').forEach(el => el.classList.add('hidden'));
        const activePanel = document.getElementById('pullPanel-' + mode);
        if (activePanel) activePanel.classList.remove('hidden');

        document.querySelectorAll('.pull-mode-btn').forEach(btn => {
            btn.classList.remove('border-indigo-400', 'bg-indigo-500/30');
            btn.classList.add('border-white/15', 'bg-white/5');
        });
        const activeBtn = document.getElementById('pullTabBtn-' + mode);
        if (activeBtn) {
            activeBtn.classList.remove('border-white/15', 'bg-white/5');
            activeBtn.classList.add('border-indigo-400', 'bg-indigo-500/30');
        }
    }

    function formatLocalYmd(d) {
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return `${y}-${m}-${day}`;
    }

    function setPullDatePreset(preset) {
        const now = new Date();
        let start = new Date(now);
        let end = new Date(now);

        if (preset === 'last_week') {
            const dayOfWeek = now.getDay(); // 0=Sun, 1=Mon...
            const diffToThisMonday = dayOfWeek === 0 ? 6 : dayOfWeek - 1;
            const thisMonday = new Date(now);
            thisMonday.setDate(now.getDate() - diffToThisMonday);
            start = new Date(thisMonday);
            start.setDate(thisMonday.getDate() - 7);
            end = new Date(start);
            end.setDate(start.getDate() + 6);
        } else if (preset === 'last_7') {
            start.setDate(now.getDate() - 7);
        } else if (preset === 'last_14') {
            start.setDate(now.getDate() - 14);
        }

        document.getElementById('pull_date_from').value = formatLocalYmd(start);
        document.getElementById('pull_date_to').value = formatLocalYmd(end);
    }

    function escapePullHtml(str) {
        return String(str ?? '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    let lastPullRenderState = { stats: null, headline: '', dryRun: true };
    let currentPullSampleFilter = 'all';

    function formatSecHms(sec) {
        sec = Math.max(0, Math.floor(sec || 0));
        const h = String(Math.floor(sec / 3600)).padStart(2, '0');
        const m = String(Math.floor((sec % 3600) / 60)).padStart(2, '0');
        const s = String(sec % 60).padStart(2, '0');
        return `${h}:${m}:${s}`;
    }

    function setPullSampleFilter(filter) {
        currentPullSampleFilter = filter;
        document.querySelectorAll('.pull-sample-filter').forEach(btn => {
            btn.classList.remove('bg-indigo-500/40', 'border-indigo-400/50', 'text-white');
            btn.classList.add('bg-white/10', 'border-white/15');
        });
        const active = document.getElementById('pullFilter-' + filter);
        if (active) {
            active.classList.remove('bg-white/10', 'border-white/15');
            active.classList.add('bg-indigo-500/40', 'border-indigo-400/50', 'text-white');
        }
        if (lastPullRenderState.stats) {
            renderPullStatsPanel(lastPullRenderState.stats, lastPullRenderState.headline, lastPullRenderState.dryRun);
        }
    }

    function copyUnmappedList() {
        const list = lastPullRenderState.stats?.unmapped_summary || [];
        if (!list.length) return;
        const lines = list.map((u, idx) => `${idx + 1}. ${u.player_name} (${u.sessions} sesi, total ${u.total_duration})`);
        const text = `Daftar Staf EMS Unmapped (Belum Cocok Akun Web):\n` + lines.join('\n');
        navigator.clipboard.writeText(text).then(() => {
            showToast('success', 'Disalin ke Clipboard', `${list.length} nama unmapped berhasil disalin.`);
        }).catch(() => {
            showToast('error', 'Gagal Menyalin', 'Browser menolak akses clipboard.');
        });
    }

    function renderPullStatsPanel(st, headline, dryRun) {
        lastPullRenderState = { stats: st, headline, dryRun };
        const resBox = document.getElementById('pullResultBox');
        resBox.classList.remove('hidden');
        document.getElementById('pullResultHeadline').textContent = headline;

        const badge = document.getElementById('pullResultModeBadge');
        if (dryRun) {
            badge.textContent = 'SIMULASI (DRY-RUN) — BELUM DISIMPAN';
            badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-sky-500/30 text-sky-200 border border-sky-400/40';
            document.getElementById('pullStatImportedLabel').textContent = 'Siap Diimpor';
        } else {
            badge.textContent = 'TERSIMPAN DI DATABASE';
            badge.className = 'inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-semibold bg-emerald-500/30 text-emerald-200 border border-emerald-400/40';
            document.getElementById('pullStatImportedLabel').textContent = 'Berhasil Diimpor';
        }

        document.getElementById('pullStatParsed').textContent = st.parsed_sessions ?? 0;
        document.getElementById('pullStatImported').textContent = st.imported ?? 0;
        document.getElementById('pullStatUpdated').textContent = st.updated ?? 0;
        document.getElementById('pullStatSkipped').textContent = st.skipped_dup ?? 0;
        document.getElementById('pullStatUnmapped').textContent = st.unmapped ?? 0;

        // Render grouped Unmapped Players box
        const unmappedList = Array.isArray(st.unmapped_summary) ? st.unmapped_summary : [];
        const unmappedBox = document.getElementById('pullUnmappedBox');
        const unmappedBody = document.getElementById('pullUnmappedBody');
        const unmappedBadge = document.getElementById('pullUnmappedCountBadge');
        if (unmappedList.length > 0) {
            unmappedBox.classList.remove('hidden');
            unmappedBadge.textContent = `${unmappedList.length} orang (${st.unmapped ?? 0} sesi)`;
            unmappedBody.innerHTML = unmappedList.map((u, idx) => `
                <tr class="hover:bg-amber-500/10">
                    <td class="px-3 py-2 text-amber-300/80">${idx + 1}</td>
                    <td class="px-3 py-2 font-semibold text-white">${escapePullHtml(u.player_name)}</td>
                    <td class="px-3 py-2 text-center font-bold text-amber-200">${u.sessions} sesi</td>
                    <td class="px-3 py-2 font-mono text-amber-100">${escapePullHtml(u.total_duration || formatSecHms(u.total_seconds))}</td>
                    <td class="px-3 py-2 font-mono text-[11px] text-amber-200/80">${escapePullHtml(u.first_date)}${u.last_date && u.last_date !== u.first_date ? ' s/d ' + escapePullHtml(u.last_date) : ''}</td>
                </tr>
            `).join('');
        } else {
            unmappedBox.classList.add('hidden');
            unmappedBody.innerHTML = '';
        }

        const allSamples = Array.isArray(st.samples) ? st.samples : [];
        const samples = currentPullSampleFilter === 'all'
            ? allSamples
            : allSamples.filter(row => row.status === currentPullSampleFilter);
        const samplesWrap = document.getElementById('pullSamplesWrap');
        const tbody = document.getElementById('pullSamplesBody');

        if (allSamples.length > 0) {
            samplesWrap.classList.remove('hidden');
            tbody.innerHTML = samples.length > 0 ? samples.map(row => {
                let statusBadge = `<span class="px-2 py-0.5 rounded bg-slate-600/50 text-gray-200">${escapePullHtml(row.result)}</span>`;
                if (row.status === 'imported') {
                    statusBadge = `<span class="px-2 py-0.5 rounded bg-emerald-500/30 text-emerald-200 font-semibold">${dryRun ? 'SIAP IMPOR' : 'DIIMPOR'}</span>`;
                } else if (row.status === 'updated') {
                    statusBadge = `<span class="px-2 py-0.5 rounded bg-sky-500/30 text-sky-200 font-semibold">UPDATE OUT</span>`;
                } else if (row.status === 'unmapped') {
                    statusBadge = `<span class="px-2 py-0.5 rounded bg-amber-500/30 text-amber-200 font-semibold">UNMAPPED</span>`;
                } else if (row.status === 'skipped') {
                    statusBadge = `<span class="px-2 py-0.5 rounded bg-slate-500/30 text-gray-300">${row.reason === 'on_leave' ? 'CUTI' : 'SUDAH ADA'}</span>`;
                }

                const matchedCell = row.matched_user
                    ? `<span class="text-emerald-300 font-medium">${escapePullHtml(row.matched_user)}</span>`
                    : `<span class="text-amber-300 italic">Belum cocok akun web</span>`;

                return `<tr class="hover:bg-white/5">
                    <td class="px-3 py-2">
                        <div class="font-semibold text-white">${escapePullHtml(row.player_name)}</div>
                        <div class="text-[11px] text-gray-400 font-mono">${escapePullHtml(row.player_id)}</div>
                    </td>
                    <td class="px-3 py-2">${matchedCell}</td>
                    <td class="px-3 py-2 font-mono text-[11px]">${escapePullHtml(row.clock_in)}</td>
                    <td class="px-3 py-2 font-mono text-[11px]">${escapePullHtml(row.clock_out)}</td>
                    <td class="px-3 py-2 font-mono font-semibold text-sky-200">${escapePullHtml(row.duration)}</td>
                    <td class="px-3 py-2">${statusBadge}</td>
                </tr>`;
            }).join('') : `<tr><td colspan="6" class="px-3 py-4 text-center text-gray-400">Tidak ada sesi dengan filter ini.</td></tr>`;
        } else {
            samplesWrap.classList.add('hidden');
            tbody.innerHTML = '';
        }
    }

    async function sendSinglePullRequest(fd) {
        const response = await fetch('{{ route("admin.attendance-reports.pull") }}', {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                'Accept': 'application/json'
            },
            body: fd
        });

        const rawText = await response.text();
        let result = null;
        try {
            result = JSON.parse(rawText);
        } catch (parseErr) {
            if (response.status === 504 || response.status === 524 || response.status === 502) {
                throw new Error(`Koneksi ke server hosting timeout (HTTP ${response.status}). Coba perkecil rentang tanggal atau ulangi lagi.`);
            }
            if (response.status === 419) {
                throw new Error('Sesi halaman kedaluwarsa (HTTP 419). Silakan refresh halaman lalu coba lagi.');
            }
            throw new Error(`Server mengembalikan respons tidak valid (HTTP ${response.status}). Silakan coba lagi.`);
        }

        if (!response.ok || !result.success) {
            let msg = result.message || 'Gagal memproses pemulihan absensi.';
            if (result.errors) {
                const firstErr = Object.values(result.errors)[0];
                if (Array.isArray(firstErr) && firstErr[0]) msg = firstErr[0];
            }
            throw new Error(msg);
        }

        return result;
    }

    async function submitDiscordPull(dryRun) {
        const errBox = document.getElementById('pullErrorBox');
        const progBox = document.getElementById('pullProgressBox');
        const progText = document.getElementById('pullProgressText');
        const payrollTip = document.getElementById('pullPayrollTip');
        const btnDry = document.getElementById('btnPullDryRun');
        const btnExec = document.getElementById('btnPullExecute');

        errBox.classList.add('hidden');
        progBox.classList.add('hidden');
        payrollTip.classList.add('hidden');

        const dateFrom = document.getElementById('pull_date_from').value;
        const dateTo = document.getElementById('pull_date_to').value;
        const ignoreLeave = document.getElementById('pull_ignore_leave').checked ? '1' : '0';

        const origDry = btnDry.innerHTML;
        const origExec = btnExec.innerHTML;
        btnDry.disabled = true;
        btnExec.disabled = true;
        if (dryRun) {
            btnDry.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Memindai Log...';
        } else {
            btnExec.innerHTML = '<i class="fas fa-spinner fa-spin mr-2"></i>Menyimpan Absensi...';
        }

        try {
            let finalStats = null;
            let finalMessage = '';

            if (currentDiscordPullMode === 'ime_api') {
                // Chunked cursor loop (3 pages per HTTP call = ~5 detik per batch -> anti 504 Gateway Timeout!)
                const selectedChannel = document.getElementById('pull_api_channel').value;
                const apiUrl = document.getElementById('pull_api_url').value.trim();
                const apiKey = document.getElementById('pull_api_key').value.trim();
                const channelsToPull = selectedChannel === 'all' ? ['medic', 'roxwood'] : [selectedChannel];

                finalStats = {
                    fetched_raw: 0,
                    parsed_sessions: 0,
                    imported: 0,
                    updated: 0,
                    skipped_dup: 0,
                    skipped_leave: 0,
                    unmapped: 0,
                    errors: 0,
                    samples: [],
                    unmapped_summary: [],
                };
                const unmappedAgg = {};

                progBox.classList.remove('hidden');
                let totalBatches = 0;

                for (const ch of channelsToPull) {
                    const chLabel = ch === 'roxwood' ? 'Roxwood' : 'Medic Alta';
                    let beforeCursor = null;
                    let batchForChannel = 0;

                    while (batchForChannel < 40) {
                        batchForChannel++;
                        totalBatches++;
                        progText.textContent = `Menarik ${chLabel} (Batch #${batchForChannel})... Total sementara: ${finalStats.parsed_sessions} sesi (${finalStats.imported} ${dryRun ? 'siap impor' : 'tersimpan'})`;

                        const fd = new FormData();
                        fd.append('mode', 'ime_api');
                        fd.append('date_from', dateFrom);
                        fd.append('date_to', dateTo);
                        fd.append('dry_run', dryRun ? '1' : '0');
                        fd.append('ignore_leave', ignoreLeave);
                        fd.append('api_channel', ch);
                        fd.append('api_url', apiUrl);
                        fd.append('api_key', apiKey);
                        fd.append('max_pages', '3');
                        if (beforeCursor) {
                            fd.append('before_cursor', beforeCursor);
                        }

                        const batchRes = await sendSinglePullRequest(fd);
                        const bs = batchRes.stats || {};

                        finalStats.fetched_raw += (bs.fetched_raw || 0);
                        finalStats.parsed_sessions += (bs.parsed_sessions || 0);
                        finalStats.imported += (bs.imported || 0);
                        finalStats.updated += (bs.updated || 0);
                        finalStats.skipped_dup += (bs.skipped_dup || 0);
                        finalStats.skipped_leave += (bs.skipped_leave || 0);
                        finalStats.unmapped += (bs.unmapped || 0);
                        finalStats.errors += (bs.errors || 0);

                        if (Array.isArray(bs.samples) && finalStats.samples.length < 250) {
                            for (const row of bs.samples) {
                                if (finalStats.samples.length < 250) {
                                    finalStats.samples.push(row);
                                }
                            }
                        }

                        if (Array.isArray(bs.unmapped_summary)) {
                            for (const u of bs.unmapped_summary) {
                                const uk = (u.player_name || u.player_id || '').toLowerCase().trim();
                                if (!uk) continue;
                                if (!unmappedAgg[uk]) {
                                    unmappedAgg[uk] = {
                                        player_name: u.player_name || u.player_id,
                                        player_id: u.player_id || u.player_name,
                                        sessions: 0,
                                        total_seconds: 0,
                                        first_date: u.first_date || '',
                                        last_date: u.last_date || '',
                                    };
                                }
                                unmappedAgg[uk].sessions += (u.sessions || 0);
                                unmappedAgg[uk].total_seconds += (u.total_seconds || 0);
                                if (u.first_date && (!unmappedAgg[uk].first_date || u.first_date < unmappedAgg[uk].first_date)) {
                                    unmappedAgg[uk].first_date = u.first_date;
                                }
                                if (u.last_date && (!unmappedAgg[uk].last_date || u.last_date > unmappedAgg[uk].last_date)) {
                                    unmappedAgg[uk].last_date = u.last_date;
                                }
                            }
                            finalStats.unmapped_summary = Object.values(unmappedAgg)
                                .sort((a, b) => (b.sessions - a.sessions) || a.player_name.localeCompare(b.player_name))
                                .map(u => ({ ...u, total_duration: formatSecHms(u.total_seconds) }));
                        }

                        const cur = bs.cursor || {};
                        const oldestInfo = cur.oldest_timestamp ? ` (mundur s/d ${cur.oldest_timestamp})` : '';
                        const liveHeadline = `Sedang memindai ${chLabel}${oldestInfo}... ${finalStats.parsed_sessions} sesi ditemukan`;
                        renderPullStatsPanel(finalStats, liveHeadline, dryRun);

                        if (!cur.has_more || !cur.next_before) {
                            break;
                        }
                        beforeCursor = cur.next_before;
                    }
                }

                progBox.classList.add('hidden');
                finalMessage = dryRun
                    ? `Simulasi selesai (${totalBatches} batch): ${finalStats.parsed_sessions} sesi terbaca (${finalStats.imported} siap diimpor, ${finalStats.updated} update clock-out, ${finalStats.skipped_dup} duplikat dilewati, ${finalStats.unmapped} unmapped).`
                    : `Pemulihan selesai (${totalBatches} batch): ${finalStats.imported} sesi baru berhasil diimpor, ${finalStats.updated} sesi diperbarui, ${finalStats.skipped_dup} duplikat dilewati.`;

                renderPullStatsPanel(finalStats, finalMessage, dryRun);
            } else {
                const fd = new FormData();
                fd.append('mode', currentDiscordPullMode);
                fd.append('date_from', dateFrom);
                fd.append('date_to', dateTo);
                fd.append('dry_run', dryRun ? '1' : '0');
                fd.append('ignore_leave', ignoreLeave);

                if (currentDiscordPullMode === 'discord_paste') {
                    fd.append('raw_text', document.getElementById('pull_raw_text').value);
                } else if (currentDiscordPullMode === 'discord_bot') {
                    fd.append('channel_id', document.getElementById('pull_channel_id').value.trim());
                    fd.append('bot_token', document.getElementById('pull_bot_token').value.trim());
                } else if (currentDiscordPullMode === 'file_upload') {
                    const fileInput = document.getElementById('pull_import_file');
                    if (fileInput.files && fileInput.files[0]) {
                        fd.append('import_file', fileInput.files[0]);
                    }
                }

                const result = await sendSinglePullRequest(fd);
                finalStats = result.stats || {};
                finalMessage = result.message;
                renderPullStatsPanel(finalStats, finalMessage, dryRun);
            }

            if (!dryRun) {
                showToast('success', 'Pemulihan Absensi Berhasil', finalMessage);
                if ((finalStats.imported || 0) > 0 || (finalStats.updated || 0) > 0) {
                    payrollTip.classList.remove('hidden');
                    setTimeout(() => {
                        const url = new URL(window.location.href);
                        url.searchParams.set('date_from', dateFrom);
                        url.searchParams.set('date_to', dateTo);
                        window.location.href = url.toString();
                    }, 3000);
                }
            } else {
                showToast('info', 'Simulasi Selesai', finalMessage);
            }
        } catch (err) {
            progBox.classList.add('hidden');
            errBox.textContent = err.message || 'Terjadi kesalahan saat memproses penarikan log.';
            errBox.classList.remove('hidden');
            showToast('error', 'Gagal Memproses', err.message || 'Terjadi kesalahan.');
        } finally {
            btnDry.disabled = false;
            btnExec.disabled = false;
            btnDry.innerHTML = origDry;
            btnExec.innerHTML = origExec;
        }
    }

    async function rollbackPulledAttendance() {
        const dateFrom = document.getElementById('pull_date_from').value;
        const dateTo = document.getElementById('pull_date_to').value;
        if (!dateFrom || !dateTo) {
            showToast('error', 'Periode Kosong', 'Pilih Dari Tanggal dan Sampai Tanggal terlebih dahulu.');
            return;
        }

        const ok = confirm(
            `Bersihkan SEMUA data absensi hasil Pull/Backfill pada periode ${dateFrom} s/d ${dateTo}?\n\n` +
            `Aman: Data absensi FiveM real-time asli & input manual TIDAK akan terhapus.`
        );
        if (!ok) return;

        const btn = document.getElementById('btnRollbackPull');
        const origHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = '<i class="fas fa-spinner fa-spin mr-1.5"></i>Membersihkan...';

        try {
            const fd = new FormData();
            fd.append('date_from', dateFrom);
            fd.append('date_to', dateTo);

            const response = await fetch('{{ route("admin.attendance-reports.rollback-pull") }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': document.querySelector('meta[name="csrf-token"]')?.content || '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: fd
            });

            const rawText = await response.text();
            const result = JSON.parse(rawText);
            if (!response.ok || !result.success) {
                throw new Error(result.message || 'Gagal membersihkan data hasil pull.');
            }

            showToast('success', 'Data Hasil Pull Dibersihkan', result.message);
            document.getElementById('pullResultBox').classList.add('hidden');
        } catch (err) {
            showToast('error', 'Gagal Membersihkan', err.message || 'Terjadi kesalahan.');
        } finally {
            btn.disabled = false;
            btn.innerHTML = origHtml;
        }
    }
    </script>
@endpush