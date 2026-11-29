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
