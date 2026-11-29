<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Models\Booking;
use App\Models\HrisAttendance;
use App\Models\HrisLeave;
use App\Models\HrisOvertime;
use App\Models\HrisPayroll;
use App\Models\HrisAnnouncement;
use App\Models\HrisEmployee;
use App\Models\StudioPackage;
use App\Models\StudioAddon;
use App\Models\StudioOperationalSetting;
use App\Models\FinancialExpense;
use App\Models\FinancialMasterSalary;
use App\Models\FinancialMonthlyOperation;
use App\Models\ClientReview;
use App\Models\OfficeWorkEvaluation;
use App\Models\User;
use App\Models\HrisSetting;
use Illuminate\Support\Facades\Hash;

class ResetStudioDataCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'studio:reset';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Bersihkan seluruh data transaksi studio (booking, absensi, karyawan, pengeluaran, ulasan, evaluasi) agar database 100% kosong (0).';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        $this->warn('Membersihkan seluruh data studio dari database...');

        Booking::query()->delete();
        HrisAttendance::query()->delete();
        HrisLeave::query()->delete();
        HrisOvertime::query()->delete();
        HrisPayroll::query()->delete();
        HrisAnnouncement::query()->delete();
        HrisEmployee::query()->delete();
        StudioPackage::query()->delete();
        StudioAddon::query()->delete();
        StudioOperationalSetting::query()->delete();
        FinancialExpense::query()->delete();
        FinancialMasterSalary::query()->delete();
        FinancialMonthlyOperation::query()->delete();
        ClientReview::query()->delete();
        OfficeWorkEvaluation::query()->delete();
        if (class_exists(\App\Models\SystemActivity::class)) {
            \App\Models\SystemActivity::query()->delete();
        }

        // Ensure owner account exists so user can log in immediately
        $owner = User::where('email', 'warungkombas@gmail.com')->first();
        if (!$owner) {
            $owner = User::create([
                'name' => 'Muhammad Fariz Nur Hidayat',
                'email' => 'warungkombas@gmail.com',
                'password' => Hash::make('Fariz123@'),
                'role' => 'owner',
                'business_name' => 'Penapict Studio',
            ]);
        } else {
            $owner->password = Hash::make('Fariz123@');
            $owner->role = 'owner';
            $owner->save();
        }

        // Ensure default studio setting exists for owner
        $setting = HrisSetting::where('user_id', $owner->id)->first();
        if (!$setting) {
            HrisSetting::create([
                'user_id' => $owner->id,
                'studio_name' => 'Studio Utama Penapict',
                'studio_address' => 'Jl. Studio Fotografi No. 1',
                'studio_lat' => -7.672585,
                'studio_lng' => 109.649065,
                'radius_meters' => 100,
                'work_start_time' => '08:00',
                'work_end_time' => '17:00',
                'late_tolerance_minutes' => 15,
                'overtime_rate_per_hour' => 25000,
                'late_penalty_per_hour' => 20000,
                'theme_color' => '#059669',
            ]);
        }

        $this->info('✅ Seluruh data sampel berhasil dibersihkan total!');
        $this->line('- Bookings: ' . Booking::count());
        $this->line('- Karyawan: ' . HrisEmployee::count());
        $this->line('- Absensi: ' . HrisAttendance::count());
        $this->line('- Cuti: ' . HrisLeave::count());
        $this->line('- Lembur: ' . HrisOvertime::count());
        $this->line('- Slip Gaji: ' . HrisPayroll::count());
        $this->line('- Ulasan Klien: ' . ClientReview::count());
        $this->line('- Evaluasi Kantor: ' . OfficeWorkEvaluation::count());
        $this->line('- Pengeluaran: ' . FinancialExpense::count());
        $this->info('Database sekarang dalam kondisi 100% murni (0) seperti baru!');

        return 0;
    }
}
