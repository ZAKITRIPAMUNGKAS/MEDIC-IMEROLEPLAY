<?php

namespace App\Http\Controllers\Portal;

use App\Http\Controllers\Controller;
use App\Models\MemberCertification;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class IeContractController extends Controller
{
    private function checkIsIe(): void
    {
        $user = Auth::user();
        if (!$user->isAdmin() && !$user->isExecutiveOrAbove() && !$user->isInDivision('ie')) {
            abort(403, 'Hanya divisi IE yang dapat menerbitkan Surat Perjanjian Kontrak Medis.');
        }
    }

    /**
     * GET /portal/ie/contracts
     * Daftar seluruh surat perjanjian kontrak medis.
     */
    public function index(Request $request)
    {
        $this->checkIsIe();
        $user = Auth::user();
        $hospital = $user->hospital ?? 'alta';

        $search = trim((string) $request->get('q', ''));
        $certStatus = $request->get('cert_status', 'all'); // all, sudah, belum
        if (!in_array($certStatus, ['all', 'sudah', 'belum'], true)) {
            $certStatus = 'all';
        }

        // IDs of members in this hospital who already have an active medical contract
        $usersWithActiveContractIds = MemberCertification::where('type', 'medical_contract')
            ->where('status', 'active')
            ->whereHas('user', fn ($q) => $q->where('hospital', $hospital))
            ->pluck('user_id')
            ->unique()
            ->values();

        // Dropdown list: ONLY medical staff who do NOT yet have an active contract
        $staffListQuery = User::where('users.hospital', $hospital)
            ->whereNotNull('users.role_id')
            ->with(['role', 'medicRole'])
            ->orderByRoleLevel();

        if ($usersWithActiveContractIds->isNotEmpty()) {
            $staffListQuery->whereNotIn('users.id', $usersWithActiveContractIds->all());
        }

        $staffList = $staffListQuery->get([
            'users.id',
            'users.name',
            'users.staff_id',
            'users.citizen_id',
            'users.role_id',
            'users.medic_role_id',
            'users.batch',
            'users.is_active',
        ]);

        // Counts for filter pills
        $totalContractsCount = MemberCertification::where('type', 'medical_contract')
            ->whereHas('user', fn ($q) => $q->where('hospital', $hospital))
            ->count();
        $sudahCount = $usersWithActiveContractIds->count();
        $belumCount = $staffList->count();

        // Bottom table data based on filter
        $contracts = collect();
        $uncontractedStaff = collect();

        if ($certStatus === 'belum') {
            $uncontractedQuery = User::where('users.hospital', $hospital)
                ->whereNotNull('users.role_id')
                ->with(['role', 'medicRole'])
                ->orderByRoleLevel();

            if ($usersWithActiveContractIds->isNotEmpty()) {
                $uncontractedQuery->whereNotIn('users.id', $usersWithActiveContractIds->all());
            }

            if ($search !== '') {
                $uncontractedQuery->where(function ($q) use ($search) {
                    $q->where('users.name', 'like', "%{$search}%")
                        ->orWhere('users.staff_id', 'like', "%{$search}%")
                        ->orWhere('users.citizen_id', 'like', "%{$search}%");
                });
            }

            $uncontractedStaff = $uncontractedQuery->paginate(30)->withQueryString();
        } else {
            $query = MemberCertification::with(['user:id,name,staff_id', 'issuedBy:id,name'])
                ->where('type', 'medical_contract')
                ->whereHas('user', fn ($q) => $q->where('hospital', $hospital))
                ->latest();

            if ($certStatus === 'sudah') {
                $query->where('status', 'active');
            }

            if ($search !== '') {
                $query->where(function ($q) use ($search) {
                    $q->whereHas('user', fn ($uq) => $uq->where('name', 'like', "%{$search}%")
                        ->orWhere('staff_id', 'like', "%{$search}%"))
                        ->orWhere('certificate_number', 'like', "%{$search}%");
                });
            }

            $contracts = $query->paginate(30)->withQueryString();
        }

        return view('portal.ie.index', compact(
            'contracts',
            'uncontractedStaff',
            'staffList',
            'certStatus',
            'search',
            'totalContractsCount',
            'sudahCount',
            'belumCount'
        ));
    }

    /**
     * POST /portal/ie/contracts
     * Terbitkan surat perjanjian kontrak medis — otomatis sync ke profil anggota.
     */
    public function store(Request $request)
    {
        $this->checkIsIe();

        $validated = $request->validate([
            'user_id'            => 'required|exists:users,id',
            'title'              => 'required|string|max:255',
            'certificate_number' => 'nullable|string|max:100',
            'issue_date'         => 'required|date',
            'expiry_date'        => 'nullable|date',
            'notes'              => 'nullable|string|max:500',
            'file'               => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $filePath = null;
        if ($request->hasFile('file')) {
            $filePath = $request->file('file')->store('certifications/ie', 'public');
        }

        // Auto-generate nomor kontrak resmi IE jika tidak diisi manual
        $certNumber = $validated['certificate_number'] ?? null;
        if (empty($certNumber)) {
            $issueDate = \Carbon\Carbon::parse($validated['issue_date'] ?? now());
            $monthRomans = [1=>'I', 2=>'II', 3=>'III', 4=>'IV', 5=>'V', 6=>'VI', 7=>'VII', 8=>'VIII', 9=>'IX', 10=>'X', 11=>'XI', 12=>'XII'];
            $roman = $monthRomans[(int)$issueDate->format('n')] ?? 'IX';
            $year = $issueDate->format('Y');
            $count = MemberCertification::where('type', 'medical_contract')->whereYear('issue_date', $year)->count() + 1;
            $certNumber = sprintf('%03d/IER-IMC/KK/%s/%s', $count, $roman, $year);
        }

        $cert = MemberCertification::create([
            'user_id'            => $validated['user_id'],
            'type'               => 'medical_contract',
            'division'           => 'ie',
            'title'              => $validated['title'],
            'certificate_number' => $certNumber,
            'issued_by_user_id'  => Auth::id(),
            'issue_date'         => $validated['issue_date'],
            'expiry_date'        => $validated['expiry_date'] ?? null,
            'file_path'          => $filePath,
            'notes'              => $validated['notes'] ?? null,
            'status'             => 'active',
        ]);

        if (empty($filePath)) {
            $filePath = \App\Services\CertificateGeneratorService::generate($cert);
            $cert->update(['file_path' => $filePath]);
        }

        return redirect()->route('portal.ie.index')
            ->with('success', 'Surat Perjanjian Kontrak Medis berhasil diterbitkan dan otomatis sinkron ke profil anggota.');
    }

    /**
     * POST /portal/ie/contracts/{certification}/revoke
     */
    public function revoke(MemberCertification $certification)
    {
        $this->checkIsIe();
        abort_unless($certification->type === 'medical_contract', 404);

        $certification->update(['status' => 'revoked']);
        return back()->with('success', 'Kontrak medis ' . $certification->user->name . ' dicabut.');
    }
}
