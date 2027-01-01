@extends('layouts.app')

@section('title', 'Salary Reimbursement Tracking')

@section('content')
    <div class="min-h-screen py-12 px-4 sm:px-6 lg:px-8">
        <div class="max-w-7xl mx-auto">
            {{-- Header --}}
            <div class="mb-8">
                <h1 class="text-4xl font-bold text-white mb-2">
                    <i class="fas fa-file-invoice-dollar mr-3"></i>Salary Reimbursement Tracking
                </h1>
                <p class="text-sky-200">Monitor salary payments by management and track reimbursement status</p>
            </div>

            {{-- Summary Stats --}}
            <div class="grid grid-cols-1 md:grid-cols-4 gap-6 mb-8">
                <div class="glass-effect rounded-lg p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sky-200 text-sm font-medium">Pending</p>
                            <h3 class="text-2xl font-bold text-white mt-1">
                                {!! \App\Helpers\PayrollHelper::formatCurrency($summary['total_pending']) !!}</h3>
                            <p class="text-yellow-300 text-xs mt-1">{{ $summary['pending_count'] }} records</p>
                        </div>
                        <div class="bg-yellow-500 bg-opacity-20 rounded-lg p-3">
                            <i class="fas fa-hourglass-half text-2xl text-yellow-300"></i>
                        </div>
                    </div>
                </div>

                <div class="glass-effect rounded-lg p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sky-200 text-sm font-medium">Reimbursed</p>
                            <h3 class="text-2xl font-bold text-white mt-1">
                                {!! \App\Helpers\PayrollHelper::formatCurrency($summary['total_reimbursed']) !!}</h3>
                            <p class="text-emerald-300 text-xs mt-1">{{ $summary['reimbursed_count'] }} records</p>
                        </div>
                        <div class="bg-emerald-500 bg-opacity-20 rounded-lg p-3">
                            <i class="fas fa-check-circle text-2xl text-emerald-300"></i>
                        </div>
                    </div>
                </div>

                <div class="glass-effect rounded-lg p-6">
                    <div class="flex items-center justify-between">
                        <div>
                            <p class="text-sky-200 text-sm font-medium">Total Paid</p>
                            <h3 class="text-2xl font-bold text-white mt-1">
                                {!! \App\Helpers\PayrollHelper::formatCurrency($summary['total_pending'] + $summary['total_reimbursed']) !!}
                            </h3>
                            <p class="text-sky-300 text-xs mt-1">
                                {{ $summary['pending_count'] + $summary['reimbursed_count'] }} records</p>
                        </div>
                        <div class="bg-sky-500 bg-opacity-20 rounded-lg p-3">
                            <i class="fas fa-money-bill-wave text-2xl text-sky-300"></i>
                        </div>
                    </div>
                </div>

                <div class="glass-effect rounded-lg p-6">
                    <button onclick="openCalculateModal()" class="w-full h-full flex items-center justify-center flex-col">
                        <i class="fas fa-calculator text-3xl text-cyan-300 mb-2"></i>
                        <span class="text-white font-semibold">Calculate Period</span>
                        <span class="text-sky-200 text-xs mt-1">Generate new records</span>
                    </button>
                </div>
            </div>

            {{-- Filters --}}
        <div class="glass-effect rounded-2xl p-6 mb-6">
            <form method="GET" action="{{ route('admin.reimbursements.index') }}" class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label class="block text-sky-200 text-sm font-medium mb-2">Minggu</label>
                    <input type="week" name="week" value="{{ request('week') }}"
                        class="w-full px-4 py-2.5 rounded-xl bg-slate-900/75 border border-sky-400/35 text-white placeholder-slate-400 focus:outline-none focus:border-sky-400"
                        placeholder="Pilih minggu">
                </div>
                <div>
                    <label class="block text-sky-200 text-sm font-medium mb-2">Manager</label>
                    <select name="manager_id" class="w-full px-4 py-2.5 rounded-xl bg-slate-900/75 border border-sky-400/35 text-white focus:outline-none focus:border-sky-400">
                        <option value="" class="bg-slate-800 text-white">Semua Manager</option>
                        @foreach($managers as $manager)
                            <option value="{{ $manager->id }}" class="bg-slate-800 text-white" {{ request('manager_id') == $manager->id ? 'selected' : '' }}>
                                {{ $manager->name }}
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-sky-200 text-sm font-medium mb-2">Status</label>
                    <select name="status" class="w-full px-4 py-2.5 rounded-xl bg-slate-900/75 border border-sky-400/35 text-white focus:outline-none focus:border-sky-400">
                        <option value="" class="bg-slate-800 text-white">Semua Status</option>
                        <option value="pending" class="bg-slate-800 text-white" {{ request('status') == 'pending' ? 'selected' : '' }}>Pending</option>
                        <option value="reimbursed" class="bg-slate-800 text-white" {{ request('status') == 'reimbursed' ? 'selected' : '' }}>Reimbursed</option>
                    </select>
                </div>
                <div class="md:col-span-3 flex gap-2">
                    <button type="submit" class="inline-flex items-center justify-center bg-sky-500 hover:bg-sky-400 text-white px-6 py-2.5 rounded-xl font-semibold transition-all shadow">
                        <i class="fas fa-filter mr-2"></i>Filter
                    </button>
                    <a href="{{ route('admin.reimbursements.index') }}" class="inline-flex items-center justify-center bg-slate-800/80 hover:bg-slate-700 border border-white/15 text-white px-6 py-2.5 rounded-xl font-medium transition-all">
                        <i class="fas fa-times mr-2"></i>Clear
                    </a>
                </div>
            </form>
        </div>

            {{-- Reimbursements Table --}}
            <div
                class="glass-effect rounded-lg overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="min-w-full divide-y divide-white divide-opacity-10">
                        <thead class="bg-white bg-opacity-5">
                            <tr>
                                <th class="px-6 py-3 text-left text-xs font-medium text-sky-200 uppercase tracking-wider">
                                    Manager</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-sky-200 uppercase tracking-wider">
                                    Period</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-sky-200 uppercase tracking-wider">
                                    Payrolls</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-sky-200 uppercase tracking-wider">
                                    Total Amount</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-sky-200 uppercase tracking-wider">
                                    Status</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-sky-200 uppercase tracking-wider">
                                    Reimbursed By</th>
                                <th class="px-6 py-3 text-left text-xs font-medium text-sky-200 uppercase tracking-wider">
                                    Actions</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white divide-opacity-10">
                            @forelse($reimbursements as $reimbursement)
                                <tr class="hover:bg-black hover:bg-opacity-20 transition-all">
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="flex items-center">
                                            <div class="flex-shrink-0 h-10 w-10">
                                                <div
                                                    class="h-10 w-10 rounded-full bg-sky-500 bg-opacity-20 flex items-center justify-center">
                                                    <i class="fas fa-user text-sky-300"></i>
                                                </div>
                                            </div>
                                            <div class="ml-4">
                                                <div class="text-sm font-medium text-white">{{ $reimbursement->manager->name }}
                                                </div>
                                                <div class="text-xs text-sky-300">
                                                    {{ $reimbursement->manager->role->name ?? 'N/A' }}</div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <div class="text-sm text-white">{{ $reimbursement->period_description }}</div>
                                        @if(str_contains((string) $reimbursement->notes, '[Reimburse - Uang RS]'))
                                            <span class="mt-1 inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold uppercase tracking-wider bg-amber-500/25 text-amber-200 border border-amber-400/40">
                                                <i class="fas fa-hospital mr-1"></i>Reimburse (Uang RS)
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span class="text-sm text-white">{{ $reimbursement->payroll_count }} gaji</span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        <span
                                            class="text-sm font-semibold text-emerald-300">{!! $reimbursement->formatted_amount !!}</span>
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if($reimbursement->is_reimbursed)
                                            <span
                                                class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-emerald-500 bg-opacity-20 text-emerald-300">
                                                <i class="fas fa-check mr-1"></i> Reimbursed
                                            </span>
                                        @else
                                            <span
                                                class="px-2 inline-flex text-xs leading-5 font-semibold rounded-full bg-yellow-500 bg-opacity-20 text-yellow-300">
                                                <i class="fas fa-clock mr-1"></i> Pending
                                            </span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap">
                                        @if($reimbursement->reimbursedBy)
                                            <div class="text-sm text-white">{{ $reimbursement->reimbursedBy->name }}</div>
                                            <div class="text-xs text-sky-300">
                                                {{ $reimbursement->reimbursed_at->format('d M Y H:i') }}</div>
                                        @else
                                            <span class="text-xs text-gray-400">-</span>
                                        @endif
                                    </td>
                                    <td class="px-6 py-4 whitespace-nowrap text-sm font-medium">
                                        <a href="{{ route('admin.reimbursements.show', $reimbursement) }}"
                                            class="text-sky-300 hover:text-sky-200 mr-3">
                                            <i class="fas fa-eye"></i> View
                                        </a>
                                        @if(!$reimbursement->is_reimbursed)
                                            <button onclick="markAsReimbursed({{ $reimbursement->id }})"
                                                class="text-emerald-300 hover:text-emerald-200">
                                                <i class="fas fa-check-circle"></i> Reimburse
                                            </button>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr>
                                    <td colspan="7" class="px-6 py-12 text-center text-gray-400">
                                        <i class="fas fa-inbox text-4xl mb-3"></i>
                                        <p>No reimbursement records found.</p>
                                        <button onclick="openCalculateModal()" class="mt-4 text-sky-300 hover:text-sky-200">
                                            <i class="fas fa-plus-circle mr-1"></i>Calculate Period
                                        </button>
                                    </td>
                                </tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>

                {{-- Pagination --}}
                @if($reimbursements->hasPages())
                    <div class="px-6 py-4 border-t border-white border-opacity-10">
                        {{ $reimbursements->links() }}
                    </div>
                @endif
            </div>
        </div>
    </div>

    {{-- Calculate Period Modal --}}
    <div id="calculateModal" class="fixed inset-0 bg-black bg-opacity-50 hidden flex items-center justify-center z-50">
        <div
            class="bg-slate-900 rounded-2xl p-8 max-w-md w-full mx-4 border border-sky-400 border-opacity-30 elegant-shadow">
            <div class="flex justify-between items-start mb-6">
                <div>
                    <h3 class="text-2xl font-bold text-white mb-2">
                        <i class="fas fa-calculator mr-2"></i>Calculate Period
                    </h3>
                    <p class="text-sky-200 text-sm">Generate reimbursement records for a period</p>
                </div>
                <button onclick="closeCalculateModal()" class="text-gray-400 hover:text-white">
                    <i class="fas fa-times text-xl"></i>
                </button>
            </div>

            <form id="calculateForm" onsubmit="submitCalculate(event)">
            @csrf
            <div class="space-y-4">
                <div>
                    <label class="block text-sky-200 text-sm font-medium mb-2">Pilih Minggu</label>
                    <input type="week" id="calc_week" required 
                        class="w-full px-4 py-2 rounded-lg bg-white bg-opacity-10 border border-white border-opacity-20 text-white focus:outline-none focus:border-sky-400">
                </div>
                <div class="flex gap-3 pt-4">
                    <button type="submit" class="flex-1 bg-emerald-500 hover:bg-emerald-600 text-white px-6 py-3 rounded-lg font-medium transition-all">
                        <i class="fas fa-check mr-2"></i>Calculate
                    </button>
                    <button type="button" onclick="closeCalculateModal()" 
                        class="flex-1 bg-gray-500 hover:bg-gray-600 text-white px-6 py-3 rounded-lg font-medium transition-all">
                        <i class="fas fa-times mr-2"></i>Cancel
                    </button>
                </div>
            </div>
        </form>
        </div>
    </div>

    <script>
        function openCalculateModal() {
            document.getElementById('calculateModal').classList.remove('hidden');
            document.getElementById('calculateModal').classList.add('flex');
        }

        function closeCalculateModal() {
            document.getElementById('calculateModal').classList.add('hidden');
            document.getElementById('calculateModal').classList.remove('flex');
        }

        function submitCalculate(event) {
    event.preventDefault();
    
    const weekInput = document.getElementById('calc_week').value;
    if (!weekInput) {
        alert('Silakan pilih minggu');
        return;
    }
    
    // Convert week input (YYYY-Www) to start and end dates
    const [year, week] = weekInput.split('-W');
    const firstDayOfYear = new Date(year, 0, 1);
    const daysOffset = (parseInt(week) - 1) * 7;
    const weekStart = new Date(firstDayOfYear.getTime() + daysOffset * 24 * 60 * 60 * 1000);
    
    // Adjust to Monday (week starts on Monday)
    const dayOfWeek = weekStart.getDay();
    const diff = dayOfWeek === 0 ? -6 : 1 - dayOfWeek;
    weekStart.setDate(weekStart.getDate() + diff);
    
    const weekEnd = new Date(weekStart);
    weekEnd.setDate(weekStart.getDate() + 6); // Sunday
    
    const periodStart = weekStart.toISOString().split('T')[0];
    const periodEnd = weekEnd.toISOString().split('T')[0];
    
    fetch('{{ route("admin.reimbursements.calculate") }}', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json',
            'X-CSRF-TOKEN': '{{ csrf_token() }}'
        },
        body: JSON.stringify({
            period_start: periodStart,
            period_end: periodEnd
        })
    })
    .then(response => response.json())
    .then(data => {
        if (data.success) {
            Swal.fire({
                title: 'Berhasil!',
                text: data.message,
                icon: 'success',
                confirmButtonColor: '#10b981'
            }).then(() => {
                window.location.reload();
            });
        } else {
            Swal.fire({
                title: 'Gagal',
                text: data.message,
                icon: 'error',
                confirmButtonColor: '#ef4444'
            });
        }
    })
    .catch(error => {
        Swal.fire('Error', error.message, 'error');
    });
}
        function markAsReimbursed(reimbursementId) {
            Swal.fire({
                title: 'Konfirmasi Reimbursement',
                text: 'Apakah Anda yakin ingin menandai record ini sebagai sudah direimburse?',
                icon: 'question',
                input: 'textarea',
                inputPlaceholder: 'Tambahkan catatan (opsional)...',
                showCancelButton: true,
                confirmButtonText: 'Ya, Tandai',
                cancelButtonText: 'Batal',
                confirmButtonColor: '#10b981',
                cancelButtonColor: '#6b7280',
                reverseButtons: true,
                background: '#0f172a',
                color: '#ffffff'
            }).then((result) => {
                if (result.isConfirmed) {
                    const notes = result.value;
                    
                    fetch(`/admin/reimbursements/${reimbursementId}/reimburse`, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            notes: notes
                        })
                    })
                    .then(response => response.json())
                    .then(data => {
                        if (data.success) {
                            Swal.fire('Berhasil!', data.message, 'success').then(() => {
                                window.location.reload();
                            });
                        } else {
                            Swal.fire('Gagal', data.message, 'error');
                        }
                    })
                    .catch(error => {
                        Swal.fire('Error', error.message, 'error');
                    });
                }
            });
        }
    </script>
@endsection