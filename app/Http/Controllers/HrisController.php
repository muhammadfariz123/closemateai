<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Carbon\Carbon;
use App\Models\HrisSetting;
use App\Models\HrisEmployee;
use App\Models\HrisAttendance;
use App\Models\HrisLeave;
use App\Models\HrisOvertime;
use App\Models\HrisPayroll;
use App\Models\HrisAnnouncement;
use App\Models\User;

class HrisController extends Controller
{
    /**
     * Get currently authenticated HRIS User
     */
    protected function getCurrentAuthUser(): ?User
    {
        $userId = Auth::id() ?: session('hris_user_id');
        return $userId ? User::find($userId) : null;
    }

    /**
     * Check if current authenticated User has Owner/Admin privileges
     */
    protected function isAdminUser(): bool
    {
        $user = $this->getCurrentAuthUser();
        if (!$user) {
            return false;
        }
        // Finance & Accounting can manage payrolls alongside Owner (RBAC table)
        if ($user->isOwner() || $user->isFinance()) {
            return true;
        }
        if (in_array(strtolower((string) $user->role), ['owner', 'admin', 'hr', 'supervisor', 'finance'], true)) {
            return true;
        }
        $emp = HrisEmployee::where('user_id', $user->getEffectiveOwnerId())
            ->where('auth_user_id', $user->id)
            ->first();
        return $emp && in_array(strtolower((string) $emp->role), ['owner', 'admin', 'hr', 'supervisor'], true);
    }

    /**
     * BUG-25 & SEC-04: Resolve employee strictly from authenticated user session, never browser employee_id
     */
    protected function resolveAuthEmployee(int $ownerId, Request $request = null): ?HrisEmployee
    {
        $user = $this->getCurrentAuthUser();
        if (!$user) {
            return null;
        }

        $employee = HrisEmployee::where('user_id', $ownerId)
            ->where(function ($q) use ($user) {
                $q->where('auth_user_id', $user->id)
                  ->orWhereRaw('LOWER(email) = ?', [strtolower($user->email)]);
            })
            ->first();

        if (!$employee && session('hris_active_emp_id') && $this->isAdminUser()) {
            $employee = HrisEmployee::where('user_id', $ownerId)->find(session('hris_active_emp_id'));
        }

        return $employee;
    }

    /**
     * SEC-04: Enforce Laravel Policy using the currently authenticated HRIS user.
     */
    protected function authorizeForCurrentUser(string $ability, object $model): void
    {
        $authUser = $this->getCurrentAuthUser();
        if (!$authUser) {
            abort(401, 'Unauthorized');
        }
        \Illuminate\Support\Facades\Gate::forUser($authUser)->authorize($ability, $model);
    }

    /**
     * Abort with 403 JSON if caller is not Owner/Admin
     */
    protected function requireAdmin()
    {
        if (!$this->isAdminUser()) {
            abort(response()->json([
                'success' => false,
                'message' => 'Akses ditolak: Fitur ini hanya untuk Owner / Admin Studio.'
            ], 403));
        }
    }

    /**
     * Resolve current owner/user ID
     */
    protected function getOwnerId(): int
    {
        User::ensurePenapictOwner();

        $userId = Auth::id() ?: session('hris_user_id');
        if ($userId) {
            $user = User::find($userId);
            if ($user) {
                return $user->getEffectiveOwnerId();
            }
        }

        abort(401, 'Unauthorized');
    }

    /**
     * Ensure default settings and owner employee exist without seeding dummy staff
     */
    protected function ensureDefaultData(int $ownerId)
    {
        if ($ownerId <= 0) return;

        // 1. Settings (Studio Utama default coordinates)
        $settings = HrisSetting::where('user_id', $ownerId)->first();
        if (!$settings) {
            $ownerUser = User::find($ownerId);
            $studioName = ($ownerUser && $ownerUser->business_name) ? $ownerUser->business_name : 'Studio Utama';
            $settings = HrisSetting::create([
                'user_id' => $ownerId,
                'studio_name' => $studioName,
                'studio_address' => 'Belum diatur — buka menu Pengaturan Studio untuk menentukan titik GPS studio.',
                'studio_lat' => 0,
                'studio_lng' => 0,
                'radius_meters' => 100,
                'work_start_time' => '08:00',
                'work_end_time' => '17:00',
                'late_tolerance_minutes' => 15,
                'overtime_rate_per_hour' => 25000,
                'late_penalty_per_hour' => 20000,
            ]);
        }

        // 2. Link owner employee profile if logged in
        $userId = Auth::id() ?: session('hris_user_id');
        $user = $userId ? User::find($userId) : null;
        if ($user && ($user->role === 'owner' || $user->id === $ownerId || empty($user->owner_id))) {
            $ownerEmp = HrisEmployee::where('user_id', $ownerId)
                ->where(function($q) use ($user) {
                    $q->where('auth_user_id', $user->id)
                      ->orWhere('email', $user->email);
                })->first();

            if (!$ownerEmp) {
                HrisEmployee::create([
                    'user_id' => $ownerId,
                    'auth_user_id' => $user->id,
                    'employee_code' => 'ADM-001',
                    'name' => $user->name ?: 'Administrator / Owner',
                    'email' => $user->email,
                    'phone' => $user->phone ?: '',
                    'division' => 'HR & Admin',
                    'position' => 'Owner Studio',
                    'role' => 'owner',
                    'base_salary' => 6000000,
                    'allowance' => 1000000,
                    'leave_balance' => 12,
                    'status' => 'active',
                ]);
            }
        }
    }

    /**
     * Render the pure mobile PWA application
     */
    public function index(Request $request)
    {
        if (!Auth::check() && !session('hris_user_id')) {
            return redirect('/');
        }

        $ownerId = $this->getOwnerId();
        $this->ensureDefaultData($ownerId);

        $settings = HrisSetting::where('user_id', $ownerId)->first();
        return view('hris.index', compact('settings'));
    }

    /**
     * API: Login
     */
    public function login(Request $request)
    {
        User::ensurePenapictOwner();

        $email = strtolower(trim((string) $request->input('email')));
        $password = (string) $request->input('password');

        if (!$email || !$password) {
            return response()->json(['success' => false, 'message' => 'Masukkan email dan password akun terlebih dahulu.'], 422);
        }

        // Strict verification against registered User accounts in database
        $user = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if (!$user || empty($user->password) || !Hash::check($password, $user->password)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah, atau akun belum didaftarkan oleh Owner studio.'
            ], 401);
        }

        // Verify TeamMember active status if admin_cs or production
        if (($user->role === 'admin_cs' || $user->isProduction()) && $user->owner_id) {
            $member = \App\Models\TeamMember::whereRaw('LOWER(email) = ?', [$email])
                ->where('user_id', $user->owner_id)
                ->first();
            if ($member && $member->status === 'inactive') {
                return response()->json([
                    'success' => false,
                    'message' => 'Akun Anda saat ini sedang dinonaktifkan oleh Owner.'
                ], 403);
            }
        }

        $ownerId = $user->getEffectiveOwnerId();
        $this->ensureDefaultData($ownerId);

        $employee = HrisEmployee::where('auth_user_id', $user->id)->first()
                 ?: HrisEmployee::whereRaw('LOWER(email) = ?', [$email])->first();

        if ($employee && $employee->status === 'inactive') {
            return response()->json([
                'success' => false,
                'message' => 'Akun karyawan Anda saat ini sedang dinonaktifkan oleh Owner.'
            ], 403);
        }

        if (!$employee && $user->isOwner()) {
            $employee = HrisEmployee::create([
                'user_id' => $ownerId,
                'auth_user_id' => $user->id,
                'employee_code' => 'ADM-001',
                'name' => $user->name ?: 'Penapict Studio',
                'email' => $user->email,
                'division' => 'HR & Admin',
                'position' => 'Owner Studio',
                'role' => 'owner',
                'base_salary' => 6000000,
                'allowance' => 1000000,
                'leave_balance' => 12,
                'status' => 'active',
            ]);
        }

        // Allow Owner, Finance, Admin CS, Divisi Produksi, Karyawan (BUG-34 / SEC-09)
        if (!$employee && ($user->isAdminCs() || $user->isProduction() || $user->isFinance())) {
            $empCount = HrisEmployee::where('user_id', $ownerId)->count() + 1;
            $div = $user->isProduction() ? 'Produksi' : ($user->isFinance() ? 'Finance' : 'Customer Service');
            $pos = $user->isProduction() ? 'Divisi Produksi' : ($user->isFinance() ? 'Finance & Accounting' : 'Admin CS');
            $employee = HrisEmployee::create([
                'user_id' => $ownerId,
                'auth_user_id' => $user->id,
                'employee_code' => 'KRY-' . str_pad($empCount, 3, '0', STR_PAD_LEFT),
                'name' => $user->name ?: 'Staff Studio',
                'email' => $user->email,
                'division' => $div,
                'position' => $pos,
                'role' => 'karyawan',
                'base_salary' => 3500000,
                'allowance' => 500000,
                'leave_balance' => 12,
                'status' => 'active',
            ]);
        }

        if (!$employee) {
            return response()->json([
                'success' => false,
                'message' => 'Profil karyawan belum terdaftar di HRIS. Hubungi Owner studio.'
            ], 403);
        }

        Auth::login($user, true);
        session(['hris_user_id' => $user->id]);
        session(['hris_active_emp_id' => $employee->id]);

        $isOwnerOrAdmin = $user->hasOwnerAccess()
            || in_array(strtolower((string) $user->role), ['owner', 'admin', 'hr', 'supervisor', 'finance'])
            || in_array(strtolower((string) $employee->role), ['owner', 'admin', 'hr', 'supervisor']);

        return response()->json([
            'success' => true,
            'message' => 'Berhasil masuk aplikasi!',
            'csrf_token' => csrf_token(),
            'user' => $user,
            'employee' => $employee,
            'role' => $isOwnerOrAdmin ? 'owner' : 'karyawan',
            'user_role' => $user->getNormalizedRole(),
            'is_admin' => $isOwnerOrAdmin,
        ]);
    }

    /**
     * API: Public Registration is disabled (only Owner can create accounts)
     */
    public function register(Request $request)
    {
        return response()->json([
            'success' => false,
            'message' => 'Pendaftaran ditutup. Hubungi Owner studio.'
        ], 403);
    }

    /**
     * API: Logout
     */
    public function logout(Request $request)
    {
        Auth::logout();
        session()->forget(['hris_user_id', 'hris_active_emp_id', 'pending_2fa_user_id', 'pending_2fa_source']);
        return response()->json([
            'success' => true,
            'csrf_token' => csrf_token(),
            'message' => 'Berhasil keluar aplikasi.',
        ]);
    }

    /**
     * API: Initial Data (User, Employee, Settings, Today's Attendance)
     */
    public function getInitialData(Request $request)
    {
        $ownerId = $this->getOwnerId();
        $this->ensureDefaultData($ownerId);

        $settings = HrisSetting::where('user_id', $ownerId)->first();

        // Shifts list
        $shifts = [
            ['name' => 'Shift Pagi (08:00 - 17:00 WIB)', 'start_time' => '08:00', 'end_time' => '17:00'],
            ['name' => 'Shift Siang (12:00 - 21:00 WIB)', 'start_time' => '12:00', 'end_time' => '21:00'],
        ];

        $userId = Auth::id() ?: session('hris_user_id');
        $user = $userId ? User::find($userId) : null;
        $empId = session('hris_active_emp_id');

        $employee = null;
        if ($empId && $this->isAdminUser()) {
            $employee = HrisEmployee::where('user_id', $ownerId)->find($empId);
        }
        if (!$employee && $user) {
            $employee = HrisEmployee::where('user_id', $ownerId)->where('auth_user_id', $user->id)->first()
                     ?: HrisEmployee::where('user_id', $ownerId)->whereRaw('LOWER(email) = ?', [strtolower($user->email)])->first();
            if ($employee) {
                session(['hris_active_emp_id' => $employee->id]);
            }
        }

        // If not logged in, return logged-out state
        if (!$user || !$employee) {
            return response()->json([
                'success' => true,
                'is_logged_in' => false,
                'settings' => $settings,
                'employee' => null,
                'employees' => [],
                'role' => 'guest',
                'is_admin' => false,
                'shifts' => $shifts,
                'today_attendance' => null,
                'server_time' => Carbon::now()->toIso8601String(),
            ]);
        }

        $isOwnerOrAdmin = $this->isAdminUser();

        $employees = $isOwnerOrAdmin
            ? HrisEmployee::where('user_id', $ownerId)->orderBy('employee_code')->get()
            : [$employee];

        $today = Carbon::today()->toDateString();
        $todayAttendance = HrisAttendance::where('user_id', $ownerId)
            ->where('employee_id', $employee->id)
            ->whereDate('date', $today)
            ->first();

        return response()->json([
            'success' => true,
            'is_logged_in' => true,
            'csrf_token' => csrf_token(),
            'settings' => $settings,
            'employee' => $employee,
            'employees' => $employees,
            'role' => $isOwnerOrAdmin ? 'owner' : 'karyawan',
            'user_role' => $user->getNormalizedRole(),
            'is_admin' => $isOwnerOrAdmin,
            'shifts' => $shifts,
            'today_attendance' => $todayAttendance,
            'server_time' => Carbon::now()->toIso8601String(),
        ]);
    }

    /**
     * Calculate Distance in meters between 2 coordinates using Haversine formula
     */
    private function calculateDistance($lat1, $lon1, $lat2, $lon2)
    {
        $earthRadius = 6371000; // in meters
        $latFrom = deg2rad($lat1);
        $lonFrom = deg2rad($lon1);
        $latTo = deg2rad($lat2);
        $lonTo = deg2rad($lon2);

        $latDelta = $latTo - $latFrom;
        $lonDelta = $lonTo - $lonFrom;

        $angle = 2 * asin(sqrt(pow(sin($latDelta / 2), 2) +
            cos($latFrom) * cos($latTo) * pow(sin($lonDelta / 2), 2)));
        return $angle * $earthRadius;
    }

    /**
     * API: Clock In
     */
    /**
     * API: Clock In (BUG-25: Mandatory GPS without studio fallback & strict session employee)
     */
    public function clockIn(Request $request)
    {
        $ownerId = $this->getOwnerId();
        $employee = $this->resolveAuthEmployee($ownerId, $request);

        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Profil karyawan tidak ditemukan pada sesi Anda.'], 404);
        }

        $today = Carbon::today('Asia/Jakarta')->toDateString();
        $existing = HrisAttendance::where('user_id', $ownerId)
            ->where('employee_id', $employee->id)
            ->whereDate('date', $today)
            ->first();

        if ($existing && $existing->clock_in) {
            return response()->json([
                'success' => false,
                'message' => 'Sudah Absen Masuk: Anda sudah melakukan Clock In hari ini pada ' . Carbon::parse($existing->clock_in)->format('H:i') . ' WIB.'
            ], 422);
        }

        // BUG-25: Never fall back to studio coordinates if GPS is missing or invalid!
        $rawLat = $request->input('lat');
        $rawLng = $request->input('lng');
        if (
            $rawLat === null || $rawLng === null ||
            !is_numeric($rawLat) || !is_numeric($rawLng) ||
            ((float) $rawLat === 0.0 && (float) $rawLng === 0.0) ||
            (float) $rawLat < -90 || (float) $rawLat > 90 ||
            (float) $rawLng < -180 || (float) $rawLng > 180
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Aktifkan lokasi GPS perangkat Anda sebelum melakukan Clock In.',
                'location_status' => 'unknown_location',
            ], 422);
        }

        $lat = (float) $rawLat;
        $lng = (float) $rawLng;
        $accuracy = is_numeric($request->input('accuracy')) ? (float) $request->input('accuracy') : null;

        $settings = HrisSetting::where('user_id', $ownerId)->first();
        if (!$settings || $settings->studio_lat === null || $settings->studio_lng === null || ((float) $settings->studio_lat === 0.0 && (float) $settings->studio_lng === 0.0)) {
            return response()->json([
                'success' => false,
                'message' => 'Lokasi studio belum diatur Owner.',
                'location_status' => 'studio_not_configured',
            ], 422);
        }
        $studioLat = (float) $settings->studio_lat;
        $studioLng = (float) $settings->studio_lng;
        $radiusAllowed = max(10, intval($settings->radius_meters ?: 100));

        $photo = $request->input('photo');
        if (!$photo) {
            return response()->json(['success' => false, 'message' => 'Foto kamera selfie wajah wajib diambil.'], 422);
        }

        $distance = round($this->calculateDistance($lat, $lng, $studioLat, $studioLng), 1);
        $isMarketing = $employee->isMarketing();
        $isBypass = $isMarketing || $employee->canManage();
        $isInsideRadius = $distance <= $radiusAllowed;
        $locationStatus = $isInsideRadius ? 'inside_radius' : 'outside_radius';

        if (!$isBypass && !$isInsideRadius) {
            return response()->json([
                'success' => false,
                'message' => "Di Luar Radius Studio: Lokasi Anda berjarak {$distance}m dari Studio (Maksimal {$radiusAllowed}m). Silakan masuk ke area studio terlebih dahulu.",
                'distance' => $distance,
                'allowed_radius' => $radiusAllowed,
                'location_status' => 'outside_radius',
            ], 422);
        }

        $now = Carbon::now('Asia/Jakarta');
        $workStart = $settings ? $settings->work_start_time : '08:00';
        $toleranceMins = $settings ? $settings->late_tolerance_minutes : 15;
        $startTime = Carbon::parse($today . ' ' . $workStart, 'Asia/Jakarta');
        $lateThreshold = (clone $startTime)->addMinutes($toleranceMins);

        $status = 'hadir';
        $lateMinutes = 0;
        if ($now->greaterThan($lateThreshold)) {
            $status = 'terlambat';
            $lateMinutes = (int) round(abs($now->diffInMinutes($startTime)));
        }

        if (!$existing) {
            $attendance = new HrisAttendance([
                'user_id' => $ownerId,
                'employee_id' => $employee->id,
                'date' => $today,
            ]);
        } else {
            $attendance = $existing;
        }
        $attendance->clock_in = $now;
        $attendance->clock_in_photo = $photo;
        $attendance->clock_in_lat = $lat;
        $attendance->clock_in_lng = $lng;
        $attendance->distance_meters = $distance;
        $attendance->accuracy = $accuracy;
        $attendance->location_status = $locationStatus;
        $attendance->status = $status;
        $attendance->late_minutes = $lateMinutes;
        $attendance->is_marketing_bypass = $isMarketing && !$isInsideRadius;
        $attendance->notes = $isMarketing && !$isInsideRadius ? 'Marketing · Bebas Jarak Lokasi' : null;
        $attendance->save();

        return response()->json([
            'success' => true,
            'message' => 'Absensi Berhasil: Clock In berhasil dicatat!',
            'attendance' => $attendance,
            'status' => $status,
            'distance' => $distance,
            'location_status' => $locationStatus,
            'late_minutes' => $lateMinutes,
        ]);
    }

    /**
     * API: Clock Out (BUG-25)
     */
    public function clockOut(Request $request)
    {
        $ownerId = $this->getOwnerId();
        $employee = $this->resolveAuthEmployee($ownerId, $request);

        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Profil karyawan tidak ditemukan pada sesi Anda.'], 404);
        }

        $today = Carbon::today('Asia/Jakarta')->toDateString();
        $attendance = HrisAttendance::where('user_id', $ownerId)
            ->where('employee_id', $employee->id)
            ->whereDate('date', $today)
            ->first();

        if (!$attendance || !$attendance->clock_in) {
            return response()->json([
                'success' => false,
                'message' => 'Anda belum melakukan Clock In hari ini. Silakan lakukan Clock In terlebih dahulu sebelum Clock Out.'
            ], 422);
        }

        if ($attendance->clock_out) {
            return response()->json([
                'success' => false,
                'message' => 'Sudah Clock Out: Anda sudah melakukan Clock Out hari ini pada ' . Carbon::parse($attendance->clock_out)->format('H:i') . ' WIB.'
            ], 422);
        }

        $rawLat = $request->input('lat');
        $rawLng = $request->input('lng');
        if (
            $rawLat === null || $rawLng === null ||
            !is_numeric($rawLat) || !is_numeric($rawLng) ||
            ((float) $rawLat === 0.0 && (float) $rawLng === 0.0) ||
            (float) $rawLat < -90 || (float) $rawLat > 90 ||
            (float) $rawLng < -180 || (float) $rawLng > 180
        ) {
            return response()->json([
                'success' => false,
                'message' => 'Aktifkan lokasi GPS perangkat Anda sebelum melakukan Clock Out.',
                'location_status' => 'unknown_location',
            ], 422);
        }

        $lat = (float) $rawLat;
        $lng = (float) $rawLng;
        $accuracy = is_numeric($request->input('accuracy')) ? (float) $request->input('accuracy') : $attendance->accuracy;
        $photo = $request->input('photo');

        $settings = HrisSetting::where('user_id', $ownerId)->first();
        if (!$settings || $settings->studio_lat === null || $settings->studio_lng === null || ((float) $settings->studio_lat === 0.0 && (float) $settings->studio_lng === 0.0)) {
            return response()->json([
                'success' => false,
                'message' => 'Lokasi studio belum diatur Owner.',
                'location_status' => 'studio_not_configured',
            ], 422);
        }
        $studioLat = (float) $settings->studio_lat;
        $studioLng = (float) $settings->studio_lng;
        $radiusAllowed = max(10, intval($settings->radius_meters ?: 100));

        $outDistance = round($this->calculateDistance($lat, $lng, $studioLat, $studioLng), 1);
        $isMarketing = $employee->isMarketing();
        $isBypass = $isMarketing || $employee->canManage();
        $isInsideRadius = $outDistance <= $radiusAllowed;
        $locationStatus = $isInsideRadius ? 'inside_radius' : 'outside_radius';

        if (!$isBypass && !$isInsideRadius) {
            return response()->json([
                'success' => false,
                'message' => "Di Luar Radius Studio: Lokasi Clock Out Anda berjarak {$outDistance}m dari Studio (Maksimal {$radiusAllowed}m).",
                'distance' => $outDistance,
                'allowed_radius' => $radiusAllowed,
                'location_status' => 'outside_radius',
            ], 422);
        }

        $now = Carbon::now('Asia/Jakarta');
        $attendance->clock_out = $now;
        if ($photo) $attendance->clock_out_photo = $photo;
        $attendance->clock_out_lat = $lat;
        $attendance->clock_out_lng = $lng;
        if ($accuracy !== null) $attendance->accuracy = $accuracy;
        $attendance->location_status = $locationStatus;
        $attendance->save();

        return response()->json([
            'success' => true,
            'message' => 'Clock Out berhasil dicatat! Terima kasih atas dedikasi Anda hari ini.',
            'attendance' => $attendance,
            'distance' => $outDistance,
            'location_status' => $locationStatus,
        ]);
    }

    /**
     * SEC-04: Enforce strict tenant & role-based employee scoping on HRIS list queries.
     */
    protected function applyEmployeeScope(Request $request, $query, int $ownerId): ?\Illuminate\Http\JsonResponse
    {
        $isOwnerOrAdmin = $this->isAdminUser();
        $activeEmp = ($isOwnerOrAdmin && session('hris_active_emp_id'))
            ? (HrisEmployee::where('user_id', $ownerId)->find(session('hris_active_emp_id')) ?: $this->resolveAuthEmployee($ownerId, $request))
            : $this->resolveAuthEmployee($ownerId, $request);

        if (!$isOwnerOrAdmin) {
            if ($activeEmp) {
                $query->where('employee_id', $activeEmp->id);
            } else {
                $query->whereRaw('1 = 0');
            }
            return null;
        }

        if ($request->filled('employee_id')) {
            $targetEmp = HrisEmployee::findForOwner($ownerId, $request->input('employee_id'));
            if (!$targetEmp) {
                return response()->json(['success' => false, 'message' => 'Karyawan tidak ditemukan.'], 404);
            }
            $this->authorizeForCurrentUser('view', $targetEmp);
            $query->where('employee_id', $targetEmp->id);
        } elseif ($activeEmp && !$request->boolean('all')) {
            $query->where('employee_id', $activeEmp->id);
        }

        return null;
    }

    /**
     * API: Attendance History
     */
    public function getAttendanceHistory(Request $request)
    {
        $ownerId = $this->getOwnerId();
        $month = $request->input('month', Carbon::now()->format('Y-m'));

        $query = HrisAttendance::where('user_id', $ownerId);
        if ($denied = $this->applyEmployeeScope($request, $query, $ownerId)) {
            return $denied;
        }

        $attendances = $query->where('date', 'like', "{$month}%")
            ->orderByDesc('date')
            ->take(30)
            ->get();

        return response()->json([
            'success' => true,
            'attendances' => $attendances,
        ]);
    }

    /**
     * API: Submit Leave
     */
    public function submitLeave(Request $request)
    {
        $ownerId = $this->getOwnerId();
        $employee = $this->resolveAuthEmployee($ownerId, $request);

        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Karyawan tidak ditemukan pada sesi Anda.'], 404);
        }

        $startDate = Carbon::parse($request->input('start_date'));
        $endDate = Carbon::parse($request->input('end_date'));

        if ($endDate->lessThan($startDate)) {
            return response()->json(['success' => false, 'message' => 'Tanggal selesai tidak boleh sebelum tanggal mulai.'], 422);
        }

        $reason = trim($request->input('reason'));
        if (!$reason) {
            return response()->json(['success' => false, 'message' => 'Alasan Wajib Diisi: Isi keterangan alasan pengajuan cuti.'], 422);
        }

        $totalDays = max(1, $startDate->diffInDays($endDate) + 1);

        $leave = HrisLeave::create([
            'user_id' => $ownerId,
            'employee_id' => $employee->id,
            'type' => $request->input('type', 'Cuti Tahunan'),
            'start_date' => $startDate->toDateString(),
            'end_date' => $endDate->toDateString(),
            'total_days' => $totalDays,
            'reason' => $reason,
            'status' => 'pending',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan Terkirim: Pengajuan cuti berhasil dikirim ke database dan menunggu persetujuan.',
            'leave' => $leave,
        ]);
    }

    /**
     * API: Get Leaves
     */
    public function getLeaves(Request $request)
    {
        $ownerId = $this->getOwnerId();
        $query = HrisLeave::where('user_id', $ownerId)->with('employee');
        if ($denied = $this->applyEmployeeScope($request, $query, $ownerId)) {
            return $denied;
        }

        $leaves = $query->orderByDesc('created_at')->get();

        return response()->json([
            'success' => true,
            'leaves' => $leaves,
        ]);
    }

    /**
     * API: Submit Overtime
     */
    public function submitOvertime(Request $request)
    {
        $ownerId = $this->getOwnerId();
        $employee = $this->resolveAuthEmployee($ownerId, $request);

        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Karyawan tidak ditemukan pada sesi Anda.'], 404);
        }

        $date = $request->input('date', Carbon::today()->toDateString());
        $startTime = $request->input('start_time', '17:00');
        $endTime = $request->input('end_time', '20:00');

        if ($startTime === $endTime) {
            return response()->json(['success' => false, 'message' => 'Jam Tidak Valid: Jam mulai dan jam selesai tidak boleh sama.'], 422);
        }

        $desc = trim($request->input('description') ?: $request->input('project_name'));
        if (!$desc) {
            return response()->json(['success' => false, 'message' => 'Keterangan Wajib: Isi keterangan pekerjaan lembur yang dilakukan.'], 422);
        }

        $start = Carbon::parse("{$date} {$startTime}");
        $end = Carbon::parse("{$date} {$endTime}");
        if ($end->lessThanOrEqualTo($start)) {
            $end->addDay();
        }
        $hours = round(abs($end->diffInMinutes($start)) / 60, 2);

        $settings = HrisSetting::where('user_id', $ownerId)->first();
        $rate = $settings ? $settings->overtime_rate_per_hour : 25000;
        $estimatedPay = $hours * $rate;

        $overtime = HrisOvertime::create([
            'user_id' => $ownerId,
            'employee_id' => $employee->id,
            'date' => $date,
            'start_time' => $startTime,
            'end_time' => $endTime,
            'duration_hours' => $hours,
            'project_name' => $desc,
            'description' => $desc,
            'estimated_pay' => $estimatedPay,
            'status' => 'pending',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan Lembur Terkirim: Pengajuan lembur berhasil disimpan ke database.',
            'overtime' => $overtime,
        ]);
    }

    /**
     * API: Get Overtimes
     */
    public function getOvertimes(Request $request)
    {
        $ownerId = $this->getOwnerId();
        $query = HrisOvertime::where('user_id', $ownerId)->with('employee');
        if ($denied = $this->applyEmployeeScope($request, $query, $ownerId)) {
            return $denied;
        }

        $overtimes = $query->orderByDesc('created_at')->get();

        return response()->json([
            'success' => true,
            'overtimes' => $overtimes,
        ]);
    }

    /**
     * API: Get Payrolls
     */
    public function getPayrolls(Request $request)
    {
        $ownerId = $this->getOwnerId();
        $query = HrisPayroll::where('user_id', $ownerId)->with('employee');
        if ($denied = $this->applyEmployeeScope($request, $query, $ownerId)) {
            return $denied;
        }

        $payrolls = $query->orderByDesc('period_month')->get();

        return response()->json([
            'success' => true,
            'payrolls' => $payrolls,
        ]);
    }

    /**
     * API: Update Profile Biodata
     */
    public function updateProfile(Request $request)
    {
        $ownerId = $this->getOwnerId();
        $employee = $this->resolveAuthEmployee($ownerId, $request);

        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Karyawan tidak ditemukan.'], 404);
        }

        $employee->phone = $request->input('phone', $employee->phone);
        $employee->name = $request->input('name', $employee->name);
        $employee->save();

        return response()->json([
            'success' => true,
            'message' => 'Biodata kontak berhasil disimpan ke database!',
            'employee' => $employee,
        ]);
    }

    /**
     * API: Update Password for logged-in user
     */
    public function updatePassword(Request $request)
    {
        $user = $this->getCurrentAuthUser();
        if (!$user) {
            return response()->json(['success' => false, 'message' => 'Sesi tidak valid. Silakan login kembali.'], 401);
        }

        $currentPassword = (string) $request->input('current_password');
        $newPassword = (string) $request->input('new_password');
        $confirmPassword = (string) $request->input('new_password_confirmation');

        if (strlen($newPassword) < 6) {
            return response()->json(['success' => false, 'message' => 'Password baru minimal 6 karakter.'], 422);
        }
        if ($newPassword !== $confirmPassword) {
            return response()->json(['success' => false, 'message' => 'Konfirmasi password baru tidak cocok.'], 422);
        }
        if (!empty($user->password) && !Hash::check($currentPassword, $user->password)) {
            return response()->json(['success' => false, 'message' => 'Password saat ini salah.'], 422);
        }

        $user->password = Hash::make($newPassword);
        $user->save();

        return response()->json([
            'success' => true,
            'message' => 'Password akun berhasil diperbarui!',
        ]);
    }

    // ==========================================
    // ADMIN ENDPOINTS
    // ==========================================

    /**
     * API: Admin Stats
     */
    public function getAdminStats(Request $request)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $today = Carbon::today()->toDateString();

        $totalEmployees = HrisEmployee::where('user_id', $ownerId)->where('status', 'active')->count();
        $presentToday = HrisAttendance::where('user_id', $ownerId)->whereDate('date', $today)->whereNotNull('clock_in')->count();
        $lateToday = HrisAttendance::where('user_id', $ownerId)->whereDate('date', $today)->where('status', 'terlambat')->count();
        $leaveToday = HrisLeave::where('user_id', $ownerId)->where('status', 'approved')
            ->whereDate('start_date', '<=', $today)
            ->whereDate('end_date', '>=', $today)
            ->count();
        $absentToday = max(0, $totalEmployees - ($presentToday + $leaveToday));

        $pendingLeaves = HrisLeave::where('user_id', $ownerId)->where('status', 'pending')->count();
        $pendingOvertimes = HrisOvertime::where('user_id', $ownerId)->where('status', 'pending')->count();

        $todayAttendances = HrisAttendance::where('user_id', $ownerId)
            ->whereDate('date', $today)
            ->with('employee')
            ->orderByDesc('clock_in')
            ->get();

        return response()->json([
            'success' => true,
            'stats' => [
                'total_employees' => $totalEmployees,
                'present_today' => $presentToday,
                'late_today' => $lateToday,
                'leave_today' => $leaveToday,
                'absent_today' => $absentToday,
                'pending_leaves' => $pendingLeaves,
                'pending_overtimes' => $pendingOvertimes,
            ],
            'today_attendances' => $todayAttendances,
        ]);
    }

    /**
     * API: Approve / Reject Leave
     */
    public function actionLeave(Request $request, $id)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $leave = HrisLeave::findForOwner($ownerId, $id);
        if (!$leave) {
            abort(404);
        }
        $this->authorizeForCurrentUser('update', $leave);
        $action = $request->input('action');

        $leave->status = $action === 'approved' ? 'approved' : 'rejected';
        $leave->admin_notes = $request->input('admin_notes');
        $leave->approved_by = Auth::user() ? Auth::user()->name : 'Admin HR';
        $leave->save();

        if ($leave->status === 'approved' && strtolower($leave->type) === 'cuti tahunan') {
            $emp = HrisEmployee::where('user_id', $ownerId)->find($leave->employee_id);
            if ($emp) {
                $emp->leave_balance = max(0, $emp->leave_balance - $leave->total_days);
                $emp->save();
            }
        }

        return response()->json([
            'success' => true,
            'message' => 'Status pengajuan cuti berhasil diperbarui: ' . strtoupper($leave->status),
            'leave' => $leave,
        ]);
    }

    /**
     * API: Approve / Reject Overtime
     */
    public function actionOvertime(Request $request, $id)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $overtime = HrisOvertime::findForOwner($ownerId, $id);
        if (!$overtime) {
            abort(404);
        }
        $this->authorizeForCurrentUser('update', $overtime);
        $action = $request->input('action');

        $overtime->status = $action === 'approved' ? 'approved' : 'rejected';
        $overtime->admin_notes = $request->input('admin_notes');
        $overtime->approved_by = Auth::user() ? Auth::user()->name : 'Supervisor';
        $overtime->save();

        return response()->json([
            'success' => true,
            'message' => 'Status pengajuan lembur berhasil diperbarui: ' . strtoupper($overtime->status),
            'overtime' => $overtime,
        ]);
    }

    /**
     * API: Save Employee
     */
    public function saveEmployee(Request $request)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $ownerUser = User::find($ownerId);
        $id = $request->input('id');

        $name = strip_tags(trim((string) $request->input('name')));
        if (!$name) {
            return response()->json(['success' => false, 'message' => 'Nama lengkap karyawan wajib diisi.'], 422);
        }

        $email = strtolower(trim((string) $request->input('email')));
        if (!$email || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return response()->json(['success' => false, 'message' => 'Email login karyawan yang valid wajib diisi.'], 422);
        }

        $rawRole = strtolower(trim((string) $request->input('role', 'karyawan')));
        $normalizedRole = match ($rawRole) {
            'owner' => 'owner',
            'admin', 'hr' => 'admin',
            'supervisor' => 'supervisor',
            default => 'karyawan',
        };

        // Prevent creating extra owners unless updating the main owner record
        if ($normalizedRole === 'owner' && $email !== User::OWNER_EMAIL) {
            $normalizedRole = 'admin';
        }

        $division = strip_tags(trim((string) $request->input('division', 'Fotografer'))) ?: 'Fotografer';
        $code = trim((string) $request->input('employee_code'));
        if (!$code) {
            $nextNum = HrisEmployee::where('user_id', $ownerId)->count() + 1;
            $code = 'EMP-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
            while (HrisEmployee::where('user_id', $ownerId)->where('employee_code', $code)->exists()) {
                $nextNum++;
                $code = 'EMP-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
            }
        } elseif (!$id) {
            $dupCode = HrisEmployee::where('user_id', $ownerId)->where('employee_code', $code)->exists();
            if ($dupCode) {
                $nextNum = HrisEmployee::where('user_id', $ownerId)->count() + 1;
                do {
                    $code = 'EMP-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);
                    $nextNum++;
                } while (HrisEmployee::where('user_id', $ownerId)->where('employee_code', $code)->exists());
            }
        }

        $existingUser = User::whereRaw('LOWER(email) = ?', [$email])->first();
        if ($existingUser && !$existingUser->isOwner() && $existingUser->owner_id && (int) $existingUser->owner_id !== (int) $ownerId) {
            return response()->json(['success' => false, 'message' => 'Email tersebut sudah terdaftar di akun studio lain.'], 422);
        }

        if ($existingUser) {
            if ($request->filled('password') && strlen((string) $request->input('password')) < 6) {
                return response()->json(['success' => false, 'message' => 'Password minimal 6 karakter.'], 422);
            }
        } else {
            $password = (string) $request->input('password');
            if (!$id && strlen($password) < 6) {
                return response()->json(['success' => false, 'message' => 'Password awal login minimal 6 karakter.'], 422);
            }
        }

        $birthDateRaw = trim((string) $request->input('birth_date', ''));
        $birthDate = $birthDateRaw !== '' ? $birthDateRaw : null;

        $employee = DB::transaction(function () use (
            $request,
            $ownerId,
            $ownerUser,
            $id,
            $name,
            $email,
            $normalizedRole,
            $division,
            $code,
            $existingUser,
            $birthDate
        ) {
            // Create/link User so employee can login with email + password
            $authUserId = null;
            if ($existingUser) {
                $authUserId = $existingUser->id;
                $updateData = ['name' => $name ?: $existingUser->name];
                if ($request->filled('password')) {
                    $updateData['password'] = Hash::make((string) $request->input('password'));
                }
                if (!$existingUser->isOwner() && $existingUser->owner_id == $ownerId) {
                    if (!in_array($existingUser->role, ['admin_cs', 'production', 'divisi_produksi'])) {
                        $updateData['role'] = $normalizedRole;
                    }
                }
                $existingUser->update($updateData);
            } else {
                $password = (string) $request->input('password');
                $createdUser = User::create([
                    'name' => $name,
                    'email' => $email,
                    'password' => Hash::make($password ?: 'Penapict123!'),
                    'role' => $normalizedRole,
                    'owner_id' => $ownerId,
                    'business_name' => $ownerUser ? $ownerUser->business_name : 'Penapict Studio',
                    'two_factor_enabled' => $ownerUser ? (bool) $ownerUser->two_factor_enabled : true,
                    'email_verified_at' => now(),
                ]);
                $authUserId = $createdUser->id;
            }

            $data = [
                'user_id' => $ownerId,
                'employee_code' => $code,
                'name' => $name,
                'email' => $email,
                'nik' => $request->input('nik') ?: null,
                'phone' => $request->input('phone') ?: null,
                'gender' => $request->input('gender', 'Laki-laki') ?: 'Laki-laki',
                'birth_date' => $birthDate,
                'address' => $request->input('address') ?: null,
                'division' => $division,
                'position' => strip_tags(trim((string) $request->input('position', 'Staff'))) ?: 'Staff',
                'shift' => $request->input('shift', 'Shift Pagi (08:00 - 17:00 WIB)') ?: 'Shift Pagi (08:00 - 17:00 WIB)',
                'role' => $normalizedRole,
                'base_salary' => floatval($request->input('base_salary', 4500000)),
                'allowance' => floatval($request->input('allowance', 500000)),
                'meal_rate' => floatval($request->input('meal_rate', 50000)),
                'overtime_rate' => floatval($request->input('overtime_rate', 75000)),
                'bonus_rate' => floatval($request->input('bonus_rate', 100000)),
                'bank_name' => $request->input('bank_name', 'BCA') ?: 'BCA',
                'bank_account' => $request->input('bank_account') ?: null,
                'leave_balance' => intval($request->input('leave_balance', 12)),
                'status' => $request->input('status', 'active') ?: 'active',
                'avatar_url' => $request->input('avatar_url') ?: 'https://images.unsplash.com/photo-1534528741775-53994a69daeb?w=150',
            ];

            if ($authUserId) {
                $data['auth_user_id'] = $authUserId;
            }

            if ($id) {
                $emp = HrisEmployee::findForOwner($ownerId, $id);
                if (!$emp) {
                    abort(404);
                }
                $this->authorizeForCurrentUser('update', $emp);
                $emp->update($data);
                return $emp;
            }

            return HrisEmployee::create($data);
        });

        return response()->json([
            'success' => true,
            'message' => 'Data & akun login karyawan berhasil disimpan ke database!',
            'employee' => $employee,
        ]);
    }

    /**
     * API: Delete Employee
     */
    public function deleteEmployee(Request $request, $id)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $employee = HrisEmployee::findForOwner($ownerId, $id);
        if (!$employee) {
            abort(404);
        }
        $this->authorizeForCurrentUser('delete', $employee);
        if ($employee->role === 'owner' || strtolower((string) $employee->email) === User::OWNER_EMAIL) {
            return response()->json(['success' => false, 'message' => 'Akun Owner utama tidak dapat dihapus.'], 403);
        }
        if ($employee->auth_user_id) {
            $linkedUser = User::find($employee->auth_user_id);
            if ($linkedUser && !$linkedUser->isOwner() && $linkedUser->owner_id == $ownerId) {
                $linkedUser->delete();
            }
        }
        $employee->delete();

        return response()->json(['success' => true, 'message' => 'Karyawan & akun loginnya berhasil dihapus dari database.']);
    }

    /**
     * API: Save Settings
     */
    public function saveSettings(Request $request)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $settings = HrisSetting::where('user_id', $ownerId)->first();

        $newLat = $request->has('studio_lat')
            ? (is_numeric($request->input('studio_lat')) ? floatval($request->input('studio_lat')) : 0.0)
            : ($settings ? floatval($settings->studio_lat) : 0.0);
        $newLng = $request->has('studio_lng')
            ? (is_numeric($request->input('studio_lng')) ? floatval($request->input('studio_lng')) : 0.0)
            : ($settings ? floatval($settings->studio_lng) : 0.0);

        if ($request->has('studio_lat') || $request->has('studio_lng')) {
            if (($newLat === 0.0 && $newLng === 0.0) || $newLat < -90 || $newLat > 90 || $newLng < -180 || $newLng > 180) {
                return response()->json([
                    'success' => false,
                    'message' => 'Koordinat GPS studio tidak valid. Gunakan GPS saat ini atau masukkan latitude/longitude studio yang benar.',
                ], 422);
            }
        }

        $data = [
            'user_id' => $ownerId,
            'studio_name' => $request->input('studio_name', $settings ? $settings->studio_name : 'Studio Foto Utama'),
            'studio_address' => $request->input('studio_address', $settings ? $settings->studio_address : ''),
            'studio_lat' => $newLat,
            'studio_lng' => $newLng,
            'radius_meters' => max(10, intval($request->input('radius_meters', $settings ? $settings->radius_meters : 100))),
            'work_start_time' => $request->input('work_start_time', $settings ? $settings->work_start_time : '08:00'),
            'work_end_time' => $request->input('work_end_time', $settings ? $settings->work_end_time : '17:00'),
            'late_tolerance_minutes' => intval($request->input('late_tolerance_minutes', $settings ? $settings->late_tolerance_minutes : 15)),
            'overtime_rate_per_hour' => floatval($request->input('overtime_rate_per_hour', $settings ? $settings->overtime_rate_per_hour : 25000)),
            'late_penalty_per_hour' => floatval($request->input('late_penalty_per_hour', $settings ? $settings->late_penalty_per_hour : 20000)),
        ];

        if ($request->filled('studio_name')) {
            $owner = \App\Models\User::find($ownerId);
            if ($owner) {
                $owner->business_name = $request->input('studio_name');
                $owner->save();
            }
        }

        if ($request->filled('theme_color')) {
            $data['theme_color'] = $request->input('theme_color');
            $owner = \App\Models\User::find($ownerId);
            if ($owner) {
                $owner->theme_color = $request->input('theme_color');
                $owner->save();
            }
        }

        if ($settings) {
            $settings->update($data);
        } else {
            $settings = HrisSetting::create($data);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengaturan studio & geofence berhasil disimpan ke database!',
            'settings' => $settings,
        ]);
    }

    /**
     * API: Save/Publish Single Payroll
     */
    public function savePayroll(Request $request)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $empId = $request->input('employee_uuid') ?: $request->input('employee_id');
        $targetEmp = HrisEmployee::findForOwner($ownerId, $empId);
        if (!$targetEmp) {
            return response()->json(['success' => false, 'message' => 'Karyawan tidak ditemukan pada studio ini.'], 404);
        }
        $this->authorizeForCurrentUser('update', $targetEmp);
        $empId = $targetEmp->id;
        $month = $request->input('period_month', Carbon::now()->format('Y-m'));

        $baseSalary = floatval($request->input('base_salary', 0));
        $allowance = floatval($request->input('allowance', 0));
        $overtimePay = floatval($request->input('overtime_pay', 0));
        $bonus = floatval($request->input('bonus', 0));
        $lateDeduction = floatval($request->input('late_deductions', 0));
        $unexcused = floatval($request->input('unexcused_deductions', 0));
        $otherDeduction = floatval($request->input('other_deductions', 0));
        $totalDeductions = $lateDeduction + $unexcused + $otherDeduction;

        $netSalary = max(0, $baseSalary + $allowance + $overtimePay + $bonus - $totalDeductions);

        $payroll = HrisPayroll::updateOrCreate(
            [
                'user_id' => $ownerId,
                'employee_id' => $empId,
                'period_month' => $month,
            ],
            [
                'base_salary' => $baseSalary,
                'allowance' => $allowance,
                'overtime_pay' => $overtimePay,
                'bonus' => $bonus,
                'late_deductions' => $lateDeduction,
                'unexcused_deductions' => $unexcused,
                'other_deductions' => $otherDeduction,
                'deductions' => $totalDeductions,
                'net_salary' => $netSalary,
                'total_present' => intval($request->input('total_present', 0)),
                'total_late' => intval($request->input('total_late', 0)),
                'total_leave' => intval($request->input('total_leave', 0)),
                'total_overtime_hours' => floatval($request->input('total_overtime_hours', 0)),
                'status' => 'paid',
                'published_at' => Carbon::now('Asia/Jakarta'),
                'payment_date' => Carbon::now('Asia/Jakarta')->toDateString(),
                'notes' => $request->input('notes', ''),
            ]
        );

        $actor = auth()->user();
        \App\Services\StudioHelper::logActivity(
            $ownerId,
            'payroll_published',
            "Slip Gaji Diterbitkan: {$targetEmp->name}",
            "Menerbitkan gaji {$targetEmp->name} periode {$month} sebesar Rp " . number_format($netSalary, 0, ',', '.'),
            'fa-solid fa-money-check-dollar',
            'green',
            'HrisPayroll',
            (string) $payroll->id,
            $actor?->name
        );

        return response()->json([
            'success' => true,
            'message' => 'Slip Gaji Diterbitkan: Data penggajian berhasil disimpan ke database!',
            'payroll' => $payroll,
        ]);
    }

    /**
     * API: Get Attendance Recap Data
     */
    public function getRecapData(Request $request)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $startDate = $request->input('start_date', Carbon::now()->startOfMonth()->toDateString());
        $endDate = $request->input('end_date', Carbon::now()->endOfMonth()->toDateString());
        $division = $request->input('division', 'all');

        $query = HrisEmployee::where('user_id', $ownerId)->where('status', 'active');
        if ($division !== 'all' && $division) {
            $query->where('division', $division);
        }
        $employees = $query->orderBy('name')->get();

        $data = [];
        foreach ($employees as $emp) {
            $attendances = HrisAttendance::where('user_id', $ownerId)
                ->where('employee_id', $emp->id)
                ->whereBetween('date', [$startDate, $endDate])
                ->get();

            $presentCount = $attendances->count();
            $lateCount = $attendances->where('status', 'terlambat')->count();
            $lateMinutes = $attendances->sum('late_minutes');

            $leavesCount = HrisLeave::where('user_id', $ownerId)
                ->where('employee_id', $emp->id)
                ->where('status', 'approved')
                ->where(function($q) use ($startDate, $endDate) {
                    $q->whereBetween('start_date', [$startDate, $endDate])
                      ->orWhereBetween('end_date', [$startDate, $endDate]);
                })
                ->sum('total_days');

            $overtimes = HrisOvertime::where('user_id', $ownerId)
                ->where('employee_id', $emp->id)
                ->where('status', 'approved')
                ->whereBetween('date', [$startDate, $endDate])
                ->get();
            $overtimeMinutes = round($overtimes->sum('duration_hours') * 60);

            $workMinutes = 0;
            foreach ($attendances as $att) {
                if ($att->clock_in && $att->clock_out) {
                    $in = Carbon::parse($att->clock_in);
                    $out = Carbon::parse($att->clock_out);
                    $workMinutes += max(0, $out->diffInMinutes($in));
                }
            }

            $data[] = [
                'employee' => $emp,
                'hadir_days' => $presentCount,
                'terlambat_count' => $lateCount,
                'cuti_days' => $leavesCount,
                'izin_days' => 0,
                'work_minutes' => $workMinutes,
                'overtime_minutes' => $overtimeMinutes,
            ];
        }

        return response()->json([
            'success' => true,
            'start_date' => $startDate,
            'end_date' => $endDate,
            'division' => $division,
            'recap' => $data,
        ]);
    }

    /**
     * API: Generate Monthly Payrolls for All Employees
     */
    public function generateMonthlyPayroll(Request $request)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $month = $request->input('month', Carbon::now()->format('Y-m'));
        $settings = HrisSetting::where('user_id', $ownerId)->first();
        $penaltyRate = $settings ? $settings->late_penalty_per_hour : 20000;

        $employees = HrisEmployee::where('user_id', $ownerId)->where('status', 'active')->get();
        $count = 0;

        foreach ($employees as $emp) {
            $attendances = HrisAttendance::where('user_id', $ownerId)
                ->where('employee_id', $emp->id)
                ->where('date', 'like', "{$month}%")
                ->get();

            $totalPresent = $attendances->count() ?: 20; // Default sensible present count
            $totalLate = $attendances->where('status', 'terlambat')->count();
            $totalLateMinutes = $attendances->sum('late_minutes');

            $totalLeaves = HrisLeave::where('user_id', $ownerId)
                ->where('employee_id', $emp->id)
                ->where('status', 'approved')
                ->where('start_date', 'like', "{$month}%")
                ->sum('total_days');

            $approvedOvertimes = HrisOvertime::where('user_id', $ownerId)
                ->where('employee_id', $emp->id)
                ->where('status', 'approved')
                ->where('date', 'like', "{$month}%")
                ->get();

            $totalOvertimeHours = $approvedOvertimes->sum('duration_hours');
            $totalOvertimePay = $approvedOvertimes->sum('estimated_pay');

            $lateDeduction = round(($totalLateMinutes / 60) * $penaltyRate, 0);

            $baseSalary = $emp->base_salary;
            $allowance = $emp->allowance;
            $netSalary = max(0, $baseSalary + $allowance + $totalOvertimePay - $lateDeduction);

            $nowJkt = Carbon::now('Asia/Jakarta');
            $payDate = $nowJkt->format('Y-m') === $month ? $nowJkt->toDateString() : ($month . '-01');

            HrisPayroll::updateOrCreate(
                [
                    'user_id' => $ownerId,
                    'employee_id' => $emp->id,
                    'period_month' => $month,
                ],
                [
                    'base_salary' => $baseSalary,
                    'allowance' => $allowance,
                    'overtime_pay' => $totalOvertimePay,
                    'bonus' => 0,
                    'deductions' => 0,
                    'late_deductions' => $lateDeduction,
                    'net_salary' => $netSalary,
                    'total_present' => $totalPresent,
                    'total_late' => $totalLate,
                    'total_leave' => $totalLeaves,
                    'total_overtime_hours' => $totalOvertimeHours,
                    'status' => 'paid',
                    'published_at' => $nowJkt,
                    'payment_date' => $payDate,
                    'notes' => "Slip Gaji Otomatis Periode {$month}",
                ]
            );
            $count++;
        }

        return response()->json([
            'success' => true,
            'message' => "Berhasil menerbitkan slip gaji untuk {$count} karyawan pada periode {$month}.",
        ]);
    }

    /**
     * Show Payslip View / Print
     */
    public function showPayslip($id)
    {
        $ownerId = $this->getOwnerId();
        $user = $this->getCurrentAuthUser();
        $payroll = HrisPayroll::findForOwner($ownerId, $id);
        if (!$payroll) {
            abort(404);
        }
        $payroll->load('employee');
        $this->authorizeForCurrentUser('view', $payroll);

        // Non-admin/finance staff can only print their own payslip
        if (!$this->isAdminUser() && $user) {
            $emp = HrisEmployee::where('user_id', $ownerId)
                ->where(fn ($q) => $q->where('auth_user_id', $user->id)->orWhere('email', $user->email))
                ->first();
            if ($emp && (int) $payroll->employee_id !== (int) $emp->id) {
                abort(403, 'Akses slip gaji dibatasi untuk pemilik slip sendiri.');
            }
        }

        $settings = HrisSetting::where('user_id', $ownerId)->first();
        // BUG-13: Compute period label & SLIP/{YYYY}/{MM}/{CODE} strictly from period_month
        $periodMonth = (string) ($payroll->period_month ?: Carbon::now('Asia/Jakarta')->format('Y-m'));
        try {
            $periodDate = Carbon::createFromFormat('Y-m', substr($periodMonth, 0, 7))->locale('id');
            $periodLabel = $periodDate->translatedFormat('F Y');
            $yyyy = $periodDate->format('Y');
            $mm = $periodDate->format('m');
        } catch (\Throwable $e) {
            $periodLabel = $periodMonth;
            $yyyy = date('Y');
            $mm = date('m');
        }
        $empCode = $payroll->employee->employee_code ?? ('EMP-' . $payroll->employee_id);
        $slipNumber = "SLIP/{$yyyy}/{$mm}/{$empCode}";

        return view('hris.payslip_print', compact('payroll', 'settings', 'periodLabel', 'slipNumber'));
    }

    /**
     * Show Recap View / Print
     */
    public function printRecap(Request $request)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $month = $request->input('month', Carbon::now()->format('Y-m'));
        $division = $request->input('division', 'all');

        $settings = HrisSetting::where('user_id', $ownerId)->first();
        $query = HrisEmployee::where('user_id', $ownerId)->where('status', 'active');
        if ($division !== 'all' && $division) {
            $query->where('division', $division);
        }
        $employees = $query->orderBy('division')->get();
        $payrolls = HrisPayroll::where('user_id', $ownerId)->where('period_month', $month)->get()->keyBy('employee_id');

        return view('hris.recap_print', compact('month', 'settings', 'employees', 'payrolls', 'division'));
    }

    /**
     * API: Switch Active Employee Profile
     */
    public function switchEmployee(Request $request)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $empId = $request->input('employee_uuid') ?: $request->input('employee_id');
        $employee = HrisEmployee::findForOwner($ownerId, $empId);
        if (!$employee) {
            abort(404);
        }
        $this->authorizeForCurrentUser('view', $employee);
        session(['hris_active_emp_id' => $employee->id]);

        return response()->json([
            'success' => true,
            'message' => 'Berhasil beralih ke profil ' . $employee->name,
            'employee' => $employee,
            'role' => $employee->role,
        ]);
    }

    /**
     * API: Get Studio Announcements
     */
    public function getAnnouncements(Request $request)
    {
        $ownerId = $this->getOwnerId();
        $announcements = HrisAnnouncement::where('user_id', $ownerId)
            ->orderByDesc('is_pinned')
            ->orderByDesc('created_at')
            ->get();

        return response()->json([
            'success' => true,
            'announcements' => $announcements,
        ]);
    }

    /**
     * API: Save Announcement
     */
    public function saveAnnouncement(Request $request)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $id = $request->input('id');
        $data = [
            'user_id' => $ownerId,
            'title' => $request->input('title'),
            'content' => $request->input('content'),
            'category' => $request->input('category', 'Umum'),
            'is_pinned' => $request->boolean('is_pinned', false),
        ];

        if ($id) {
            $ann = HrisAnnouncement::findForOwner($ownerId, $id);
            if (!$ann) {
                abort(404);
            }
            $this->authorizeForCurrentUser('update', $ann);
            $ann->update($data);
        } else {
            $ann = HrisAnnouncement::create($data);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengumuman studio berhasil disimpan ke database!',
            'announcement' => $ann,
        ]);
    }

    /**
     * API: Delete Announcement
     */
    public function deleteAnnouncement(Request $request, $id)
    {
        $this->requireAdmin();
        $ownerId = $this->getOwnerId();
        $ann = HrisAnnouncement::findForOwner($ownerId, $id);
        if (!$ann) {
            abort(404);
        }
        $this->authorizeForCurrentUser('delete', $ann);
        $ann->delete();

        return response()->json([
            'success' => true,
            'message' => 'Pengumuman berhasil dihapus dari database.',
        ]);
    }
}
