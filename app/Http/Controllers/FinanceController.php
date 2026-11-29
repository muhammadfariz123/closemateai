<?php

namespace App\Http\Controllers;

use App\Models\Booking;
use App\Models\FinancialExpense;
use App\Models\FinancialMasterSalary;
use App\Models\FinancialMonthlyOperation;
use App\Models\StockItem;
use App\Services\FinancialReportSeederService;
use App\Services\SpreadsheetMLReportService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use PhpOffice\PhpSpreadsheet\Reader\Xml as XmlReader;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;

class FinanceController extends Controller
{
    private function getEffectiveOwnerUser()
    {
        $user = Auth::user();
        if (!$user) {
            // Fallback for direct testing/API
            return \App\Models\User::where('role', 'owner')->first() ?: \App\Models\User::first();
        }
        return $user->getEffectiveOwner();
    }

    public function index()
    {
        return view('finance');
    }

    public function exportExcel(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $startDate = $request->query('start');
        $endDate = $request->query('end');

        $service = new SpreadsheetMLReportService($ownerId, $startDate, $endDate);
        $xml = $service->generateXml();

        try {
            $reader = new XmlReader();
            $spreadsheet = $reader->loadSpreadsheetFromString($xml);
            $writer = new XlsxWriter($spreadsheet);

            $filename = 'laporan-keuangan-penapict-' . date('Y-m-d') . '.xlsx';

            return response()->streamDownload(function () use ($writer) {
                $writer->save('php://output');
            }, $filename, [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'max-age=0, no-cache, must-revalidate, proxy-revalidate',
            ]);
        } catch (\Throwable $e) {
            Log::error('Error generating XLSX via PhpSpreadsheet, falling back to clean CSV: ' . $e->getMessage());
            return $this->exportCsv($request);
        }
    }

    public function exportCsv(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $startDate = $request->query('start');
        $endDate = $request->query('end');

        $bookingQuery = Booking::where('user_id', $ownerId)->orderBy('event_date', 'asc');
        $expenseQuery = FinancialExpense::where('user_id', $ownerId)->orderBy('date', 'desc');

        if ($startDate && $endDate) {
            try {
                $sDate = \Carbon\Carbon::parse($startDate)->format('Y-m-d');
                $eDate = \Carbon\Carbon::parse($endDate)->format('Y-m-d');
                $bookingQuery->whereBetween('event_date', [$sDate, $eDate]);
                $expenseQuery->whereBetween('date', [$sDate, $eDate]);
            } catch (\Throwable $e) {
                // Ignore invalid date format
            }
        }
        $bookings = $bookingQuery->get();
        $expenses = $expenseQuery->get();

        $employees = \App\Models\HrisEmployee::where('user_id', $ownerId)->orderBy('id', 'asc')->get();
        $officeEvals = \App\Models\OfficeWorkEvaluation::where('user_id', $ownerId)->orderByDesc('created_at')->get();
        $reviews = \App\Models\ClientReview::where('user_id', $ownerId)->orderByDesc('created_at')->get();
        [$definedPackages, $definedAddons] = $this->syncPackagesAndAddonsFromBookings($ownerId, $bookings);

        $filename = 'laporan-keuangan-penapict-' . date('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($bookings, $expenses, $employees, $officeEvals, $reviews, $definedPackages, $definedAddons, $ownerId, $startDate, $endDate) {
            $out = fopen('php://output', 'w');
            // Write UTF-8 BOM so Microsoft Excel renders accents and currency properly
            fwrite($out, "\xEF\xBB\xBF");

            $periode = ($startDate && $endDate) ? "$startDate s/d $endDate" : "Semua Periode";
            fputcsv($out, ['LAPORAN KEUANGAN & OPERASIONAL STUDIO PENAPICT']);
            fputcsv($out, ['Periode', $periode]);
            fputcsv($out, ['Waktu Unduh', date('d-m-Y H:i:s')]);
            fputcsv($out, []);

            // 1. Ringkasan Eksekutif Keuangan
            $totalOmset = $bookings->sum('total_income') ?: $bookings->sum('package_price');
            $uangMasuk = $bookings->sum('paid_amount');
            $sisaPiutang = max(0, $totalOmset - $uangMasuk);
            $pengeluaranOps = $bookings->sum('total_operational_cost');
            $pengeluaranLain = $expenses->sum('amount');
            $totalPengeluaran = $pengeluaranOps + $pengeluaranLain;
            $labaBersih = $totalOmset - $totalPengeluaran;
            $cashFlow = $uangMasuk - $totalPengeluaran;

            fputcsv($out, ['1. RINGKASAN EKSEKUTIF KEUANGAN']);
            fputcsv($out, ['Indikator', 'Nominal (Rp)', 'Keterangan']);
            fputcsv($out, ['Total Omset / Kontrak', $totalOmset, 'Total nilai kontrak/paket seluruh acara']);
            fputcsv($out, ['Total Uang Masuk (Kas Riil)', $uangMasuk, 'Total DP dan pelunasan yang telah diterima']);
            fputcsv($out, ['Sisa Piutang Klien', $sisaPiutang, 'Tagihan klien yang belum lunas']);
            fputcsv($out, ['Biaya Operasional Acara', $pengeluaranOps, 'Total honor tim dan operasional paket']);
            fputcsv($out, ['Biaya Pengeluaran Lainnya', $pengeluaranLain, 'Biaya operasional kantor, transport, alat']);
            fputcsv($out, ['Total Seluruh Pengeluaran', $totalPengeluaran, 'Akumulasi seluruh biaya operasional & umum']);
            fputcsv($out, ['Net Cash Flow (Kas Riil - Beban)', $cashFlow, $cashFlow >= 0 ? 'Surplus Kas' : 'Defisit Kas']);
            fputcsv($out, ['Proyeksi Laba Bersih', $labaBersih, 'Estimasi laba bersih setelah seluruh tagihan lunas']);
            fputcsv($out, []);

            // 2. Data Acara / Booking
            fputcsv($out, ['2. PROFITABILITAS PER EVENT / ACARA']);
            fputcsv($out, ['No', 'Tanggal Acara', 'Nama Klien', 'Paket Layanan', 'Alamat / Lokasi', 'No WhatsApp', 'Marketing', 'Harga Paket', 'Uang Diterima', 'Status Bayar', 'Biaya Operasional', 'Laba Bersih Acara', 'Margin %']);
            $no = 1;
            foreach ($bookings as $b) {
                $bIncome = $b->total_income ?: $b->package_price;
                $bCost = $b->total_operational_cost ?: 0;
                $bProfit = $bIncome - $bCost;
                $bMargin = $bIncome > 0 ? round(($bProfit / $bIncome) * 100, 1) . '%' : '0%';
                fputcsv($out, [
                    $no++,
                    $b->event_date ?? '-',
                    $b->client_name ?? '-',
                    $b->package_name ?? '-',
                    $b->location ?? '-',
                    $b->client_phone ?? '-',
                    $b->marketing ?? $b->marketing_name ?? 'Danu',
                    $bIncome,
                    $b->paid_amount ?? 0,
                    $b->payment_status ?? 'DP',
                    $bCost,
                    $bProfit,
                    $bMargin
                ]);
            }
            if ($bookings->isEmpty()) {
                fputcsv($out, ['-', 'Belum ada data event / booking', '-', '-', '-', '-', '-', 0, 0, '-', 0, 0, '0%']);
            }
            fputcsv($out, []);

            // 3. Data Pengeluaran
            fputcsv($out, ['3. RINCIAN PENGELUARAN & OPERASIONAL']);
            fputcsv($out, ['No', 'Tanggal', 'Kategori', 'Keterangan', 'Nominal (Rp)', 'Catatan']);
            $noExp = 1;
            foreach ($expenses as $e) {
                fputcsv($out, [
                    $noExp++,
                    $e->date ?? '-',
                    $e->category ?? '-',
                    $e->name ?? $e->title ?? '-',
                    $e->amount ?? 0,
                    $e->description ?? $e->notes ?? ''
                ]);
            }
            if ($expenses->isEmpty()) {
                fputcsv($out, ['-', 'Belum ada pengeluaran operasional', '-', '-', 0, '-']);
            }
            fputcsv($out, []);

            // 4. Rincian Payroll & Gaji Kru
            fputcsv($out, ['4. LAPORAN TIM & GAJI (KINERJA KARYAWAN)']);
            fputcsv($out, ['No', 'Nama Kru / Karyawan', 'Divisi', 'Jabatan / Posisi', 'Beban Sesi (Event)', 'Gaji Pokok', 'Uang Makan / Jalan', 'Uang Lembur', 'Bonus Proyek', 'Total Gaji Bersih', 'Bank', 'No Rekening']);
            $noCrew = 1;
            foreach ($employees as $emp) {
                $countSessions = 0;
                foreach ($bookings as $b) {
                    $crewDetails = strtolower(($b->crew_fee_details ? json_encode($b->crew_fee_details) : '') . ' ' . $b->marketing_name . ' ' . ($b->extras_detail ? json_encode($b->extras_detail) : ''));
                    if (stripos($crewDetails, strtolower($emp->name)) !== false) {
                        $countSessions++;
                    }
                }
                $base = (float) ($emp->base_salary ?: 0);
                $mealRate = (float) ($emp->meal_rate ?: 50000);
                $mealTransport = $countSessions * $mealRate;
                $overtimeRate = (float) ($emp->overtime_rate ?: 75000);
                $sessionOvertime = ($countSessions > 10 ? ($countSessions - 10) * $overtimeRate : 0);
                $hrisApprovedOvertimePay = (float) \App\Models\HrisOvertime::where('user_id', $ownerId)
                    ->where('employee_id', $emp->id)
                    ->where('status', 'approved')
                    ->sum('estimated_pay');
                $overtime = max($sessionOvertime, $hrisApprovedOvertimePay);
                $bonusRate = (float) ($emp->bonus_rate ?: 100000);
                $bonus = $countSessions * $bonusRate;
                $netSalary = $base + $mealTransport + $overtime + $bonus;

                fputcsv($out, [
                    $noCrew++,
                    $emp->name,
                    $emp->division ?: 'Studio',
                    $emp->position ?: 'Kru',
                    $countSessions,
                    $base,
                    $mealTransport,
                    $overtime,
                    $bonus,
                    $netSalary,
                    $emp->bank_name ?: '-',
                    $emp->bank_account ?: '-'
                ]);
            }
            if ($employees->isEmpty()) {
                fputcsv($out, ['-', 'Belum ada data karyawan/kru', '-', '-', 0, 0, 0, 0, 0, 0, '-', '-']);
            }
            fputcsv($out, []);

            // 5. Kecepatan & Kualitas Tim Editor & Cetak
            fputcsv($out, ['5. KECEPATAN & KUALITAS KERJA TIM EDITOR & CETAK']);
            fputcsv($out, ['No', 'Editor', 'Staff Cetak', 'Layanan / Fast Edit', 'Durasi Selesai (Jam)', 'Ketepatan Waktu', 'Status Cetak & Ambil']);
            $noEval = 1;
            foreach ($officeEvals as $oe) {
                fputcsv($out, [
                    $noEval++,
                    $oe->editor_name ?? '-',
                    $oe->production_staff_name ?? '-',
                    $oe->fast_edit_type ?? 'Normal',
                    $oe->edit_completion_hours ? $oe->edit_completion_hours . ' Jam' : '-',
                    $oe->edit_status ?? 'On Time',
                    $oe->print_status ?? 'Ready to Pick Up'
                ]);
            }
            if ($officeEvals->isEmpty()) {
                fputcsv($out, ['-', 'Belum ada data evaluasi editor & cetak', '-', '-', '-', '-', '-']);
            }
            fputcsv($out, []);

            // 6. Penilaian Kepuasan Klien Lapangan
            fputcsv($out, ['6. PENILAIAN KEPUASAN KLIEN LAPANGAN (RATING BINTANG)']);
            fputcsv($out, ['No', 'Tanggal', 'Nama Klien', 'No WhatsApp', 'Kru Bertugas', 'Rating Bintang', 'Komentar / Ulasan']);
            $noRev = 1;
            foreach ($reviews as $r) {
                fputcsv($out, [
                    $noRev++,
                    $r->created_at ? $r->created_at->format('Y-m-d') : '-',
                    $r->client_name ?? '-',
                    $r->client_phone ?? '-',
                    $r->field_crew_names ?? '-',
                    $r->rating_overall ?? 5,
                    $r->review_comment ?? '-'
                ]);
            }
            if ($reviews->isEmpty()) {
                fputcsv($out, ['-', 'Belum ada review kepuasan klien', '-', '-', '-', 0, '-']);
            }
            fputcsv($out, []);

            // 7. Hasil Kerja Tim Marketing
            fputcsv($out, ['7. HASIL KERJA & KONVERSI TIM MARKETING']);
            fputcsv($out, ['No', 'Marketer / Channel', 'Total Leads Masuk', 'Booking Closing', 'Conversion Rate', 'Total Omset', 'Komisi']);
            $marketingStaff = $employees->filter(function($e) {
                $div = strtolower($e->division . ' ' . $e->position);
                return stripos($div, 'market') !== false || stripos($div, 'cs') !== false || stripos($div, 'sales') !== false;
            });
            $noMkt = 1;
            if ($marketingStaff->isNotEmpty()) {
                foreach ($marketingStaff as $mStaff) {
                    $mBookings = $bookings->filter(function($b) use ($mStaff) {
                        return stripos($b->marketing_name, $mStaff->name) !== false;
                    });
                    $closings = $mBookings->count();
                    $omset = (float) $mBookings->sum('package_price');
                    $leads = \App\Models\Chat::where('user_id', $ownerId)->count() ?: $closings;
                    $rate = $leads > 0 ? round(($closings / $leads) * 100, 1) . '%' : '0%';
                    $commission = (float) ($mStaff->bonus_rate ? $closings * $mStaff->bonus_rate : ($omset * 0.02));
                    fputcsv($out, [
                        $noMkt++,
                        $mStaff->name . ' (' . ($mStaff->position ?: $mStaff->division) . ')',
                        $leads,
                        $closings,
                        $rate,
                        $omset,
                        $commission
                    ]);
                }
            } else {
                $groupedMkt = $bookings->groupBy('marketing_name');
                foreach ($groupedMkt as $mktName => $mBookings) {
                    if (!$mktName) continue;
                    $closings = $mBookings->count();
                    $omset = (float) $mBookings->sum('package_price');
                    fputcsv($out, [
                        $noMkt++,
                        $mktName,
                        $closings,
                        $closings,
                        '100%',
                        $omset,
                        $omset * 0.02
                    ]);
                }
            }
            if ($noMkt === 1) {
                fputcsv($out, ['-', 'Belum ada data marketing atau booking', 0, 0, '0%', 0, 0]);
            }
            fputcsv($out, []);

            // 8. Analisis Performa Paket & Rincian Biaya Modal (HPP)
            fputcsv($out, ['8. ANALISIS PERFORMA PAKET FOTO & RINCIAN BIAYA MODAL (HPP)']);
            fputcsv($out, ['No', 'Nama Paket', 'Kategori', 'Harga Jual', 'Modal Cetak', 'Modal Bingkai', 'Modal Album', 'Honor Kru', 'Biaya Lainnya', 'Total HPP', 'Terjual', 'Total Omset', 'Profit Bersih', 'Margin %', 'Evaluasi']);
            $noPkg = 1;
            if ($definedPackages->isNotEmpty()) {
                foreach ($definedPackages as $pkg) {
                    $matchedBookings = $bookings->filter(fn($b) => strcasecmp(trim($b->package_name ?? ''), trim($pkg->name)) === 0);
                    $sold = $matchedBookings->count();
                    $omset = $sold > 0 ? (float)$matchedBookings->sum('package_price') : 0;
                    if ($omset === 0.0 && $sold > 0) $omset = $sold * (float)$pkg->price;
                    $totalHpp = $sold * (float)$pkg->hpp_total;
                    $profit = max(0, $omset - $totalHpp);
                    $margin = $omset > 0 ? round(($profit / $omset) * 100, 1) . '%' : ($pkg->price > 0 ? round((max(0, $pkg->price - $pkg->hpp_total) / $pkg->price) * 100, 1) . '%' : '0%');
                    $eval = $sold === 0 ? 'Kurang Laku (Evaluasi Harga/Bonus)' : ($profit > 10000000 ? 'Paket Paling Untung' : 'Reguler');

                    fputcsv($out, [
                        $noPkg++,
                        $pkg->name,
                        $pkg->category,
                        $pkg->price,
                        $pkg->cost_cetak,
                        $pkg->cost_bingkai,
                        $pkg->cost_album,
                        $pkg->cost_kru,
                        $pkg->cost_lainnya,
                        $pkg->hpp_total,
                        $sold,
                        $omset,
                        $profit,
                        $margin,
                        $eval
                    ]);
                }
            } else {
                $pkgGroups = $bookings->groupBy('package_name');
                foreach ($pkgGroups as $pName => $pBookings) {
                    if (!$pName) continue;
                    $sold = $pBookings->count();
                    $omset = (float)$pBookings->sum('package_price');
                    $hpp = (float)$pBookings->sum('hpp_amount');
                    $profit = max(0, $omset - $hpp);
                    $margin = $omset > 0 ? round(($profit / $omset) * 100, 1) . '%' : '0%';
                    fputcsv($out, [
                        $noPkg++,
                        $pName,
                        'Studio',
                        $sold > 0 ? ($omset / $sold) : 0,
                        0, 0, 0, 0, 0,
                        $sold > 0 ? ($hpp / $sold) : 0,
                        $sold,
                        $omset,
                        $profit,
                        $margin,
                        'Dari Booking'
                    ]);
                }
            }
            if ($noPkg === 1) {
                fputcsv($out, ['-', 'Belum ada data paket foto atau booking', '-', 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, '0%', '-']);
            }
            fputcsv($out, []);

            // 9. Produk Tambahan (Add-On) Terlaris
            fputcsv($out, ['9. PRODUK TAMBAHAN (ADD-ON) TERLARIS']);
            fputcsv($out, ['No', 'Item Add-On', 'Kategori', 'Harga Satuan', 'Biaya Modal HPP', 'Terjual', 'Total Revenue', 'Profit']);
            $noAdd = 1;
            if ($definedAddons->isNotEmpty()) {
                foreach ($definedAddons as $add) {
                    $sold = 0;
                    foreach ($bookings as $b) {
                        $details = strtolower(($b->addons ? json_encode($b->addons) : '') . ' ' . ($b->extras_detail ? json_encode($b->extras_detail) : ''));
                        if (stripos($details, strtolower($add->name)) !== false) $sold++;
                    }
                    $rev = $sold * (float)$add->price;
                    $profit = $rev - ($sold * (float)$add->hpp_amount);
                    fputcsv($out, [
                        $noAdd++,
                        $add->name,
                        $add->category,
                        $add->price,
                        $add->hpp_amount,
                        $sold,
                        $rev,
                        $profit
                    ]);
                }
            }
            if ($noAdd === 1) {
                fputcsv($out, ['-', 'Belum ada data add-on terdaftar atau terjual', '-', 0, 0, 0, 0, 0]);
            }
            fputcsv($out, []);

            // 10. Tren Penjualan & Pola Musiman
            fputcsv($out, ['10. TREN PENJUALAN & POLA MUSIMAN (PEAK VS LOW SEASON)']);
            fputcsv($out, ['No', 'Bulan Acara', 'Jumlah Event / Booking', 'Total Omset Dihasilkan', 'Status Periode']);
            $monthFullNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
            $mCounts = array_fill(1, 12, 0);
            $mRevs = array_fill(1, 12, 0.0);
            foreach ($bookings as $b) {
                if ($b->event_date) {
                    $mn = (int)$b->event_date->format('n');
                    $mCounts[$mn]++;
                    $mRevs[$mn] += (float)($b->package_price ?: 0);
                }
            }
            $maxMCount = max($mCounts);
            for ($mn = 1; $mn <= 12; $mn++) {
                $status = 'Normal';
                if ($maxMCount > 0 && $mCounts[$mn] === $maxMCount) {
                    $status = 'Peak Season (Musim Paling Ramai)';
                } elseif ($bookings->count() > 0 && $mCounts[$mn] === min($mCounts)) {
                    $status = 'Low Season (Musim Sepi)';
                }
                fputcsv($out, [
                    $mn,
                    $monthFullNames[$mn],
                    $mCounts[$mn],
                    $mRevs[$mn],
                    $status
                ]);
            }

            // 11. Kesehatan Arus Kas & Sisa Tagihan Klien (Piutang)
            fputcsv($out, []);
            fputcsv($out, ['11. KESEHATAN ARUS KAS & DAFTAR PIUTANG KLIEN']);
            $grossRev = (float) $bookings->sum(fn($b) => (float)($b->package_price ?: 0) * (int)($b->package_qty ?: 1));
            $cashIn = (float) $bookings->sum('paid_amount');
            $monthlyOps = (float) \App\Models\FinancialMonthlyOperation::where('user_id', $ownerId)->sum('total');
            $extraExp = (float) \App\Models\FinancialExpense::where('user_id', $ownerId)->sum('amount');
            $totalOut = $monthlyOps + $extraExp;
            $netCash = $cashIn - $totalOut;
            $receivables = max(0, $grossRev - $cashIn);

            fputcsv($out, ['Kategori Arus Kas', 'Nominal (Rp)', 'Keterangan']);
            fputcsv($out, ['Total Omset / Pendapatan Kotor', $grossRev, 'Total nilai kontrak/booking']);
            fputcsv($out, ['Total Uang Masuk Aktual (Cash Inflow)', $cashIn, 'Uang kas/DP/pelunasan yang sudah diterima']);
            fputcsv($out, ['Biaya Operasional Rutin Bulanan', $monthlyOps, 'Sewa gedung, utilitas, gaji rutin']);
            fputcsv($out, ['Pengeluaran Harian / Tambahan', $extraExp, 'Transport, konsumsi, sewa alat']);
            fputcsv($out, ['Total Pengeluaran Kas (Cash Outflow)', $totalOut, 'Beban operasional studio']);
            fputcsv($out, ['Sisa Keuntungan Bersih Kas (Net Cash Flow)', $netCash, 'Selisih uang kas masuk dikurangi biaya keluar']);
            fputcsv($out, ['Total Sisa Tagihan Tertunda (Piutang)', $receivables, 'Uang yang belum dilunasi klien']);
            fputcsv($out, []);

            fputcsv($out, ['DAFTAR KLIEN BELUM LUNAS (PIUTANG AKTIF)']);
            fputcsv($out, ['No', 'Nama Klien', 'No WhatsApp', 'Tanggal Acara', 'Paket Foto', 'Total Tagihan', 'Sudah Dibayar', 'Sisa Tagihan (Piutang)', 'Jatuh Tempo', 'Asal Kedatangan']);
            $unpaid = $bookings->where('payment_status', '!=', 'Lunas');
            $noUnp = 1;
            foreach ($unpaid as $u) {
                $pPrice = (float) ($u->package_price ?: 0) * (int) ($u->package_qty ?: 1);
                $pPaid = (float) ($u->paid_amount ?: 0);
                $pRem = max(0, $pPrice - $pPaid);
                $due = 'Belum Ditentukan';
                if ($u->event_date) {
                    $diff = (int) \Carbon\Carbon::today()->diffInDays($u->event_date->startOfDay(), false);
                    if ($diff > 0) $due = "H-{$diff} Sebelum Acara";
                    elseif ($diff === 0) $due = "Hari H Acara (Wajib Lunas)";
                    else $due = "Acara Selesai (Tertunggak " . abs($diff) . " Hari)";
                }
                fputcsv($out, [
                    $noUnp++,
                    $u->client_name ?: 'Klien',
                    $u->client_wa_number ?: $u->client_phone ?: '-',
                    $u->event_date ? $u->event_date->format('Y-m-d') : '-',
                    $u->package_name ?: 'Studio',
                    $pPrice,
                    $pPaid,
                    $pRem,
                    $due,
                    $u->lead_source ?: $u->source ?: 'Chat WhatsApp'
                ]);
            }
            if ($noUnp === 1) {
                fputcsv($out, ['-', 'Tidak ada tagihan klien tertunda (Semua lunas)', '-', '-', '-', 0, 0, 0, '-', '-']);
            }
            fputcsv($out, []);

            // 12. Asal Kedatangan Klien (Lead Sources)
            fputcsv($out, ['12. ASAL KEDATANGAN KLIEN (LEAD SOURCES)']);
            fputcsv($out, ['No', 'Sumber Channel', 'Jumlah Booking Masuk', 'Closing Rate', 'Pangsa Pasar %', 'Kontribusi Omset (Rp)']);
            $lSources = $bookings->groupBy(fn($b) => trim($b->lead_source ?: $b->source ?: 'Chat WhatsApp'));
            $totB = $bookings->count();
            $noSrc = 1;
            foreach ($lSources as $srcName => $sBookings) {
                $cnt = $sBookings->count();
                $rev = (float) $sBookings->sum('package_price');
                $pct = $totB > 0 ? round(($cnt / $totB) * 100, 1) . '%' : '0%';
                fputcsv($out, [
                    $noSrc++,
                    $srcName,
                    $cnt,
                    '100%',
                    $pct,
                    $rev
                ]);
            }
            if ($noSrc === 1) {
                fputcsv($out, ['-', 'Belum ada data kedatangan klien', 0, '0%', '0%', 0]);
            }
            fputcsv($out, []);

            // 13. Distribusi Hari & Jam Teramai Studio
            fputcsv($out, ['13. DISTRIBUSI HARI & JAM TERAMAI STUDIO']);
            fputcsv($out, ['No', 'Hari', 'Jumlah Booking', 'Persentase %', 'Status Keramaian']);
            $dMap = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
            $dCnts = array_fill(1, 7, 0);
            foreach ($bookings as $b) {
                if ($b->event_date) {
                    $dn = (int) $b->event_date->format('N');
                    if (isset($dCnts[$dn])) $dCnts[$dn]++;
                }
            }
            $maxD = max($dCnts);
            for ($di = 1; $di <= 7; $di++) {
                $dpct = $totB > 0 ? round(($dCnts[$di] / $totB) * 100, 1) . '%' : '0%';
                $dstatus = ($maxD > 0 && $dCnts[$di] === $maxD) ? 'Hari Paling Ramai' : ($dCnts[$di] === 0 ? 'Sepi' : 'Normal');
                fputcsv($out, [
                    $di,
                    $dMap[$di],
                    $dCnts[$di],
                    $dpct,
                    $dstatus
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'max-age=0, no-cache, must-revalidate, proxy-revalidate',
        ]);
    }

    public function getExpenses(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $expenses = FinancialExpense::where('user_id', $ownerId)
            ->orderBy('date', 'desc')
            ->get();

        return response()->json([
            'success' => true,
            'data' => $expenses,
        ]);
    }

    public function storeExpense(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'amount' => 'required|numeric|min:0',
            'date' => 'nullable|date',
            'category' => 'nullable|string|max:100',
            'description' => 'nullable|string',
            'booking_id' => 'nullable|integer',
        ]);

        if ($request->filled('id') && is_numeric($request->id)) {
            $expense = FinancialExpense::where('user_id', $ownerId)->where('id', $request->id)->first();
            if ($expense) {
                $expense->update($validated);
                return response()->json(['success' => true, 'data' => $expense]);
            }
        }

        $expense = FinancialExpense::create(array_merge($validated, [
            'user_id' => $ownerId,
            'date' => $validated['date'] ?? date('Y-m-d'),
        ]));

        return response()->json(['success' => true, 'data' => $expense]);
    }

    public function deleteExpense(Request $request, $id)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $expense = FinancialExpense::where('user_id', $ownerId)->where('id', $id)->first();
        if ($expense) {
            $expense->delete();
            return response()->json(['success' => true, 'message' => 'Expense deleted']);
        }

        return response()->json(['success' => false, 'message' => 'Not found'], 404);
    }

    public function getMasterSalaries(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $salaries = FinancialMasterSalary::where('user_id', $ownerId)->get();
        return response()->json(['success' => true, 'data' => $salaries]);
    }

    public function saveMasterSalaries(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $deletedIds = $request->input('deleted_ids', []);
        if (!empty($deletedIds) && is_array($deletedIds)) {
            FinancialMasterSalary::where('user_id', $ownerId)->whereIn('id', $deletedIds)->delete();
        }

        $items = $request->input('items', []);
        foreach ($items as $item) {
            $name = trim($item['name'] ?? '');
            if ($name === '') {
                continue;
            }

            $qty = isset($item['qty']) ? (float)$item['qty'] : 1;
            $price = isset($item['price']) ? (float)$item['price'] : 0;
            $total = $qty * $price;

            if (!empty($item['id']) && is_numeric($item['id'])) {
                $sal = FinancialMasterSalary::where('user_id', $ownerId)->find($item['id']);
                if ($sal) {
                    $sal->update([
                        'name' => $name,
                        'position' => $item['position'] ?? $sal->position,
                        'qty' => $qty,
                        'price' => $price,
                        'total' => $total,
                    ]);
                }
            } else {
                FinancialMasterSalary::create([
                    'user_id' => $ownerId,
                    'division' => $item['division'] ?? 'studio',
                    'name' => $name,
                    'position' => $item['position'] ?? null,
                    'qty' => $qty,
                    'price' => $price,
                    'total' => $total,
                ]);
            }
        }

        return response()->json(['success' => true, 'data' => FinancialMasterSalary::where('user_id', $ownerId)->get()]);
    }

    public function getMonthlyOperations(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $ops = FinancialMonthlyOperation::where('user_id', $ownerId)->get();
        return response()->json(['success' => true, 'data' => $ops]);
    }

    public function saveMonthlyOperations(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $deletedIds = $request->input('deleted_ids', []);
        if (!empty($deletedIds) && is_array($deletedIds)) {
            FinancialMonthlyOperation::where('user_id', $ownerId)->whereIn('id', $deletedIds)->delete();
        }

        $items = $request->input('items', []);
        foreach ($items as $item) {
            $name = trim($item['name'] ?? '');
            if ($name === '') {
                continue;
            }

            $qty = isset($item['qty']) ? (float)$item['qty'] : 1;
            $price = isset($item['price']) ? (float)$item['price'] : 0;
            $total = $qty * $price;

            if (!empty($item['id']) && is_numeric($item['id'])) {
                $op = FinancialMonthlyOperation::where('user_id', $ownerId)->find($item['id']);
                if ($op) {
                    $op->update([
                        'name' => $name,
                        'qty' => $qty,
                        'price' => $price,
                        'total' => $total,
                    ]);
                }
            } else {
                FinancialMonthlyOperation::create([
                    'user_id' => $ownerId,
                    'name' => $name,
                    'qty' => $qty,
                    'price' => $price,
                    'total' => $total,
                ]);
            }
        }

        return response()->json(['success' => true, 'data' => FinancialMonthlyOperation::where('user_id', $ownerId)->get()]);
    }

    public function getEmployees(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $employees = \App\Models\HrisEmployee::where('user_id', $ownerId)->orderBy('id', 'asc')->get();
        return response()->json(['success' => true, 'data' => $employees]);
    }

    public function storeEmployee(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'division' => 'required|string|max:100',
            'position' => 'nullable|string|max:100',
            'base_salary' => 'nullable|numeric|min:0',
            'meal_rate' => 'nullable|numeric|min:0',
            'overtime_rate' => 'nullable|numeric|min:0',
            'bonus_rate' => 'nullable|numeric|min:0',
            'bank_name' => 'nullable|string|max:50',
            'bank_account' => 'nullable|string|max:50',
            'role' => 'nullable|string|max:50',
        ]);

        if ($request->filled('id') && is_numeric($request->id)) {
            $emp = \App\Models\HrisEmployee::where('user_id', $ownerId)->find($request->id);
            if ($emp) {
                $emp->update($validated);
                return response()->json(['success' => true, 'message' => 'Data kru & gaji berhasil diperbarui', 'data' => $emp]);
            }
        }

        $nextNum = \App\Models\HrisEmployee::where('user_id', $ownerId)->count() + 1;
        $empCode = 'EMP-' . str_pad($nextNum, 3, '0', STR_PAD_LEFT);

        $emp = \App\Models\HrisEmployee::create(array_merge($validated, [
            'user_id' => $ownerId,
            'employee_code' => $empCode,
            'status' => 'active',
        ]));

        return response()->json(['success' => true, 'message' => 'Data kru baru berhasil disimpan ke database', 'data' => $emp]);
    }

    public function deleteEmployee(Request $request, $id)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $emp = \App\Models\HrisEmployee::where('user_id', $ownerId)->find($id);
        if ($emp) {
            $emp->delete();
            return response()->json(['success' => true, 'message' => 'Data kru berhasil dihapus dari sistem']);
        }

        return response()->json(['success' => false, 'message' => 'Data kru tidak ditemukan'], 404);
    }

    public function getPackages(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;
        $packages = \App\Models\StudioPackage::where('user_id', $ownerId)->orderBy('id', 'asc')->get();
        return response()->json(['success' => true, 'data' => $packages]);
    }

    public function storePackage(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'price' => 'required|numeric|min:0',
            'cost_cetak' => 'nullable|numeric|min:0',
            'cost_bingkai' => 'nullable|numeric|min:0',
            'cost_album' => 'nullable|numeric|min:0',
            'cost_kru' => 'nullable|numeric|min:0',
            'cost_lainnya' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
        ]);

        $costCetak = (float) ($validated['cost_cetak'] ?? 0);
        $costBingkai = (float) ($validated['cost_bingkai'] ?? 0);
        $costAlbum = (float) ($validated['cost_album'] ?? 0);
        $costKru = (float) ($validated['cost_kru'] ?? 0);
        $costLainnya = (float) ($validated['cost_lainnya'] ?? 0);
        $hppTotal = $costCetak + $costBingkai + $costAlbum + $costKru + $costLainnya;

        $data = array_merge($validated, [
            'user_id' => $ownerId,
            'cost_cetak' => $costCetak,
            'cost_bingkai' => $costBingkai,
            'cost_album' => $costAlbum,
            'cost_kru' => $costKru,
            'cost_lainnya' => $costLainnya,
            'hpp_total' => $hppTotal,
            'status' => 'active',
        ]);

        if ($request->filled('id') && is_numeric($request->id)) {
            $pkg = \App\Models\StudioPackage::where('user_id', $ownerId)->find($request->id);
            if ($pkg) {
                $pkg->update($data);
                return response()->json(['success' => true, 'message' => 'Paket foto & rincian HPP berhasil diperbarui', 'data' => $pkg]);
            }
        }

        $pkg = \App\Models\StudioPackage::create($data);
        return response()->json(['success' => true, 'message' => 'Paket foto & rincian HPP baru berhasil disimpan ke database', 'data' => $pkg]);
    }

    public function deletePackage(Request $request, $id)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $pkg = \App\Models\StudioPackage::where('user_id', $ownerId)->find($id);
        if ($pkg) {
            $pkg->delete();
            return response()->json(['success' => true, 'message' => 'Paket foto berhasil dihapus']);
        }
        return response()->json(['success' => false, 'message' => 'Paket tidak ditemukan'], 404);
    }

    public function getAddons(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;
        $addons = \App\Models\StudioAddon::where('user_id', $ownerId)->orderBy('id', 'asc')->get();
        return response()->json(['success' => true, 'data' => $addons]);
    }

    public function storeAddon(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'nullable|string|max:100',
            'price' => 'required|numeric|min:0',
            'hpp_amount' => 'nullable|numeric|min:0',
            'description' => 'nullable|string',
        ]);

        $data = array_merge($validated, [
            'user_id' => $ownerId,
            'category' => $validated['category'] ?? 'Cetak & Bingkai',
            'hpp_amount' => (float) ($validated['hpp_amount'] ?? 0),
        ]);

        if ($request->filled('id') && is_numeric($request->id)) {
            $addon = \App\Models\StudioAddon::where('user_id', $ownerId)->find($request->id);
            if ($addon) {
                $addon->update($data);
                return response()->json(['success' => true, 'message' => 'Item Add-On berhasil diperbarui', 'data' => $addon]);
            }
        }

        $addon = \App\Models\StudioAddon::create($data);
        return response()->json(['success' => true, 'message' => 'Item Add-On baru berhasil disimpan ke database', 'data' => $addon]);
    }

    public function deleteAddon(Request $request, $id)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $addon = \App\Models\StudioAddon::where('user_id', $ownerId)->find($id);
        if ($addon) {
            $addon->delete();
            return response()->json(['success' => true, 'message' => 'Item Add-On berhasil dihapus']);
        }
        return response()->json(['success' => false, 'message' => 'Add-On tidak ditemukan'], 404);
    }

    public function getOperationalSettings()
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $setting = \App\Models\StudioOperationalSetting::firstOrCreate(
            ['user_id' => $ownerId],
            [
                'daily_quota_sessions' => 5,
                'open_hour' => '08:00',
                'close_hour' => '21:00',
                'slot_duration_hours' => 2.0,
                'notes' => 'Kapasitas operasional studio reguler'
            ]
        );

        return response()->json(['success' => true, 'data' => $setting]);
    }

    public function saveOperationalSettings(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $validated = $request->validate([
            'daily_quota_sessions' => 'required|integer|min:1|max:50',
            'open_hour' => 'required|string',
            'close_hour' => 'required|string',
            'slot_duration_hours' => 'nullable|numeric|min:0.5',
            'notes' => 'nullable|string',
        ]);

        $setting = \App\Models\StudioOperationalSetting::updateOrCreate(
            ['user_id' => $ownerId],
            $validated
        );

        return response()->json([
            'success' => true,
            'message' => 'Pengaturan kuota & kapasitas operasional studio berhasil disimpan!',
            'data' => $setting
        ]);
    }

    public function settlePayment(Request $request, $id)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $booking = Booking::where('user_id', $ownerId)->findOrFail($id);
        $totalPrice = (float) $booking->package_price * (int) ($booking->package_qty ?: 1);
        $booking->paid_amount = $totalPrice;
        $booking->payment_status = 'Lunas';
        $booking->payment_date = now()->format('Y-m-d');
        $booking->save();

        return response()->json([
            'success' => true,
            'message' => "Pelunasan tagihan klien {$booking->client_name} sebesar Rp " . number_format($totalPrice, 0, ',', '.') . " berhasil dicatat!",
            'data' => $booking
        ]);
    }

    public function updateLeadSource(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $validated = $request->validate([
            'booking_id' => 'required|integer',
            'lead_source' => 'required|string|max:100',
        ]);

        $booking = Booking::where('user_id', $ownerId)->findOrFail($validated['booking_id']);
        $booking->lead_source = $validated['lead_source'];
        $booking->source = $validated['lead_source'];
        $booking->save();

        return response()->json([
            'success' => true,
            'message' => 'Asal kedatangan klien berhasil diperbarui!',
            'data' => $booking
        ]);
    }

    public function resetSampleData(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $ownerIds = [$ownerId];
        $firstOwner = \App\Models\User::where('role', 'owner')->first();
        if ($firstOwner && !in_array($firstOwner->id, $ownerIds)) {
            $ownerIds[] = $firstOwner->id;
        }
        if ($owner && $owner->owner_id && !in_array($owner->owner_id, $ownerIds)) {
            $ownerIds[] = $owner->owner_id;
        }

        Booking::whereIn('user_id', $ownerIds)->delete();
        \App\Models\HrisAttendance::whereIn('user_id', $ownerIds)->delete();
        \App\Models\HrisLeave::whereIn('user_id', $ownerIds)->delete();
        \App\Models\HrisOvertime::whereIn('user_id', $ownerIds)->delete();
        \App\Models\HrisPayroll::whereIn('user_id', $ownerIds)->delete();
        \App\Models\HrisAnnouncement::whereIn('user_id', $ownerIds)->delete();
        \App\Models\HrisEmployee::whereIn('user_id', $ownerIds)->delete();
        \App\Models\StudioPackage::whereIn('user_id', $ownerIds)->delete();
        \App\Models\StudioAddon::whereIn('user_id', $ownerIds)->delete();
        \App\Models\StudioOperationalSetting::whereIn('user_id', $ownerIds)->delete();
        FinancialExpense::whereIn('user_id', $ownerIds)->delete();
        FinancialMasterSalary::whereIn('user_id', $ownerIds)->delete();
        FinancialMonthlyOperation::whereIn('user_id', $ownerIds)->delete();
        \App\Models\ClientReview::whereIn('user_id', $ownerIds)->delete();
        \App\Models\OfficeWorkEvaluation::whereIn('user_id', $ownerIds)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Seluruh data sampel berhasil dibersihkan! Sistem sekarang dalam kondisi murni (0) untuk pengujian Anda.',
        ]);
    }

    public function getAnalytics(Request $request)
    {
        try {
            $owner = $this->getEffectiveOwnerUser();
            $ownerId = $owner ? $owner->id : 1;

            $ownerIds = [$ownerId];
            $firstOwner = \App\Models\User::where('role', 'owner')->first();
            if ($firstOwner && !in_array($firstOwner->id, $ownerIds)) {
                $ownerIds[] = $firstOwner->id;
            }
            if ($owner && $owner->owner_id && !in_array($owner->owner_id, $ownerIds)) {
                $ownerIds[] = $owner->owner_id;
            }

            $startDate = $request->query('start');
            $endDate = $request->query('end');

            // 1. Team & Crew Performance Report (Pure Real Database Records)
            $employees = \App\Models\HrisEmployee::whereIn('user_id', $ownerIds)->get();
            $reviews = \App\Models\ClientReview::whereIn('user_id', $ownerIds)->orderByDesc('id')->get();
            $officeEvals = \App\Models\OfficeWorkEvaluation::whereIn('user_id', $ownerIds)->orderByDesc('id')->get();

            $bookingQuery = Booking::whereIn('user_id', $ownerIds);
            if ($startDate && $endDate) {
                try {
                    $sDateStr = \Carbon\Carbon::parse($startDate)->format('Y-m-d');
                    $eDateStr = \Carbon\Carbon::parse($endDate)->format('Y-m-d');
                    $bookingQuery->whereBetween('event_date', [$sDateStr, $eDateStr]);
                } catch (\Throwable $e) {
                    // If invalid date format, ignore filter safely
                }
            }
            $bookings = $bookingQuery->get();

        $teamData = [];
        $totalCrewSalary = 0;
        foreach ($employees as $emp) {
            $countSessions = 0;
            foreach ($bookings as $b) {
                $crewDetails = strtolower(($b->crew_fee_details ? json_encode($b->crew_fee_details) : '') . ' ' . $b->marketing_name . ' ' . ($b->extras_detail ? json_encode($b->extras_detail) : ''));
                if (stripos($crewDetails, strtolower($emp->name)) !== false) {
                    $countSessions++;
                }
            }

            $base = (float) ($emp->base_salary ?: 0);
            $mealRate = (float) ($emp->meal_rate ?: 50000);
            $mealTransport = $countSessions * $mealRate;
            $overtimeRate = (float) ($emp->overtime_rate ?: 75000);
            $sessionOvertime = ($countSessions > 10 ? ($countSessions - 10) * $overtimeRate : 0);
            $hrisApprovedOvertimePay = (float) \App\Models\HrisOvertime::whereIn('user_id', $ownerIds)
                ->where('employee_id', $emp->id)
                ->where('status', 'approved')
                ->sum('estimated_pay');
            $overtime = max($sessionOvertime, $hrisApprovedOvertimePay);
            $bonusRate = (float) ($emp->bonus_rate ?: 100000);
            $bonus = $countSessions * $bonusRate;
            $netSalary = $base + $mealTransport + $overtime + $bonus;
            $totalCrewSalary += $netSalary;

            $teamData[] = [
                'id' => $emp->id,
                'name' => $emp->name,
                'division' => $emp->division ?: 'Studio',
                'position' => $emp->position ?: 'Kru',
                'sessions' => $countSessions,
                'base_salary' => $base,
                'meal_rate' => $mealRate,
                'meal_transport' => $mealTransport,
                'overtime_rate' => $overtimeRate,
                'overtime' => $overtime,
                'bonus_rate' => $bonusRate,
                'bonus' => $bonus,
                'net_salary' => $netSalary,
                'bank_name' => $emp->bank_name ?: '-',
                'bank_account' => $emp->bank_account ?: '-',
            ];
        }

        $avgRating = $reviews->count() > 0 ? round($reviews->avg('rating_overall'), 1) : 0;

        // Marketing Performance (Pure Real Records)
        $marketingStaff = $employees->filter(function($e) {
            $div = strtolower($e->division . ' ' . $e->position);
            return stripos($div, 'market') !== false || stripos($div, 'cs') !== false || stripos($div, 'sales') !== false;
        });

        $marketingData = [];
        if ($marketingStaff->isNotEmpty()) {
            foreach ($marketingStaff as $mStaff) {
                $mBookings = $bookings->filter(function($b) use ($mStaff) {
                    return stripos($b->marketing_name, $mStaff->name) !== false;
                });
                $closings = $mBookings->count();
                $omset = (float) $mBookings->sum('package_price');
                $leads = \App\Models\Chat::where('user_id', $ownerId)->count() ?: $closings;
                $rate = $leads > 0 ? round(($closings / $leads) * 100, 1) . '%' : '0%';
                $commission = (float) ($mStaff->bonus_rate ? $closings * $mStaff->bonus_rate : ($omset * 0.02));

                $marketingData[] = [
                    'name' => $mStaff->name . ' (' . ($mStaff->position ?: $mStaff->division) . ')',
                    'leads' => $leads,
                    'closing' => $closings,
                    'rate' => $rate,
                    'omset' => $omset,
                    'commission' => $commission,
                ];
            }
        } else {
            $groupedMkt = $bookings->groupBy('marketing_name');
            foreach ($groupedMkt as $mktName => $mBookings) {
                if (!$mktName) continue;
                $closings = $mBookings->count();
                $omset = (float) $mBookings->sum('package_price');
                $marketingData[] = [
                    'name' => $mktName,
                    'leads' => $closings,
                    'closing' => $closings,
                    'rate' => '100%',
                    'omset' => $omset,
                    'commission' => $omset * 0.02,
                ];
            }
        }

        // 2. Packages & Sales Performance (Auto-syncs existing booking packages into database + pure real data)
        [$definedPackages, $definedAddons] = $this->syncPackagesAndAddonsFromBookings($ownerId, $bookings);

        $packageStats = [];
        foreach ($definedPackages as $pkg) {
            $matchedBookings = $bookings->filter(function($b) use ($pkg) {
                return strcasecmp(trim($b->package_name ?? ''), trim($pkg->name)) === 0;
            });
            $soldCount = $matchedBookings->count();
            $pkgPrice = (float) $pkg->price;
            $omset = $soldCount > 0 ? (float) $matchedBookings->sum('package_price') : 0;
            if ($omset === 0.0 && $soldCount > 0) {
                $omset = $soldCount * $pkgPrice;
            }
            $hppUnit = (float) $pkg->hpp_total;
            if ($hppUnit === 0.0 && $soldCount > 0 && $matchedBookings->sum('hpp_amount') > 0) {
                $hppUnit = (float) ($matchedBookings->sum('hpp_amount') / $soldCount);
            }
            $totalHpp = $soldCount * $hppUnit;
            $profit = max(0, $omset - $totalHpp);
            $margin = $omset > 0 ? round(($profit / $omset) * 100, 1) : ($pkgPrice > 0 ? round((max(0, $pkgPrice - $hppUnit) / $pkgPrice) * 100, 1) : 0);

            $packageStats[] = [
                'id' => $pkg->id,
                'name' => $pkg->name,
                'category' => $pkg->category ?: 'Studio',
                'price' => $pkgPrice,
                'sold' => $soldCount,
                'omset' => $omset,
                'hpp' => $hppUnit,
                'cost_cetak' => (float) $pkg->cost_cetak,
                'cost_bingkai' => (float) $pkg->cost_bingkai,
                'cost_album' => (float) $pkg->cost_album,
                'cost_kru' => (float) $pkg->cost_kru,
                'cost_lainnya' => (float) $pkg->cost_lainnya,
                'total_hpp' => $totalHpp,
                'profit' => $profit,
                'margin' => $margin,
            ];
        }

        $mostPopular = null;
        $mostProfitable = null;
        $leastPopular = null;

        if (!empty($packageStats)) {
            $soldSorted = $packageStats;
            usort($soldSorted, fn($a, $b) => $b['sold'] <=> $a['sold']);
            if ($soldSorted[0]['sold'] > 0) {
                $mostPopular = $soldSorted[0];
            }

            $profitSorted = $packageStats;
            usort($profitSorted, fn($a, $b) => $b['profit'] <=> $a['profit'] ?: $b['margin'] <=> $a['margin']);
            if ($profitSorted[0]['profit'] > 0 || $profitSorted[0]['margin'] > 0) {
                $mostProfitable = $profitSorted[0];
            }

            $leastSorted = $packageStats;
            usort($leastSorted, fn($a, $b) => $a['sold'] <=> $b['sold']);
            $leastPopular = $leastSorted[0];
        }

        // Addons: calculated from synchronized StudioAddon database records
        $addonsList = [];
        $topAddon = null;

        foreach ($definedAddons as $add) {
            $soldCount = 0;
            foreach ($bookings as $b) {
                $details = strtolower(($b->addons ? json_encode($b->addons) : '') . ' ' . ($b->extras_detail ? json_encode($b->extras_detail) : ''));
                if (stripos($details, strtolower($add->name)) !== false) {
                    $soldCount++;
                }
            }
            $rev = $soldCount * (float) $add->price;
            $profit = $rev - ($soldCount * (float) $add->hpp_amount);
            $addonsList[] = [
                'id' => $add->id,
                'item' => $add->name,
                'category' => $add->category,
                'price' => (float) $add->price,
                'hpp' => (float) $add->hpp_amount,
                'sold' => $soldCount,
                'revenue' => $rev,
                'profit' => $profit,
            ];
        }

        if (!empty($addonsList)) {
            $sortedAddons = $addonsList;
            usort($sortedAddons, fn($a, $b) => $b['sold'] <=> $a['sold'] ?: $b['revenue'] <=> $a['revenue']);
            if ($sortedAddons[0]['sold'] > 0) {
                $topAddon = $sortedAddons[0];
            }
        }

        // Seasonal Trends: calculate dynamically from bookings
        $monthNames = [1 => 'Jan', 2 => 'Feb', 3 => 'Mar', 4 => 'Apr', 5 => 'Mei', 6 => 'Jun', 7 => 'Jul', 8 => 'Agu', 9 => 'Sep', 10 => 'Okt', 11 => 'Nov', 12 => 'Des'];
        $monthFullNames = [1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'];
        $monthlyCounts = array_fill(1, 12, 0);
        $monthlyRevenues = array_fill(1, 12, 0.0);

        foreach ($bookings as $b) {
            if ($b->event_date) {
                $m = (int) $b->event_date->format('n');
                $monthlyCounts[$m]++;
                $monthlyRevenues[$m] += (float) ($b->package_price ?: 0);
            }
        }

        $seasonalChart = [];
        for ($m = 1; $m <= 12; $m++) {
            $seasonalChart[] = [
                'month' => $m,
                'name' => $monthNames[$m],
                'full_name' => $monthFullNames[$m],
                'count' => $monthlyCounts[$m],
                'revenue' => $monthlyRevenues[$m],
            ];
        }

        $totalEventBookings = $bookings->count();
        $peakSeasonInfo = null;
        $lowSeasonInfo = null;

        if ($totalEventBookings > 0) {
            $maxCount = max($monthlyCounts);
            if ($maxCount > 0) {
                $peakMonthKey = array_search($maxCount, $monthlyCounts);
                $peakSeasonInfo = [
                    'month_name' => $monthFullNames[$peakMonthKey],
                    'count' => $maxCount,
                    'pct' => round(($maxCount / $totalEventBookings) * 100, 1),
                    'message' => "Bulan {$monthFullNames[$peakMonthKey]} adalah periode puncak (Peak Season) dengan {$maxCount} acara. Rekomendasi: Siapkan tim lapangan cadangan dan pertahankan tarif optimal.",
                ];
            }

            $minCount = min($monthlyCounts);
            $lowMonthKey = array_search($minCount, $monthlyCounts);
            $lowSeasonInfo = [
                'month_name' => $monthFullNames[$lowMonthKey],
                'count' => $minCount,
                'message' => "Bulan {$monthFullNames[$lowMonthKey]} adalah periode sepi (Low Season) dengan {$minCount} acara. Rekomendasi: Buat paket promo Early Bird atau diskon bundling add-on.",
            ];
        }

        // 3. Studio Operations & Cash Flow (Pure Database Analytics)
        $opsSetting = \App\Models\StudioOperationalSetting::firstOrCreate(
            ['user_id' => $ownerId],
            [
                'daily_quota_sessions' => 5,
                'open_hour' => '08:00',
                'close_hour' => '21:00',
                'slot_duration_hours' => 2.0,
                'notes' => 'Kapasitas operasional reguler studio'
            ]
        );
        $dailyQuota = $opsSetting->daily_quota_sessions ?: 5;
        $numDays = 30;
        if ($startDate && $endDate) {
            try {
                $sD = \Carbon\Carbon::parse($startDate);
                $eD = \Carbon\Carbon::parse($endDate);
                $numDays = max(1, $sD->diffInDays($eD) + 1);
            } catch (\Throwable $e) {}
        }
        $maxCapacity = $numDays * $dailyQuota;
        $totalBookingsCount = $bookings->count();
        $utilizationPct = min(100, round(($totalBookingsCount / $maxCapacity) * 100, 1));
        $utilizationDesc = "{$totalBookingsCount} sesi terisi dari kuota {$maxCapacity} sesi ({$dailyQuota} sesi/hari)";

        // Hari & Jam Teramai
        $daysMap = [1 => 'Senin', 2 => 'Selasa', 3 => 'Rabu', 4 => 'Kamis', 5 => 'Jumat', 6 => 'Sabtu', 7 => 'Minggu'];
        $dayCounts = array_fill(1, 7, 0);
        $timeSlots = [
            'pagi' => ['name' => 'Pagi (08:00 - 12:00)', 'count' => 0],
            'siang' => ['name' => 'Siang (12:00 - 15:00)', 'count' => 0],
            'sore' => ['name' => 'Sore (15:00 - 18:00)', 'count' => 0],
            'malam' => ['name' => 'Malam (18:00 - 22:00)', 'count' => 0],
        ];

        foreach ($bookings as $b) {
            if ($b->event_date) {
                $dNum = (int) $b->event_date->format('N');
                if (isset($dayCounts[$dNum])) $dayCounts[$dNum]++;
            }
            $time = $b->start_time ?: $b->akad_time ?: $b->reception_time;
            if ($time) {
                $h = (int) substr(str_replace(':', '', trim($time)), 0, 2);
                if ($h >= 8 && $h < 12) $timeSlots['pagi']['count']++;
                elseif ($h >= 12 && $h < 15) $timeSlots['siang']['count']++;
                elseif ($h >= 15 && $h < 18) $timeSlots['sore']['count']++;
                elseif ($h >= 18 && $h <= 23) $timeSlots['malam']['count']++;
                else $timeSlots['pagi']['count']++;
            }
        }

        $busiestDay = null;
        $maxDayVal = max($dayCounts);
        if ($maxDayVal > 0) {
            $busiestKey = array_search($maxDayVal, $dayCounts);
            $busiestDay = [
                'name' => $daysMap[$busiestKey],
                'count' => $maxDayVal,
                'sessions' => $maxDayVal,
                'pct' => $totalBookingsCount > 0 ? round(($maxDayVal / $totalBookingsCount) * 100, 1) : 0,
                'occupancy_pct' => $totalBookingsCount > 0 ? round(($maxDayVal / $totalBookingsCount) * 100, 1) : 0,
            ];
        }

        $busiestSlot = null;
        $maxSlotVal = max(array_column($timeSlots, 'count'));
        if ($maxSlotVal > 0) {
            foreach ($timeSlots as $k => $slot) {
                if ($slot['count'] === $maxSlotVal && !$busiestSlot) {
                    $busiestSlot = [
                        'name' => $slot['name'],
                        'count' => $slot['count'],
                        'sessions' => $slot['count'],
                        'pct' => $totalBookingsCount > 0 ? round(($slot['count'] / $totalBookingsCount) * 100, 1) : 0,
                        'occupancy_pct' => $totalBookingsCount > 0 ? round(($slot['count'] / $totalBookingsCount) * 100, 1) : 0,
                    ];
                }
            }
        }

        $dayList = [];
        for ($d = 1; $d <= 7; $d++) {
            $dayList[] = [
                'day' => $daysMap[$d],
                'count' => $dayCounts[$d],
                'pct' => $totalBookingsCount > 0 ? round(($dayCounts[$d] / $totalBookingsCount) * 100, 1) : 0,
                'is_busiest' => ($maxDayVal > 0 && $dayCounts[$d] === $maxDayVal),
            ];
        }

        $slotList = [];
        foreach ($timeSlots as $k => $slot) {
            $slotList[] = [
                'slot' => $slot['name'],
                'count' => $slot['count'],
                'pct' => $totalBookingsCount > 0 ? round(($slot['count'] / $totalBookingsCount) * 100, 1) : 0,
                'is_busiest' => ($maxSlotVal > 0 && $slot['count'] === $maxSlotVal),
            ];
        }

        // Cash Flow (Pendapatan Kotor, Uang Masuk, Operasional, Laba Kas)
        $grossRevenue = (float) $bookings->sum(fn($b) => (float)($b->package_price ?: 0) * (int)($b->package_qty ?: 1));
        $cashInflow = (float) $bookings->sum('paid_amount');
        $monthlyOpsCost = (float) \App\Models\FinancialMonthlyOperation::whereIn('user_id', $ownerIds)->sum('total');
        $extraExpenses = (float) \App\Models\FinancialExpense::whereIn('user_id', $ownerIds)->sum('amount');
        $totalOutflow = $monthlyOpsCost + $extraExpenses;
        $netCashFlow = $cashInflow - $totalOutflow;
        $totalReceivables = max(0, $grossRevenue - $cashInflow);

        // Piutang Klien
        $unpaidClients = $bookings->where('payment_status', '!=', 'Lunas')->map(function($b) {
            $pkgPrice = (float) ($b->package_price ?: 0) * (int) ($b->package_qty ?: 1);
            $paid = (float) ($b->paid_amount ?: 0);
            $rem = max(0, $pkgPrice - $paid);

            $dueStatus = 'Belum Ditentukan';
            if ($b->event_date) {
                $today = \Carbon\Carbon::today();
                $evDate = $b->event_date instanceof \Carbon\Carbon ? $b->event_date : \Carbon\Carbon::parse($b->event_date);
                $diff = (int) $today->diffInDays($evDate->startOfDay(), false);
                if ($diff > 0) {
                    $dueStatus = "H-{$diff} Sebelum Acara";
                } elseif ($diff === 0) {
                    $dueStatus = "Hari H Acara (Wajib Pelunasan)";
                } else {
                    $absDiff = abs($diff);
                    $dueStatus = "Acara Selesai (Tertunggak {$absDiff} Hari)";
                }
            }

            return [
                'id' => $b->id,
                'client_name' => $b->client_name ?: 'Klien',
                'client_phone' => $b->client_wa_number ?: $b->client_phone ?: '-',
                'event_date' => $b->event_date ? (\Carbon\Carbon::parse($b->event_date)->format('Y-m-d')) : '-',
                'package_name' => $b->package_name ?: 'Paket Studio',
                'package_price' => $pkgPrice,
                'paid_amount' => $paid,
                'remaining' => $rem,
                'due_status' => $dueStatus,
                'lead_source' => $b->lead_source ?: $b->source ?: 'Chat WhatsApp',
            ];
        })->values();

        // Asal Kedatangan Klien (Lead Sources)
        $leadSources = $bookings->groupBy(fn($b) => trim($b->lead_source ?: $b->source ?: 'Chat WhatsApp'));
        $leadSourceData = [];
        $topLeadSource = null;

        foreach ($leadSources as $src => $srcBookings) {
            if (!$src) $src = 'Chat WhatsApp';
            $cnt = $srcBookings->count();
            $rev = (float) $srcBookings->sum('package_price');
            $pct = $totalBookingsCount > 0 ? round(($cnt / $totalBookingsCount) * 100, 1) : 0;
            $leadSourceData[] = [
                'channel' => $src,
                'leads' => $cnt,
                'closing' => $cnt,
                'closing_rate' => '100%',
                'share_pct' => $pct,
                'revenue' => $rev,
            ];
        }
        usort($leadSourceData, fn($a, $b) => $b['leads'] <=> $a['leads'] ?: $b['revenue'] <=> $a['revenue']);
        if (!empty($leadSourceData)) {
            $topLeadSource = $leadSourceData[0];
        }

        return response()->json([
            'success' => true,
            'data' => [
                'team' => [
                    'total_crew' => $employees->count(),
                    'total_salary' => $totalCrewSalary,
                    'avg_rating' => $avgRating,
                    'total_reviews' => $reviews->count(),
                    'crew_list' => $teamData,
                    'office_evaluations' => $officeEvals,
                    'reviews' => $reviews,
                    'marketing' => $marketingData,
                ],
                'packages' => [
                    'list' => $packageStats,
                    'most_popular' => $mostPopular,
                    'most_profitable' => $mostProfitable,
                    'least_popular' => $leastPopular,
                    'addons' => $addonsList,
                    'top_addon' => $topAddon,
                    'seasonal_chart' => $seasonalChart,
                    'peak_season' => $peakSeasonInfo,
                    'low_season' => $lowSeasonInfo,
                ],
                'operations' => [
                    'settings' => $opsSetting,
                    'studio_utilization' => $utilizationPct . '%',
                    'studio_utilization_rate' => $utilizationPct,
                    'studio_utilization_desc' => $utilizationDesc,
                    'busiest_day' => $busiestDay,
                    'busiest_slot' => $busiestSlot,
                    'day_distribution' => $dayList,
                    'slot_distribution' => $slotList,
                    'gross_revenue' => $grossRevenue,
                    'cash_inflow' => $cashInflow,
                    'monthly_ops_cost' => $monthlyOpsCost,
                    'extra_expenses' => $extraExpenses,
                    'total_outflow' => $totalOutflow,
                    'net_cash_flow' => $netCashFlow,
                    'total_receivables' => $totalReceivables,
                    'unpaid_clients' => $unpaidClients,
                    'lead_sources' => $leadSourceData,
                    'top_lead_source' => $topLeadSource,
                ]
            ]
        ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('getAnalytics error: ' . $e->getMessage() . "\n" . $e->getTraceAsString());
            return response()->json([
                'success' => false,
                'message' => 'Gagal memuat analitik: ' . $e->getMessage(),
                'error' => $e->getMessage(),
            ], 500);
        }
    }

    private function syncPackagesAndAddonsFromBookings($ownerId, $bookings): array
    {
        $ownerIds = [$ownerId];
        $firstOwner = \App\Models\User::where('role', 'owner')->first();
        if ($firstOwner && !in_array($firstOwner->id, $ownerIds)) {
            $ownerIds[] = $firstOwner->id;
        }

        $definedPackages = \App\Models\StudioPackage::whereIn('user_id', $ownerIds)->get();
        $existingPkgNames = $definedPackages->pluck('name')->map(fn($n) => strtolower(trim($n)))->toArray();

        // Ensure every booking has a recognizable package name
        foreach ($bookings as $b) {
            if (empty(trim($b->package_name ?? ''))) {
                $b->package_name = 'Paket Studio Reguler';
            }
        }

        $distinctBookingPackages = $bookings->pluck('package_name')->filter()->unique();

        foreach ($distinctBookingPackages as $bpName) {
            $trimmedBp = trim($bpName);
            if ($trimmedBp !== '' && !in_array(strtolower($trimmedBp), $existingPkgNames)) {
                $bForPkg = $bookings->filter(fn($b) => strcasecmp(trim($b->package_name ?? ''), $trimmedBp) === 0);
                $avgPrice = (float) ($bForPkg->avg('package_price') ?: 0);
                $cat = 'Studio';
                $lowerName = strtolower($trimmedBp);
                if (str_contains($lowerName, 'wedding') || str_contains($lowerName, 'nikah') || str_contains($lowerName, 'akad')) {
                    $cat = 'Wedding';
                } elseif (str_contains($lowerName, 'prewed')) {
                    $cat = 'Prewedding';
                } elseif (str_contains($lowerName, 'wisuda') || str_contains($lowerName, 'graduat')) {
                    $cat = 'Wisuda';
                } elseif (str_contains($lowerName, 'event') || str_contains($lowerName, 'ulang tahun') || str_contains($lowerName, 'birthday')) {
                    $cat = 'Event / Personal';
                }

                $newPkg = \App\Models\StudioPackage::create([
                    'user_id' => $ownerId,
                    'name' => $trimmedBp,
                    'category' => $cat,
                    'price' => $avgPrice ?: 1500000,
                    'cost_cetak' => 0,
                    'cost_bingkai' => 0,
                    'cost_album' => 0,
                    'cost_kru' => 0,
                    'cost_lainnya' => 0,
                    'hpp_total' => 0,
                    'status' => 'aktif',
                    'description' => 'Otomatis ditarik dari data transaksi booking'
                ]);
                $definedPackages->push($newPkg);
                $existingPkgNames[] = strtolower($trimmedBp);
            }
        }

        // If defined packages are still empty, seed default studio catalog
        if ($definedPackages->isEmpty()) {
            $defaultPackages = [
                [
                    'name' => 'Paket Studio Wisuda Premium',
                    'category' => 'Wisuda',
                    'price' => 1500000,
                    'cost_cetak' => 150000,
                    'cost_bingkai' => 100000,
                    'cost_album' => 200000,
                    'cost_kru' => 250000,
                    'cost_lainnya' => 50000,
                    'hpp_total' => 750000,
                    'status' => 'aktif',
                    'description' => 'Paket foto studio wisuda lengkap cetak, bingkai & album'
                ],
                [
                    'name' => 'Wedding Exclusive (Akad & Resepsi)',
                    'category' => 'Wedding',
                    'price' => 3500000,
                    'cost_cetak' => 300000,
                    'cost_bingkai' => 200000,
                    'cost_album' => 450000,
                    'cost_kru' => 600000,
                    'cost_lainnya' => 100000,
                    'hpp_total' => 1650000,
                    'status' => 'aktif',
                    'description' => 'Dokumentasi lengkap foto & video seharian pernikahan'
                ],
                [
                    'name' => 'Prewedding Outdoor & Studio',
                    'category' => 'Prewedding',
                    'price' => 2500000,
                    'cost_cetak' => 200000,
                    'cost_bingkai' => 150000,
                    'cost_album' => 300000,
                    'cost_kru' => 500000,
                    'cost_lainnya' => 50000,
                    'hpp_total' => 1200000,
                    'status' => 'aktif',
                    'description' => 'Sesi prewedding indoor & outdoor estetik'
                ],
                [
                    'name' => 'Paket Studio Reguler',
                    'category' => 'Studio',
                    'price' => 750000,
                    'cost_cetak' => 100000,
                    'cost_bingkai' => 50000,
                    'cost_album' => 0,
                    'cost_kru' => 150000,
                    'cost_lainnya' => 50000,
                    'hpp_total' => 350000,
                    'status' => 'aktif',
                    'description' => 'Sesi foto studio personal & keluarga'
                ],
            ];
            foreach ($defaultPackages as $dp) {
                $dp['user_id'] = $ownerId;
                $newP = \App\Models\StudioPackage::create($dp);
                $definedPackages->push($newP);
                $existingPkgNames[] = strtolower(trim($newP->name));
            }
        }

        $definedAddons = \App\Models\StudioAddon::whereIn('user_id', $ownerIds)->get();
        $existingAddonNames = $definedAddons->pluck('name')->map(fn($n) => strtolower(trim($n)))->toArray();

        foreach ($bookings as $b) {
            $extractedItems = [];
            if ($b->extras_detail) {
                $extras = is_array($b->extras_detail) ? $b->extras_detail : json_decode($b->extras_detail, true);
                if (is_array($extras)) {
                    foreach ($extras as $ex) {
                        $itemName = trim($ex['name'] ?? $ex['item'] ?? '');
                        $price = (float) ($ex['price'] ?? 0);
                        $hpp = (float) ($ex['hpp'] ?? 0);
                        if ($itemName !== '') {
                            $extractedItems[] = ['name' => $itemName, 'price' => $price, 'hpp' => $hpp];
                        }
                    }
                }
            }
            if ($b->addons) {
                $bAddons = is_array($b->addons) ? $b->addons : json_decode($b->addons, true);
                if (is_array($bAddons)) {
                    foreach ($bAddons as $key => $val) {
                        if (is_string($val) && trim($val) !== '') {
                            $extractedItems[] = ['name' => trim($val), 'price' => 0, 'hpp' => 0];
                        } elseif (is_array($val) && !empty($val['name'])) {
                            $extractedItems[] = ['name' => trim($val['name']), 'price' => (float)($val['price'] ?? 0), 'hpp' => (float)($val['hpp'] ?? 0)];
                        }
                    }
                }
            }

            foreach ($extractedItems as $item) {
                $itemName = $item['name'];
                if ($itemName !== '' && !in_array(strtolower($itemName), $existingAddonNames)) {
                    $cat = 'Cetak Foto';
                    $lowerItem = strtolower($itemName);
                    if (str_contains($lowerItem, 'frame') || str_contains($lowerItem, 'bingkai') || str_contains($lowerItem, 'pigura')) {
                        $cat = 'Bingkai / Pigura';
                    } elseif (str_contains($lowerItem, 'album') || str_contains($lowerItem, 'buku') || str_contains($lowerItem, 'photobook')) {
                        $cat = 'Cetak Album & Buku';
                    } elseif (str_contains($lowerItem, 'drone') || str_contains($lowerItem, 'kru') || str_contains($lowerItem, 'lighting') || str_contains($lowerItem, 'alat')) {
                        $cat = 'Kru & Peralatan';
                    }

                    $newAddon = \App\Models\StudioAddon::create([
                        'user_id' => $ownerId,
                        'name' => $itemName,
                        'category' => $cat,
                        'price' => $item['price'] ?: 0,
                        'hpp_amount' => $item['hpp'] ?: 0,
                        'description' => 'Otomatis ditarik dari data transaksi booking'
                    ]);
                    $definedAddons->push($newAddon);
                    $existingAddonNames[] = strtolower($itemName);
                }
            }
        }

        // If defined addons are still empty, seed default addon options
        if ($definedAddons->isEmpty()) {
            $defaultAddons = [
                ['name' => 'Cetak Foto 12R + Bingkai Minimalis', 'category' => 'Bingkai / Pigura', 'price' => 120000, 'hpp_amount' => 45000],
                ['name' => 'Album Kolase 20 Halaman Box Kayu', 'category' => 'Cetak Album & Buku', 'price' => 450000, 'hpp_amount' => 200000],
                ['name' => 'Same Day Edit Video Teaser 1 Menit', 'category' => 'Kru & Peralatan', 'price' => 350000, 'hpp_amount' => 150000],
                ['name' => 'Tambahan 1 Jam Sesi Studio', 'category' => 'Cetak Foto', 'price' => 200000, 'hpp_amount' => 50000],
            ];
            foreach ($defaultAddons as $da) {
                $da['user_id'] = $ownerId;
                $da['status'] = 'aktif';
                $newA = \App\Models\StudioAddon::create($da);
                $definedAddons->push($newA);
                $existingAddonNames[] = strtolower(trim($newA->name));
            }
        }

        return [$definedPackages, $definedAddons];
    }
}

