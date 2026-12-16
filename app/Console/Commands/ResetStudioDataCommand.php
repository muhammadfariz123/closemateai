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
    protected $signature = 'studio:reset {--force : Wajib diisi untuk menjalankan reset di luar environment local}';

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
        if (
            app()->environment('production')
            || str_contains(strtolower((string) config('app.url')), 'penapict.my.id')
            || !$this->option('force')
        ) {
            $this->error('DIBLOKIR (RT-05): studio:reset tidak boleh dijalankan di produksi atau tanpa flag --force.');
            return 1;
        }

        $this->warn('Membersihkan seluruh data studio dari database...');

        Booking::query()->delete();
        if (class_exists(\App\Models\Payment::class)) {
            \App\Models\Payment::query()->delete();
        }
        HrisAttendance::query()->delete();
        HrisLeave::query()->delete();
        HrisOvertime::query()->delete();
        HrisPayroll::query()->delete();
        HrisAnnouncement::query()->delete();
        HrisEmployee::query()->delete();
        HrisSetting::query()->delete();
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
        if (class_exists(\App\Models\TeamMember::class)) {
            \App\Models\TeamMember::query()->delete();
        }
        if (class_exists(\App\Models\Message::class)) {
            \App\Models\Message::query()->delete();
        }
        if (class_exists(\App\Models\Chat::class)) {
            \App\Models\Chat::query()->delete();
        }
        if (class_exists(\App\Models\Invoice::class)) {
            \App\Models\Invoice::query()->delete();
        }
        if (class_exists(\App\Models\InvoicePackage::class)) {
            \App\Models\InvoicePackage::query()->delete();
        }
        if (class_exists(\App\Models\KnowledgeFile::class)) {
            \App\Models\KnowledgeFile::query()->delete();
        }
        if (class_exists(\App\Models\Faq::class)) {
            \App\Models\Faq::query()->delete();
        }
        if (class_exists(\App\Models\Quotation::class)) {
            \App\Models\Quotation::query()->delete();
        }
        if (class_exists(\App\Models\StockOpname::class)) {
            \App\Models\StockOpname::query()->delete();
        }
        if (class_exists(\App\Models\StockTransaction::class)) {
            \App\Models\StockTransaction::query()->delete();
        }
        if (class_exists(\App\Models\StockItem::class)) {
            \App\Models\StockItem::query()->delete();
        }
        if (class_exists(\App\Models\ProductionBalanceLog::class)) {
            \App\Models\ProductionBalanceLog::query()->delete();
        }
        if (class_exists(\App\Models\ProductionBalance::class)) {
            \App\Models\ProductionBalance::query()->delete();
        }
        if (\Illuminate\Support\Facades\Schema::hasTable('sessions')) {
            \Illuminate\Support\Facades\DB::table('sessions')->delete();
        }
        User::whereRaw('LOWER(email) != ?', [User::OWNER_EMAIL])->delete();

        // Pastikan akun tunggal Owner utama (penapict@gmail.com) tetap utuh tanpa mengubah ID aslinya
        $owner = User::ensurePenapictOwner();

        HrisSetting::create([
            'user_id' => $owner->id,
            'studio_name' => 'Penapict Studio',
            'studio_address' => 'Jl. Studio Fotografi No. 1 (Ubah titik GPS asli langsung dari menu Admin di HP)',
            'studio_lat' => -7.672585,
            'studio_lng' => 109.649065,
            'radius_meters' => 100,
            'work_start_time' => '08:00',
            'work_end_time' => '17:00',
            'late_tolerance_minutes' => 15,
            'overtime_rate_per_hour' => 25000,
            'late_penalty_per_hour' => 20000,
        ]);

        HrisEmployee::create([
            'user_id' => $owner->id,
            'auth_user_id' => $owner->id,
            'employee_code' => 'ADM-001',
            'name' => $owner->name ?: 'Penapict Studio',
            'email' => $owner->email,
            'division' => 'HR & Admin',
            'position' => 'Owner Studio',
            'role' => 'owner',
            'base_salary' => 6000000,
            'allowance' => 1000000,
            'leave_balance' => 12,
            'status' => 'active',
        ]);

        $this->info('✅ Seluruh data sampel dan akun lama berhasil dibersihkan total!');
        $this->line('- Owner Aktif: ' . $owner->email . ' (Total Users: ' . User::count() . ')');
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
