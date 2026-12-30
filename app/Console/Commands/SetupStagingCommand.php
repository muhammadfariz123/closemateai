<?php

namespace App\Console\Commands;

use App\Models\Booking;
use App\Models\DatabaseBackup;
use App\Models\HrisEmployee;
use App\Models\HrisSetting;
use App\Models\StudioPackage;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\AiBrainService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class SetupStagingCommand extends Command
{
    protected $signature = 'staging:setup
        {--fresh : Kosongkan data staging lalu isi ulang dari awal}
        {--if-empty : Hanya jalankan bila akun tim staging belum ada}
        {--with-2fa : Aktifkan 2FA OTP pada seluruh akun staging}
        {--with-sample : Tambahkan 1 set data sampel (is_sample=true) dan 1 data asli untuk uji AMB-09}
        {--password=StagingPass123! : Password default untuk seluruh akun tim & kru uji}';

    protected $description = 'Siapkan database & akun uji multi-role (Owner, Admin CS, Produksi, Finance, Karyawan HRIS, Vendor B) khusus di environment staging/local';

    public function handle(): int
    {
        $appUrl = strtolower((string) config('app.url'));
        if (app()->environment('production') || str_contains($appUrl, 'penapict.my.id')) {
            $this->error('DIBLOKIR: Command staging:setup tidak boleh dijalankan pada server produksi atau domain penapict.my.id.');
            return self::FAILURE;
        }

        if ($this->option('if-empty') && User::where('email', 'cs.staging@penapict.my.id')->exists()) {
            $this->info('Environment staging sudah memiliki akun uji. Melewati seeding ulang.');
            return self::SUCCESS;
        }

        $testPassword = (string) $this->option('password') ?: 'StagingPass123!';

        if ($this->option('fresh')) {
            $this->warn('Membersihkan data lama di database staging...');
            $tablesToClear = [
                'payments', 'bookings', 'quotations', 'invoices', 'messages', 'chats',
                'financial_expenses', 'financial_master_salaries', 'financial_monthly_operations',
                'hris_attendances', 'hris_leaves', 'hris_overtimes', 'hris_payrolls', 'hris_announcements',
                'hris_employees', 'hris_settings',
                'stock_opnames', 'stock_transactions', 'stock_items',
                'client_reviews', 'office_work_evaluations',
                'studio_packages', 'studio_addons', 'invoice_packages', 'studio_operational_settings',
                'team_members', 'faqs', 'knowledge_files', 'system_activities',
            ];
            foreach ($tablesToClear as $table) {
                if (Schema::hasTable($table)) {
                    DB::table($table)->delete();
                }
            }
            User::whereRaw('LOWER(email) != ?', [User::OWNER_EMAIL])->delete();
        }

        $enable2fa = (bool) $this->option('with-2fa');

        // 1. Owner PENAPICT Staging (Aturan Bisnis resmi, Prompt terhidrasi)
        $owner = User::ensurePenapictOwner();
        $owner->update([
            'name' => 'PENAPICT Staging',
            'business_name' => 'PENAPICT',
            'business_wa_number' => '6281234567890',
            'vendor_address' => 'Jl. Pemuda No. 12, Kebumen, Jawa Tengah',
            'category' => 'Fotografi & Videografi',
            'dp_percentage' => 20,
            'pelunasan_days' => 7,
            'reschedule_max' => 1,
            'reschedule_days' => 60,
            'transport_rule' => 'Gratis untuk area Kebumen & Purwokerto; di luar area tersebut dikenakan biaya transport & akomodasi sesuai kesepakatan.',
            'ai_persona_name' => 'Asisten PENAPICT',
            'ai_require_data_before_price' => false,
            'two_factor_enabled' => $enable2fa,
            'email_verified_at' => now(),
            'bank_name' => 'BCA',
            'bank_account_number' => '1234567890',
            'bank_account_name' => 'PENAPICT STUDIO',
        ]);
        $owner->ai_prompt = AiBrainService::hydratePromptForStorage($owner->ai_prompt, $owner, $owner->ai_personality_type ?: 'casual');
        $owner->save();

        // 2. Multi-role Team Members (SEC-09, BUG-18, RT-27, RT-28)
        $roles = [
            [
                'name' => 'Sinta CS (Staging)',
                'email' => 'cs.staging@penapict.my.id',
                'user_role' => 'admin_cs',
                'member_role' => 'Admin CS',
            ],
            [
                'name' => 'Budi Produksi (Staging)',
                'email' => 'produksi.staging@penapict.my.id',
                'user_role' => 'production',
                'member_role' => 'Divisi Produksi',
            ],
            [
                'name' => 'Rani Finance (Staging)',
                'email' => 'finance.staging@penapict.my.id',
                'user_role' => 'finance',
                'member_role' => 'Finance & Accounting',
            ],
        ];

        foreach ($roles as $r) {
            TeamMember::updateOrCreate(
                ['user_id' => $owner->id, 'email' => $r['email']],
                [
                    'name' => $r['name'],
                    'role' => $r['member_role'],
                    'status' => 'active',
                    'invited_at' => now(),
                    'joined_at' => now(),
                    'token' => null,
                    'reset_token' => null,
                ]
            );

            User::updateOrCreate(
                ['email' => $r['email']],
                [
                    'name' => $r['name'],
                    'password' => Hash::make($testPassword),
                    'role' => $r['user_role'],
                    'owner_id' => $owner->id,
                    'business_name' => 'PENAPICT',
                    'two_factor_enabled' => $enable2fa,
                    'email_verified_at' => now(),
                ]
            );
        }

        // 3. HRIS Studio GPS & Crew Accounts (BUG-25)
        HrisSetting::updateOrCreate(
            ['user_id' => $owner->id],
            [
                'studio_name' => 'PENAPICT Studio Staging',
                'studio_address' => 'Jl. Pemuda No. 12, Kebumen, Jawa Tengah',
                'studio_lat' => -7.672585,
                'studio_lng' => 109.649065,
                'radius_meters' => 100,
                'work_start_time' => '08:00',
                'work_end_time' => '17:00',
                'late_tolerance_minutes' => 15,
                'overtime_rate_per_hour' => 25000,
                'late_penalty_per_hour' => 20000,
            ]
        );

        $crewUser = User::updateOrCreate(
            ['email' => 'crew.staging@penapict.my.id'],
            [
                'name' => 'Andi Kru (Staging)',
                'password' => Hash::make($testPassword),
                'role' => 'karyawan',
                'owner_id' => $owner->id,
                'business_name' => 'PENAPICT',
                'two_factor_enabled' => $enable2fa,
                'email_verified_at' => now(),
            ]
        );

        HrisEmployee::updateOrCreate(
            ['user_id' => $owner->id, 'employee_code' => 'CRW-STG-01'],
            [
                'auth_user_id' => $crewUser->id,
                'name' => 'Andi Kru (Staging)',
                'email' => 'crew.staging@penapict.my.id',
                'division' => 'Produksi',
                'position' => 'Videographer',
                'role' => 'staff',
                'base_salary' => 3500000,
                'allowance' => 500000,
                'status' => 'active',
            ]
        );

        HrisEmployee::updateOrCreate(
            ['user_id' => $owner->id, 'employee_code' => 'CRW-STG-02'],
            [
                'name' => 'Karyawan Pembanding (Staging)',
                'email' => 'pembanding.staging@penapict.my.id',
                'division' => 'Editing',
                'position' => 'Editor',
                'role' => 'staff',
                'base_salary' => 3500000,
                'allowance' => 500000,
                'status' => 'active',
            ]
        );

        // 4. Master Paket Resmi (Aktif) & Paket Nonaktif (RT-26 & AMB-08)
        $packages = [
            [
                'name' => 'Wedding Signature',
                'category' => 'Wedding',
                'price' => 9500000,
                'cost_cetak' => 500000,
                'cost_bingkai' => 250000,
                'cost_album' => 750000,
                'cost_kru' => 1500000,
                'cost_lainnya' => 0,
                'hpp_total' => 3000000,
                'status' => 'aktif',
                'description' => 'Liputan akad & resepsi seharian + album cetak eksklusif',
            ],
            [
                'name' => 'Prewedding Indoor',
                'category' => 'Prewedding',
                'price' => 4500000,
                'cost_cetak' => 350000,
                'cost_bingkai' => 250000,
                'cost_album' => 0,
                'cost_kru' => 600000,
                'cost_lainnya' => 0,
                'hpp_total' => 1200000,
                'status' => 'aktif',
                'description' => 'Sesi studio 3 jam + 20 foto edit + cetak bingkai',
            ],
            [
                'name' => 'Engagement Silver',
                'category' => 'Event / Personal',
                'price' => 3000000,
                'cost_cetak' => 150000,
                'cost_bingkai' => 0,
                'cost_album' => 0,
                'cost_kru' => 500000,
                'cost_lainnya' => 0,
                'hpp_total' => 650000,
                'status' => 'aktif',
                'description' => 'Dokumentasi lamaran 4 jam + seluruh file edit',
            ],
            [
                'name' => 'Paket Promo Lama (Nonaktif)',
                'category' => 'Wedding',
                'price' => 80000000,
                'cost_cetak' => 0,
                'cost_bingkai' => 0,
                'cost_album' => 0,
                'cost_kru' => 0,
                'cost_lainnya' => 0,
                'hpp_total' => 0,
                'status' => 'nonaktif',
                'description' => 'Paket nonaktif untuk uji RT-26 agar tidak ditawarkan oleh AI maupun form publik',
            ],
        ];

        foreach ($packages as $pkg) {
            $row = StudioPackage::updateOrCreate(
                ['user_id' => $owner->id, 'name' => $pkg['name']],
                $pkg
            );
            if (Schema::hasColumn('studio_packages', 'is_active')) {
                $row->is_active = $pkg['status'] === 'aktif';
            }
            if (Schema::hasColumn('studio_packages', 'is_sample')) {
                $row->is_sample = false;
            }
            $row->save();
        }

        // 5. Second Isolated Vendor (SEC-04 Cross-Tenant Verification)
        $vendorB = User::updateOrCreate(
            ['email' => 'vendorb.staging@penapict.my.id'],
            [
                'name' => 'Vendor B (Staging)',
                'business_name' => 'VENDOR B STUDIO',
                'password' => Hash::make($testPassword),
                'role' => 'owner',
                'owner_id' => null,
                'two_factor_enabled' => $enable2fa,
                'email_verified_at' => now(),
            ]
        );

        $bookingB = Booking::where('user_id', $vendorB->id)->first();
        if (!$bookingB) {
            $bookingB = Booking::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $vendorB->id,
                'client_name' => 'Klien Rahasia Vendor B',
                'client_wa_number' => '6281999888777',
                'event_date' => now('Asia/Jakarta')->addDays(14)->toDateString(),
                'package_name' => 'Paket Rahasia B',
                'package_price' => 12000000,
                'payment_status' => 'Menunggu DP',
            ]);
        }
        if (!\App\Models\Invoice::where('user_id', $vendorB->id)->exists()) {
            \App\Models\Invoice::create([
                'id' => (string) Str::uuid(),
                'user_id' => $vendorB->id,
                'booking_id' => $bookingB->id,
                'invoice_number' => 'INV-VB-STG-01',
                'client_name' => 'Klien Rahasia Vendor B',
                'grand_total' => 12000000,
                'total_dp' => 3000000,
                'remaining_balance' => 9000000,
                'payment_status' => 'DP 1',
                'status' => 'saved',
            ]);
        }
        if (!\App\Models\Chat::where('user_id', $vendorB->id)->exists()) {
            \App\Models\Chat::create([
                'uuid' => (string) Str::uuid(),
                'user_id' => $vendorB->id,
                'client_name' => 'Klien Chat Rahasia Vendor B',
                'client_wa_number' => '6281999888778',
                'status' => 'New Inquiry',
            ]);
        }

        if (DatabaseBackup::count() === 0) {
            $this->callSilently('db:backup-daily');
        }

        // 6. Optional sample + real dataset for AMB-09 manual audit verification (--with-sample)
        if ($this->option('with-sample')) {
            if (!Booking::where('user_id', $owner->id)->where('client_name', 'Data Asli Studio (Jangan Dihapus)')->exists()) {
                Booking::create([
                    'uuid' => (string) Str::uuid(),
                    'user_id' => $owner->id,
                    'client_name' => 'Data Asli Studio (Jangan Dihapus)',
                    'client_wa_number' => '628111222333',
                    'event_date' => now('Asia/Jakarta')->addDays(21)->toDateString(),
                    'package_name' => 'Wedding Signature',
                    'package_price' => 9500000,
                    'paid_amount' => 2000000,
                    'dp_required' => 1900000,
                    'payment_status' => 'DP 1',
                    'lead_source' => 'Instagram',
                    'is_sample' => false,
                ]);
            }

            $smpBooking = Booking::where('user_id', $owner->id)->where('is_sample', true)->first();
            if (!$smpBooking) {
                $smpBooking = Booking::create([
                    'uuid' => (string) Str::uuid(),
                    'user_id' => $owner->id,
                    'client_name' => 'Booking Sampel Uji AMB-09',
                    'client_wa_number' => '6281999000111',
                    'event_date' => now('Asia/Jakarta')->addDays(25)->toDateString(),
                    'package_name' => 'Prewedding Indoor',
                    'package_price' => 4500000,
                    'paid_amount' => 0,
                    'dp_required' => 900000,
                    'payment_status' => 'Menunggu DP',
                    'lead_source' => 'Instagram',
                    'is_sample' => true,
                ]);
            }
            if (!\App\Models\FinancialExpense::where('user_id', $owner->id)->where('is_sample', true)->exists()) {
                \App\Models\FinancialExpense::create([
                    'user_id' => $owner->id,
                    'name' => 'Pengeluaran Sampel AMB-09',
                    'category' => 'Operasional',
                    'amount' => 150000,
                    'date' => now('Asia/Jakarta')->toDateString(),
                    'is_sample' => true,
                ]);
            }
            if (!HrisEmployee::where('user_id', $owner->id)->where('is_sample', true)->exists()) {
                HrisEmployee::create([
                    'user_id' => $owner->id,
                    'employee_code' => 'SMP-AMB09',
                    'name' => 'Karyawan Sampel AMB-09',
                    'division' => 'Produksi',
                    'position' => 'Fotografer',
                    'status' => 'active',
                    'is_sample' => true,
                ]);
            }
            if (!\App\Models\ClientReview::where('user_id', $owner->id)->where('is_sample', true)->exists()) {
                \App\Models\ClientReview::create([
                    'user_id' => $owner->id,
                    'booking_id' => $smpBooking->id,
                    'client_name' => 'Ulasan Sampel AMB-09',
                    'rating' => 5,
                    'comment' => 'Contoh ulasan sampel',
                    'is_sample' => true,
                ]);
            }
            if (!\App\Models\OfficeWorkEvaluation::where('user_id', $owner->id)->where('is_sample', true)->exists()) {
                \App\Models\OfficeWorkEvaluation::create([
                    'user_id' => $owner->id,
                    'booking_id' => $smpBooking->id,
                    'editor_name' => 'Editor Sampel AMB-09',
                    'quality_score' => 5,
                    'is_sample' => true,
                ]);
            }
        }

        $otpLabel = $enable2fa ? 'Aktif' : 'Nonaktif (sementara)';
        $this->info('Staging PENAPICT berhasil disiapkan!');
        $this->table(
            ['Peran', 'Email Login', 'Password', '2FA OTP'],
            [
                ['Owner', User::OWNER_EMAIL, User::DEFAULT_OWNER_PASSWORD, $otpLabel],
                ['Admin CS', 'cs.staging@penapict.my.id', $testPassword, $otpLabel],
                ['Divisi Produksi', 'produksi.staging@penapict.my.id', $testPassword, $otpLabel],
                ['Finance & Accounting', 'finance.staging@penapict.my.id', $testPassword, $otpLabel],
                ['Karyawan HRIS (CRW-STG-01)', 'crew.staging@penapict.my.id', $testPassword, $otpLabel],
                ['Vendor B (Isolasi SEC-04)', 'vendorb.staging@penapict.my.id', $testPassword, $otpLabel],
            ]
        );
        $this->line('Koordinat HRIS Studio Staging: -7.672585, 109.649065 (Radius 100m, Kebumen)');
        $this->line('Jika memakai MAIL_MAILER=log, cek kode OTP terbaru dengan: php artisan staging:otp');

        return self::SUCCESS;
    }
}
