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

    /**
     * AMB-02: Shared query for official published HRIS Payroll rows (authoritative salary source).
     */
    private function getPaidPayrolls(array $ownerIds, ?string $startDate = null, ?string $endDate = null)
    {
        $query = \App\Models\HrisPayroll::whereIn('user_id', $ownerIds)
            ->whereIn('status', ['paid', 'published'])
            ->with('employee');

        if ($startDate && $endDate) {
            try {
                $sMonth = \Carbon\Carbon::parse($startDate)->format('Y-m');
                $eMonth = \Carbon\Carbon::parse($endDate)->format('Y-m');
                $query->whereBetween('period_month', [$sMonth, $eMonth]);
            } catch (\Throwable $e) {
            }
        }

        return $query->orderByDesc('period_month')->get();
    }

    /**
     * AMB-02: Build Tim & Gaji summary prioritizing published HRIS Payroll as the official source.
     */
    private function buildAuthoritativeTeamCrewData(array $ownerIds, $employees, $bookings, ?string $startDate = null, ?string $endDate = null): array
    {
        $paidPayrolls = $this->getPaidPayrolls($ownerIds, $startDate, $endDate);
        $payrollsByEmp = $paidPayrolls->groupBy('employee_id');

        $teamData = [];
        $totalCrewSalary = 0.0;

        foreach ($employees as $emp) {
            $countSessions = 0;
            foreach ($bookings as $b) {
                $crewDetails = strtolower(($b->crew_fee_details ? json_encode($b->crew_fee_details) : '') . ' ' . $b->marketing_name . ' ' . ($b->extras_detail ? json_encode($b->extras_detail) : ''));
                if (stripos($crewDetails, strtolower($emp->name)) !== false) {
                    $countSessions++;
                }
            }

            $empPayrolls = $payrollsByEmp->get($emp->id);
            if ($empPayrolls && $empPayrolls->isNotEmpty()) {
                $base = (float) $empPayrolls->sum('base_salary');
                $mealTransport = (float) $empPayrolls->sum('allowance');
                $overtime = (float) $empPayrolls->sum('overtime_pay');
                $bonus = (float) $empPayrolls->sum('bonus');
                $netSalary = (float) $empPayrolls->sum('net_salary');
                $payrollSource = 'HRIS Payroll';
            } else {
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
                $payrollSource = 'Master HRIS (Belum Diterbitkan)';
            }

            $totalCrewSalary += $netSalary;

            $teamData[] = [
                'id' => $emp->id,
                'name' => $emp->name,
                'division' => $emp->division ?: 'Studio',
                'position' => $emp->position ?: 'Kru',
                'sessions' => $countSessions,
                'base_salary' => $base,
                'meal_rate' => (float) ($emp->meal_rate ?: 50000),
                'meal_transport' => $mealTransport,
                'overtime_rate' => (float) ($emp->overtime_rate ?: 75000),
                'overtime' => $overtime,
                'bonus_rate' => (float) ($emp->bonus_rate ?: 100000),
                'bonus' => $bonus,
                'net_salary' => $netSalary,
                'payroll_source' => $payrollSource,
                'bank_name' => $emp->bank_name ?: '-',
                'bank_account' => $emp->bank_account ?: '-',
            ];
        }

        return [
            'team_data' => $teamData,
            'total_salary' => $totalCrewSalary,
            'paid_payrolls' => $paidPayrolls,
        ];
    }

    /**
     * AMB-04: Compute "Jatuh tempo pelunasan" = event_date - pelunasan_days (Settings) uniformly for API, UI, & CSV.
     */
    private function formatPelunasanDueState($eventDate, int $pelunasanDays): array
    {
        if (empty($eventDate)) {
            return [
                'due_date' => '-',
                'days_diff' => 999,
                'is_overdue' => false,
                'due_status' => 'Belum Ditentukan',
            ];
        }

        try {
            $today = \Carbon\Carbon::today('Asia/Jakarta');
            $evDate = $eventDate instanceof \Carbon\Carbon ? $eventDate->copy() : \Carbon\Carbon::parse($eventDate, 'Asia/Jakarta');
            $pelunasanDue = $evDate->copy()->subDays(max(0, $pelunasanDays))->startOfDay();
            $diff = (int) $today->diffInDays($pelunasanDue, false);
            $formattedDue = $pelunasanDue->locale('id')->translatedFormat('d M Y');

            if ($diff > 0) {
                $status = "Jatuh tempo H-{$diff} ({$formattedDue})";
                $isOverdue = false;
            } elseif ($diff === 0) {
                $status = "Jatuh tempo HARI INI ({$formattedDue})";
                $isOverdue = true;
            } else {
                $absDiff = abs($diff);
                $status = "Lewat Jatuh Tempo {$absDiff} Hari ({$formattedDue})";
                $isOverdue = true;
            }

            return [
                'due_date' => $pelunasanDue->format('Y-m-d'),
                'days_diff' => $diff,
                'is_overdue' => $isOverdue,
                'due_status' => $status,
            ];
        } catch (\Throwable $e) {
            return [
                'due_date' => '-',
                'days_diff' => 999,
                'is_overdue' => false,
                'due_status' => 'Belum Ditentukan',
            ];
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
                $bookingQuery->whereDate('event_date', '>=', $sDate)->whereDate('event_date', '<=', $eDate);
                $expenseQuery->whereDate('date', '>=', $sDate)->whereDate('date', '<=', $eDate);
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
        $teamSummary = $this->buildAuthoritativeTeamCrewData([$ownerId], $employees, $bookings, $startDate, $endDate);
        $paidPayrolls = $teamSummary['paid_payrolls'];

        $filename = 'laporan-keuangan-penapict-' . date('Y-m-d') . '.csv';
        $pelunasanDaysCsv = (int) ($owner->pelunasan_days ?? 7);

        return response()->streamDownload(function () use ($bookings, $expenses, $employees, $teamSummary, $paidPayrolls, $officeEvals, $reviews, $definedPackages, $definedAddons, $ownerId, $startDate, $endDate, $pelunasanDaysCsv) {
            $out = fopen('php://output', 'w');
            // Write UTF-8 BOM so Microsoft Excel renders accents and currency properly
            fwrite($out, "\xEF\xBB\xBF");

            $periode = ($startDate && $endDate) ? "$startDate s/d $endDate" : "Semua Periode";
            fputcsv($out, ['LAPORAN KEUANGAN & OPERASIONAL STUDIO PENAPICT']);
            fputcsv($out, ['Periode', $periode]);
            fputcsv($out, ['Waktu Unduh', date('d-m-Y H:i:s')]);
            fputcsv($out, []);

            // 1. Ringkasan Eksekutif Keuangan (Uang Masuk strictly from single-source Payment records when present)
            $totalOmset = $bookings->sum(fn($b) => \App\Services\StudioHelper::getBookingContractTotal($b));
            $bookingIds = $bookings->pluck('id')->all();
            $uangMasuk = !empty($bookingIds)
                ? (float) \App\Models\Payment::where('user_id', $ownerId)->whereIn('booking_id', $bookingIds)->sum('amount')
                : 0.0;
            $sisaPiutang = max(0, $totalOmset - $uangMasuk);
            $pengeluaranOps = $bookings->sum('total_operational_cost');
            $pengeluaranLain = $expenses->sum('amount');
            $pengeluaranGajiHris = (float) $paidPayrolls->sum('net_salary');
            $totalPengeluaran = $pengeluaranOps + $pengeluaranLain + $pengeluaranGajiHris;
            $labaBersih = $totalOmset - $totalPengeluaran;
            $cashFlow = $uangMasuk - $totalPengeluaran;

            fputcsv($out, ['1. RINGKASAN EKSEKUTIF KEUANGAN']);
            fputcsv($out, ['Indikator', 'Nominal (Rp)', 'Keterangan']);
            fputcsv($out, ['Total Omset / Kontrak', $totalOmset, 'Total nilai kontrak/paket seluruh acara']);
            fputcsv($out, ['Total Uang Masuk (Kas Riil)', $uangMasuk, 'Total DP dan pelunasan yang telah diterima']);
            fputcsv($out, ['Sisa Piutang Klien', $sisaPiutang, 'Tagihan klien yang belum lunas']);
            fputcsv($out, ['Biaya Operasional Acara', $pengeluaranOps, 'Total honor tim dan operasional paket']);
            fputcsv($out, ['Biaya Pengeluaran Lainnya', $pengeluaranLain, 'Biaya operasional kantor, transport, alat']);
            fputcsv($out, ['Biaya Gaji Karyawan (HRIS Payroll)', $pengeluaranGajiHris, 'Gaji resmi yang diterbitkan di HRIS Payroll (kategori Gaji)']);
            fputcsv($out, ['Total Seluruh Pengeluaran', $totalPengeluaran, 'Akumulasi seluruh biaya operasional, umum, dan gaji HRIS']);
            fputcsv($out, ['Kas Bersih (Uang Masuk - Pengeluaran)', $cashFlow, $cashFlow >= 0 ? 'Surplus Kas' : 'Defisit Kas']);
            fputcsv($out, ['Laba (Nilai Kontrak)', $labaBersih, 'Total nilai kontrak dikurangi seluruh pengeluaran']);
            fputcsv($out, []);

            // 2. Data Acara / Booking
            fputcsv($out, ['2. PROFITABILITAS PER EVENT / ACARA']);
            fputcsv($out, ['No', 'Tanggal Acara', 'Nama Klien', 'Paket Layanan', 'Alamat / Lokasi', 'No WhatsApp', 'Marketing', 'Harga Paket', 'Uang Diterima', 'Status Bayar', 'Biaya Operasional', 'Laba Bersih Acara', 'Margin %']);
            $no = 1;
            $paymentsByBooking = !empty($bookingIds)
                ? \App\Models\Payment::where('user_id', $ownerId)
                    ->whereIn('booking_id', $bookingIds)
                    ->selectRaw('booking_id, SUM(amount) as total_paid')
                    ->groupBy('booking_id')
                    ->pluck('total_paid', 'booking_id')
                : collect();

            foreach ($bookings as $b) {
                $bIncome = \App\Services\StudioHelper::getBookingContractTotal($b);
                $bPaid = (float) ($paymentsByBooking[$b->id] ?? ($b->paid_amount ?? 0));
                $bCost = $b->total_operational_cost ?: 0;
                $bProfit = $bIncome - $bCost;
                $bMargin = $bIncome > 0 ? round(($bProfit / $bIncome) * 100, 1) . '%' : '0%';
                $bDateStr = $b->event_date ? \Carbon\Carbon::parse($b->event_date)->format('Y-m-d') : '-';
                fputcsv($out, [
                    $no++,
                    $bDateStr,
                    $b->client_name ?? '-',
                    $b->package_name ?? '-',
                    $b->event_address ?: ($b->client_address ?: '-'),
                    $b->client_wa_number ?: '-',
                    $b->marketing_name ?: ($b->marketing ?? 'Danu'),
                    $bIncome,
                    $bPaid,
                    $b->payment_status ?? 'Menunggu DP',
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
            foreach ($paidPayrolls as $pr) {
                $empName = $pr->employee ? $pr->employee->name : ('Karyawan #' . $pr->employee_id);
                $prDate = $pr->payment_date ? \Carbon\Carbon::parse($pr->payment_date)->format('Y-m-d') : ($pr->period_month . '-01');
                fputcsv($out, [
                    $noExp++,
                    $prDate,
                    'Gaji',
                    'Gaji HRIS: ' . $empName . ' (' . $pr->period_month . ')',
                    (float) $pr->net_salary,
                    'Slip gaji resmi HRIS Payroll (' . ($pr->employee->division ?? 'Studio') . ')'
                ]);
            }
            if ($expenses->isEmpty() && $paidPayrolls->isEmpty()) {
                fputcsv($out, ['-', 'Belum ada pengeluaran operasional', '-', '-', 0, '-']);
            }
            fputcsv($out, []);

            // 4. Rincian Payroll & Gaji Kru (Sumber Resmi: HRIS Payroll)
            fputcsv($out, ['4. LAPORAN TIM & GAJI (SUMBER RESMI HRIS PAYROLL)']);
            fputcsv($out, ['No', 'Nama Kru / Karyawan', 'Divisi', 'Jabatan / Posisi', 'Beban Sesi (Event)', 'Gaji Pokok', 'Uang Makan / Jalan', 'Uang Lembur', 'Bonus Proyek', 'Total Gaji Bersih', 'Bank', 'No Rekening']);
            $noCrew = 1;
            foreach ($teamSummary['team_data'] as $td) {
                fputcsv($out, [
                    $noCrew++,
                    $td['name'],
                    $td['division'],
                    $td['position'],
                    $td['sessions'],
                    $td['base_salary'],
                    $td['meal_transport'],
                    $td['overtime'],
                    $td['bonus'],
                    $td['net_salary'],
                    $td['bank_name'],
                    $td['bank_account']
                ]);
            }
            if (empty($teamSummary['team_data'])) {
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
            $extraExp = (float) $expenses->sum('amount');
            $hrisPayrollExp = $pengeluaranGajiHris;
            $totalOut = $monthlyOps + $extraExp + $hrisPayrollExp;
            $netCash = $cashIn - $totalOut;
            $receivables = max(0, $grossRev - $cashIn);

            fputcsv($out, ['Kategori Arus Kas', 'Nominal (Rp)', 'Keterangan']);
            fputcsv($out, ['Total Omset / Pendapatan Kotor', $grossRev, 'Total nilai kontrak/booking']);
            fputcsv($out, ['Total Uang Masuk Aktual (Cash Inflow)', $cashIn, 'Uang kas/DP/pelunasan yang sudah diterima']);
            fputcsv($out, ['Biaya Operasional Rutin Bulanan', $monthlyOps, 'Sewa gedung, utilitas, gaji rutin']);
            fputcsv($out, ['Pengeluaran Harian / Tambahan', $extraExp, 'Transport, konsumsi, sewa alat']);
            fputcsv($out, ['Gaji & Payroll Resmi HRIS', $hrisPayrollExp, 'Slip gaji karyawan diterbitkan']);
            fputcsv($out, ['Total Pengeluaran Kas (Cash Outflow)', $totalOut, 'Beban operasional studio']);
            fputcsv($out, ['Sisa Keuntungan Bersih Kas (Net Cash Flow)', $netCash, 'Selisih uang kas masuk dikurangi biaya keluar']);
            fputcsv($out, ['Total Sisa Tagihan Tertunda (Piutang)', $receivables, 'Uang yang belum dilunasi klien']);
            fputcsv($out, []);

            fputcsv($out, ['DAFTAR KLIEN BELUM LUNAS (PIUTANG AKTIF)']);
            fputcsv($out, ['No', 'Nama Klien', 'No WhatsApp', 'Tanggal Acara', 'Paket Foto', 'Total Tagihan', 'Sudah Dibayar', 'Sisa Tagihan (Piutang)', 'Jatuh Tempo Pelunasan', 'Asal Kedatangan']);
            $unpaid = $bookings->filter(function ($u) use ($paymentsByBooking) {
                $pPrice = \App\Services\StudioHelper::getBookingContractTotal($u);
                $pPaid = isset($paymentsByBooking[$u->id]) ? (float) $paymentsByBooking[$u->id] : (float) ($u->paid_amount ?: 0);
                return ($pPrice > 0 && $pPaid < $pPrice) || $u->payment_status !== 'Lunas';
            })->map(function ($u) use ($pelunasanDaysCsv, $paymentsByBooking) {
                $pPrice = \App\Services\StudioHelper::getBookingContractTotal($u);
                $pPaid = isset($paymentsByBooking[$u->id]) ? (float) $paymentsByBooking[$u->id] : (float) ($u->paid_amount ?: 0);
                $pRem = max(0, $pPrice - $pPaid);
                $dueMeta = $this->formatPelunasanDueState($u->event_date, $pelunasanDaysCsv);
                return [
                    'booking' => $u,
                    'price' => $pPrice,
                    'paid' => $pPaid,
                    'remaining' => $pRem,
                    'due' => $dueMeta['due_status'],
                    'days_diff' => $dueMeta['days_diff'],
                ];
            })->sortBy('days_diff')->values();

            $noUnp = 1;
            foreach ($unpaid as $row) {
                $u = $row['booking'];
                fputcsv($out, [
                    $noUnp++,
                    $u->client_name ?: 'Klien',
                    $u->client_wa_number ?: $u->client_phone ?: '-',
                    $u->event_date ? $u->event_date->format('Y-m-d') : '-',
                    $u->package_name ?: 'Studio',
                    $row['price'],
                    $row['paid'],
                    $row['remaining'],
                    $row['due'],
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

        $expenseQuery = FinancialExpense::where('user_id', $ownerId);
        if ($request->filled('start') && $request->filled('end')) {
            try {
                $s = \Carbon\Carbon::parse($request->query('start'))->format('Y-m-d');
                $e = \Carbon\Carbon::parse($request->query('end'))->format('Y-m-d');
                $expenseQuery->whereDate('date', '>=', $s)->whereDate('date', '<=', $e);
            } catch (\Throwable $e) {
            }
        }
        $expenses = $expenseQuery->orderBy('date', 'desc')->get()->map(function ($exp) {
            if (empty($exp->category)) {
                $exp->category = 'Operasional';
            }
            $exp->is_hris_payroll = false;
            return $exp;
        });

        // AMB-02: Automatically include published HRIS Payrolls as category "Gaji" in Keuangan expenses
        $paidPayrolls = $this->getPaidPayrolls(
            [$ownerId],
            $request->query('start'),
            $request->query('end')
        );
        foreach ($paidPayrolls as $pr) {
            $empName = $pr->employee ? $pr->employee->name : ('Karyawan #' . $pr->employee_id);
            $prDate = $pr->payment_date ? \Carbon\Carbon::parse($pr->payment_date)->format('Y-m-d') : ($pr->period_month . '-01');
            $expenses->push((object) [
                'id' => 'hris-payroll-' . $pr->id,
                'booking_id' => null,
                'name' => 'Gaji HRIS: ' . $empName . ' (' . $pr->period_month . ')',
                'category' => 'Gaji',
                'amount' => (float) $pr->net_salary,
                'date' => $prDate,
                'description' => 'Gaji resmi diterbitkan dari HRIS Payroll',
                'is_hris_payroll' => true,
            ]);
        }

        return response()->json([
            'success' => true,
            'data' => $expenses->values(),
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
            'category' => 'required|string|max:100',
            'description' => 'nullable|string',
            'booking_id' => 'nullable|integer',
        ]);

        $validated['name'] = strip_tags(trim($validated['name']));
        $validated['category'] = strip_tags(trim($validated['category'])) ?: 'Operasional';
        if (!empty($validated['description'])) {
            $validated['description'] = strip_tags(trim($validated['description']));
        }

        if ($request->filled('id') && is_numeric($request->id)) {
            $expense = FinancialExpense::where('user_id', $ownerId)->where('id', $request->id)->first();
            if ($expense) {
                $expense->update($validated);
                \App\Services\StudioHelper::logActivity(
                    $ownerId,
                    'expense_updated',
                    'Pengeluaran Diperbarui',
                    "Memperbarui pengeluaran {$expense->name} ({$expense->category}) Rp " . number_format((float) $expense->amount, 0, ',', '.'),
                    'fa-solid fa-receipt',
                    'orange',
                    'FinancialExpense',
                    (string) $expense->id,
                    auth()->user()?->name
                );
                return response()->json(['success' => true, 'data' => $expense]);
            }
        }

        $expense = FinancialExpense::create(array_merge($validated, [
            'user_id' => $ownerId,
            'date' => $validated['date'] ?? now('Asia/Jakarta')->format('Y-m-d'),
        ]));

        \App\Services\StudioHelper::logActivity(
            $ownerId,
            'expense_created',
            'Pengeluaran Baru Dicatat',
            "Mencatat pengeluaran {$expense->name} ({$expense->category}) sebesar Rp " . number_format((float) $expense->amount, 0, ',', '.'),
            'fa-solid fa-receipt',
            'orange',
            'FinancialExpense',
            (string) $expense->id,
            auth()->user()?->name
        );

        return response()->json(['success' => true, 'data' => $expense]);
    }

    public function deleteExpense(Request $request, $id)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $expense = FinancialExpense::findForOwner($ownerId, $id);
        if ($expense) {
            $this->authorize('delete', $expense);
            $expName = $expense->name;
            $expAmt = (float) $expense->amount;
            $expense->delete();
            \App\Services\StudioHelper::markActivitySubjectDeleted($ownerId, 'FinancialExpense', (string) $expense->id);
            \App\Services\StudioHelper::logActivity(
                $ownerId,
                'expense_deleted',
                'Pengeluaran Dihapus',
                "Menghapus pengeluaran {$expName} (Rp " . number_format($expAmt, 0, ',', '.') . ")",
                'fa-regular fa-trash-can',
                'red',
                'FinancialExpense',
                (string) $id,
                auth()->user()?->name
            );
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
        if (!$owner) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }
        $ownerId = $owner->id;

        $emp = \App\Models\HrisEmployee::findForOwner($ownerId, $id);
        if ($emp) {
            $this->authorize('delete', $emp);
            $emp->delete();
            return response()->json(['success' => true, 'message' => 'Data kru berhasil dihapus dari sistem']);
        }

        return response()->json(['success' => false, 'message' => 'Data kru tidak ditemukan'], 404);
    }

    public function getPackages(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }
        $packages = \App\Models\StudioPackage::where('user_id', $owner->id)->orderBy('id', 'asc')->get();
        return response()->json(['success' => true, 'data' => $packages]);
    }

    public function storePackage(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }
        $ownerId = $owner->id;

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'category' => 'required|string|max:100',
            'business_unit' => 'nullable|string|max:60',
            'price' => 'required|numeric|min:0',
            'status' => 'nullable|string|in:aktif,active,draft,nonaktif,inactive',
            'cost_cetak' => 'nullable|numeric|min:0',
            'cost_bingkai' => 'nullable|numeric|min:0',
            'cost_album' => 'nullable|numeric|min:0',
            'cost_kru' => 'nullable|numeric|min:0',
            'cost_lainnya' => 'nullable|numeric|min:0',
            'print_composition' => 'nullable|array',
            'description' => 'nullable|string',
        ]);

        $businessUnit = \App\Services\PenaplusReportService::normalizeUnit($validated['business_unit'] ?? 'Penapict');
        if ($businessUnit === 'all') {
            $businessUnit = 'Penapict';
        }
        $printComposition = $request->input('print_composition');
        $costCetak = (float) ($validated['cost_cetak'] ?? 0);
        $costBingkai = (float) ($validated['cost_bingkai'] ?? 0);
        if (is_array($printComposition) && !empty(array_filter($printComposition, fn ($v) => is_numeric($v) && (float) $v > 0))) {
            $prices = \App\Services\PenaplusReportService::getPrintPricesForPeriod($ownerId, $businessUnit, now('Asia/Jakarta')->format('Y-m'));
            $compCalc = \App\Services\PenaplusReportService::computePrintCostsFromComposition($printComposition, $prices);
            if ($costCetak <= 0) {
                $costCetak = $compCalc['cetak_4r'];
            }
            if ($costBingkai <= 0) {
                $costBingkai = $compCalc['cetak_jumbo'];
            }
        }
        $costAlbum = (float) ($validated['cost_album'] ?? 0);
        $costKru = (float) ($validated['cost_kru'] ?? 0);
        $costLainnya = (float) ($validated['cost_lainnya'] ?? 0);
        $hppTotal = $costCetak + $costBingkai + $costAlbum + $costKru + $costLainnya;
        $statusVal = strtolower(trim((string) ($validated['status'] ?? 'aktif')));
        if ($statusVal === '') {
            $statusVal = 'aktif';
        }

        $data = array_merge($validated, [
            'user_id' => $ownerId,
            'business_unit' => $businessUnit,
            'cost_cetak' => $costCetak,
            'cost_bingkai' => $costBingkai,
            'cost_album' => $costAlbum,
            'cost_kru' => $costKru,
            'cost_lainnya' => $costLainnya,
            'print_composition' => is_array($printComposition) ? $printComposition : null,
            'hpp_total' => $hppTotal,
            'status' => $statusVal,
        ]);

        if ($request->filled('id')) {
            $pkg = \App\Models\StudioPackage::findForOwner($ownerId, $request->input('id'));
            if (!$pkg) {
                return response()->json(['success' => false, 'message' => 'Paket tidak ditemukan'], 404);
            }
            $this->authorize('update', $pkg);
            $oldName = (string) $pkg->name;
            $oldPrice = (float) $pkg->price;
            $pkg->update($data);
            \App\Services\StudioHelper::logPackageActivity(
                $ownerId,
                'updated',
                (string) $pkg->name,
                (float) $pkg->price,
                $oldPrice,
                'StudioPackage',
                (string) $pkg->id,
                $pkg->category,
                (float) $pkg->hpp_total,
                $oldName
            );
            return response()->json(['success' => true, 'message' => 'Paket foto & rincian HPP berhasil diperbarui', 'data' => $pkg]);
        }

        $pkg = \App\Models\StudioPackage::create($data);
        \App\Services\StudioHelper::logPackageActivity(
            $ownerId,
            'created',
            (string) $pkg->name,
            (float) $pkg->price,
            null,
            'StudioPackage',
            (string) $pkg->id,
            $pkg->category,
            (float) $pkg->hpp_total
        );
        return response()->json(['success' => true, 'message' => 'Paket foto & rincian HPP baru berhasil disimpan ke database', 'data' => $pkg]);
    }

    public function deletePackage(Request $request, $id)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $pkg = \App\Models\StudioPackage::findForOwner($owner->id, $id);
        if ($pkg) {
            $this->authorize('delete', $pkg);
            $pkgId = (string) $pkg->id;
            $pkgName = (string) $pkg->name;
            $pkgPrice = (float) $pkg->price;
            $pkg->delete();
            \App\Services\StudioHelper::logPackageActivity(
                $owner->id,
                'deleted',
                $pkgName,
                $pkgPrice,
                null,
                'StudioPackage',
                $pkgId
            );
            return response()->json(['success' => true, 'message' => 'Paket foto berhasil dihapus']);
        }
        return response()->json(['success' => false, 'message' => 'Paket tidak ditemukan'], 404);
    }

    public function getAddons(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }
        $addons = \App\Models\StudioAddon::where('user_id', $owner->id)->orderBy('id', 'asc')->get();
        return response()->json(['success' => true, 'data' => $addons]);
    }

    public function storeAddon(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }
        $ownerId = $owner->id;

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

        if ($request->filled('id')) {
            $addon = \App\Models\StudioAddon::findForOwner($ownerId, $request->input('id'));
            if (!$addon) {
                return response()->json(['success' => false, 'message' => 'Add-On tidak ditemukan'], 404);
            }
            $this->authorize('update', $addon);
            $oldPrice = (float) $addon->price;
            $addon->update($data);
            \App\Services\StudioHelper::logActivity(
                $ownerId,
                'addon_updated',
                "Add-On Diperbarui: {$addon->name}",
                "Memperbarui add-on {$addon->name}: harga dari Rp " . number_format($oldPrice, 0, ',', '.') . " menjadi Rp " . number_format((float) $addon->price, 0, ',', '.'),
                'fa-solid fa-layer-group',
                'orange',
                'StudioAddon',
                (string) $addon->id,
                auth()->user()?->name
            );
            return response()->json(['success' => true, 'message' => 'Item Add-On berhasil diperbarui', 'data' => $addon]);
        }

        $addon = \App\Models\StudioAddon::create($data);
        \App\Services\StudioHelper::logActivity(
            $ownerId,
            'addon_created',
            "Add-On Baru: {$addon->name}",
            "Menambahkan add-on {$addon->name} ({$addon->category}) harga Rp " . number_format((float) $addon->price, 0, ',', '.'),
            'fa-solid fa-layer-group',
            'purple',
            'StudioAddon',
            (string) $addon->id,
            auth()->user()?->name
        );
        return response()->json(['success' => true, 'message' => 'Item Add-On baru berhasil disimpan ke database', 'data' => $addon]);
    }

    public function deleteAddon(Request $request, $id)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false, 'message' => 'Unauthorized'], 401);
        }

        $addon = \App\Models\StudioAddon::findForOwner($owner->id, $id);
        if ($addon) {
            $this->authorize('delete', $addon);
            $addonId = (string) $addon->id;
            $addonName = (string) $addon->name;
            $addonPrice = (float) $addon->price;
            $addon->delete();
            \App\Services\StudioHelper::markActivitySubjectDeleted($owner->id, 'StudioAddon', $addonId);
            \App\Services\StudioHelper::logActivity(
                $owner->id,
                'addon_deleted',
                "Add-On Dihapus: {$addonName}",
                "Menghapus add-on {$addonName} (harga Rp " . number_format($addonPrice, 0, ',', '.') . ")",
                'fa-regular fa-trash-can',
                'red',
                'StudioAddon',
                $addonId,
                auth()->user()?->name
            );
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

    /**
     * BUG-01 & BUG-08: Settle remaining balance via single-source payments table & sync booking + invoices
     */
    public function settlePayment(Request $request, $id)
    {
        $actor = auth()->user();
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $booking = Booking::findForOwner($ownerId, $id);
        if (!$booking) {
            abort(404, 'Booking tidak ditemukan.');
        }
        $this->authorize('verifyDp', $booking);
        $totalPrice = \App\Services\StudioHelper::getBookingContractTotal($booking);

        \Illuminate\Support\Facades\DB::transaction(function () use ($ownerId, $actor, $booking, $totalPrice) {
            $alreadyPaid = \App\Services\StudioHelper::ensureLegacyBookingPaymentSeeded($ownerId, $booking, $actor?->name ?: 'Admin');

            $remaining = max(0, $totalPrice - $alreadyPaid);
            if ($remaining > 0 || $alreadyPaid <= 0) {
                \App\Models\Payment::create([
                    'user_id' => $ownerId,
                    'booking_id' => $booking->id,
                    'amount' => $remaining > 0 ? $remaining : $totalPrice,
                    'payment_date' => now('Asia/Jakarta')->format('Y-m-d'),
                    'method' => 'Transfer Bank',
                    'note' => 'Pelunasan via Laporan Keuangan',
                    'recorded_by' => $actor?->name ?: 'Admin',
                ]);
            }

            \App\Services\StudioHelper::syncPaymentsForBooking($ownerId, $booking->id, true);
        });

        $booking = $booking->fresh();
        if ($booking) {
            $profitCalc = \App\Services\BookingProfit::calculate($booking);
            $booking->total_operational_cost = $profitCalc['ops_cost'];
            $booking->net_profit = $profitCalc['net_profit'];
            if (\Illuminate\Support\Facades\Schema::hasColumn('bookings', 'verified_by') && empty($booking->verified_by)) {
                $booking->verified_by = $actor?->name ?: 'Admin';
            }
            if (\Illuminate\Support\Facades\Schema::hasColumn('bookings', 'verified_at') && empty($booking->verified_at)) {
                $booking->verified_at = now('Asia/Jakarta');
            }
            $booking->save();
        }
        \App\Services\StudioHelper::logActivity(
            $ownerId,
            'payment_verified',
            "Pelunasan Booking: {$booking->client_name}",
            "Tagihan {$booking->client_name} dilunasi (Total Rp " . number_format($totalPrice, 0, ',', '.') . ") oleh " . ($actor?->name ?: 'Admin'),
            'fa-solid fa-check-double',
            'green',
            'Booking',
            (string) $booking->id,
            $actor?->name
        );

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

    /**
     * AMB-09: Only Owner, requires typed confirmation "HAPUS DATA SAMPEL", deletes ONLY is_sample = true rows
     */
    public function resetSampleData(Request $request)
    {
        $actor = auth()->user();
        $owner = $this->getEffectiveOwnerUser();
        if (!$actor || !$actor->isOwner() || !$owner) {
            return response()->json(['success' => false, 'message' => 'Hanya Owner studio yang dapat membersihkan data sampel.'], 403);
        }

        $confirmation = trim((string) $request->input('confirmation_text', ''));
        if ($confirmation !== 'HAPUS DATA SAMPEL') {
            return response()->json([
                'success' => false,
                'message' => 'Konfirmasi tidak cocok. Ketik persis "HAPUS DATA SAMPEL" untuk melanjutkan.',
            ], 422);
        }

        $sampleBookings = Booking::where('user_id', $owner->id)->where('is_sample', true)->get();
        $sampleBookingIds = $sampleBookings->pluck('id');
        $samplePayments = $sampleBookingIds->isNotEmpty()
            ? \App\Models\Payment::where('user_id', $owner->id)->whereIn('booking_id', $sampleBookingIds)->get()
            : collect();
        $sampleExpenses = FinancialExpense::where('user_id', $owner->id)->where('is_sample', true)->get();
        $sampleEmployees = \App\Models\HrisEmployee::where('user_id', $owner->id)->where('is_sample', true)->get();
        $sampleEmployeeIds = $sampleEmployees->pluck('id');
        $sampleReviews = \App\Models\ClientReview::where('user_id', $owner->id)->where('is_sample', true)->get();
        $sampleEvals = \App\Models\OfficeWorkEvaluation::where('user_id', $owner->id)->where('is_sample', true)->get();

        $totalSampleRecords = $sampleBookings->count()
            + $sampleExpenses->count()
            + $sampleEmployees->count()
            + $sampleReviews->count()
            + $sampleEvals->count();
        if ($totalSampleRecords === 0) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada data sampel yang perlu dibersihkan (jumlah data sampel: 0).',
            ], 422);
        }

        // Automatic JSON backup BEFORE deleting sample rows
        $backupDir = storage_path('app/backups');
        if (!\Illuminate\Support\Facades\File::isDirectory($backupDir)) {
            \Illuminate\Support\Facades\File::makeDirectory($backupDir, 0755, true, true);
        }
        $backupFilename = 'sample_backup_' . $owner->id . '_' . date('Ymd_His') . '.json';
        $backupPayload = [
            'created_at' => now('Asia/Jakarta')->toIso8601String(),
            'owner_id' => $owner->id,
            'actor' => $actor->email,
            'bookings' => $sampleBookings->toArray(),
            'payments' => $samplePayments->toArray(),
            'expenses' => $sampleExpenses->toArray(),
            'employees' => $sampleEmployees->toArray(),
            'reviews' => $sampleReviews->toArray(),
            'evaluations' => $sampleEvals->toArray(),
        ];
        \Illuminate\Support\Facades\File::put(
            $backupDir . DIRECTORY_SEPARATOR . $backupFilename,
            json_encode($backupPayload, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE)
        );

        [$deletedBookings, $deletedExpenses, $deletedEmployees, $deletedReviews, $deletedEvals] = \Illuminate\Support\Facades\DB::transaction(function () use ($owner, $sampleBookingIds, $sampleEmployeeIds) {
            if ($sampleBookingIds->isNotEmpty()) {
                \App\Models\Payment::where('user_id', $owner->id)->whereIn('booking_id', $sampleBookingIds)->delete();
                \App\Models\Invoice::where('user_id', $owner->id)->whereIn('booking_id', $sampleBookingIds)->update(['booking_id' => null]);
                \App\Models\Quotation::where('user_id', $owner->id)->whereIn('booking_id', $sampleBookingIds)->update(['booking_id' => null]);
            }
            if ($sampleEmployeeIds->isNotEmpty()) {
                \App\Models\HrisAttendance::where('user_id', $owner->id)->whereIn('employee_id', $sampleEmployeeIds)->delete();
                \App\Models\HrisLeave::where('user_id', $owner->id)->whereIn('employee_id', $sampleEmployeeIds)->delete();
                \App\Models\HrisOvertime::where('user_id', $owner->id)->whereIn('employee_id', $sampleEmployeeIds)->delete();
                \App\Models\HrisPayroll::where('user_id', $owner->id)->whereIn('employee_id', $sampleEmployeeIds)->delete();
            }

            $bDel = Booking::where('user_id', $owner->id)->where('is_sample', true)->delete();
            $eDel = FinancialExpense::where('user_id', $owner->id)->where('is_sample', true)->delete();
            $empDel = \App\Models\HrisEmployee::where('user_id', $owner->id)->where('is_sample', true)->delete();
            $rDel = \App\Models\ClientReview::where('user_id', $owner->id)->where('is_sample', true)->delete();
            $evDel = \App\Models\OfficeWorkEvaluation::where('user_id', $owner->id)->where('is_sample', true)->delete();

            return [$bDel, $eDel, $empDel, $rDel, $evDel];
        });

        \App\Services\StudioHelper::logActivity(
            $owner->id,
            'sample_data_cleaned',
            'Data Sampel Dibersihkan',
            "Membersihkan data sampel (Booking: {$deletedBookings}, Pengeluaran: {$deletedExpenses}, Kru: {$deletedEmployees}, Ulasan: {$deletedReviews}, Evaluasi: {$deletedEvals}). Backup otomatis: {$backupFilename}. Data produksi asli tetap aman.",
            'fa-solid fa-broom',
            'orange',
            null,
            null,
            $actor->name
        );

        return response()->json([
            'success' => true,
            'backup_file' => $backupFilename,
            'deleted' => [
                'bookings' => $deletedBookings,
                'expenses' => $deletedExpenses,
                'employees' => $deletedEmployees,
                'reviews' => $deletedReviews,
                'evaluations' => $deletedEvals,
            ],
            'message' => "Data sampel berhasil dibersihkan (Booking: {$deletedBookings}, Pengeluaran: {$deletedExpenses}, Kru: {$deletedEmployees}). Data transaksi asli tidak tersentuh.",
        ]);
    }

    /**
     * BUG-32: Dedicated Payroll Excel/CSV export endpoint with period filter
     */
    public function exportPayroll(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;
        $period = trim((string) $request->query('period', ''));
        $startDate = $request->query('start');
        $endDate = $request->query('end');

        $payrollQuery = \App\Models\HrisPayroll::where('user_id', $ownerId)->with('employee');
        if ($period !== '') {
            $payrollQuery->where('period_month', $period);
        } elseif ($startDate && $endDate) {
            try {
                $sMonth = \Carbon\Carbon::parse($startDate)->format('Y-m');
                $eMonth = \Carbon\Carbon::parse($endDate)->format('Y-m');
                $payrollQuery->whereBetween('period_month', [$sMonth, $eMonth]);
            } catch (\Throwable $e) {
            }
        }
        $payrolls = $payrollQuery->orderByDesc('period_month')->get();

        $filename = 'laporan-payroll-resmi-' . ($period ?: date('Y-m-d')) . '.csv';
        return response()->streamDownload(function () use ($payrolls, $owner, $period) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, ['LAPORAN PAYROLL RESMI STUDIO']);
            fputcsv($out, ['Studio', $owner->business_name ?: 'PENAPICT']);
            fputcsv($out, ['Periode', $period ?: 'Semua Periode']);
            fputcsv($out, ['Tanggal Unduh', now('Asia/Jakarta')->locale('id')->translatedFormat('d F Y, H:i') . ' WIB']);
            fputcsv($out, []);
            fputcsv($out, ['No', 'Periode', 'Kode Karyawan', 'Nama', 'Divisi', 'Gaji Pokok', 'Tunjangan', 'Lembur', 'Bonus', 'Potongan', 'Gaji Bersih (THP)', 'Status']);

            $no = 1;
            $grandTotal = 0;
            foreach ($payrolls as $p) {
                $grandTotal += (float) $p->net_salary;
                fputcsv($out, [
                    $no++,
                    $p->period_month,
                    $p->employee->employee_code ?? '-',
                    $p->employee->name ?? 'Karyawan #' . $p->employee_id,
                    $p->employee->division ?? '-',
                    (float) $p->base_salary,
                    (float) $p->allowance,
                    (float) $p->overtime_pay,
                    (float) $p->bonus,
                    (float) $p->deductions,
                    (float) $p->net_salary,
                    $p->status === 'paid' ? 'Diterbitkan' : 'Draf',
                ]);
            }
            fputcsv($out, []);
            fputcsv($out, ['', '', '', '', '', '', '', '', '', 'TOTAL PAYROLL', $grandTotal, '']);
            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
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
            $businessUnit = trim((string) $request->query('business_unit', 'all'));

            // 1. Team & Crew Performance Report (Pure Real Database Records)
            $employees = \App\Models\HrisEmployee::whereIn('user_id', $ownerIds)->get();
            $reviews = \App\Models\ClientReview::whereIn('user_id', $ownerIds)->orderByDesc('id')->get();
            $officeEvals = \App\Models\OfficeWorkEvaluation::whereIn('user_id', $ownerIds)->orderByDesc('id')->get();

            $bookingQuery = Booking::whereIn('user_id', $ownerIds);
            if ($businessUnit !== '' && strtolower($businessUnit) !== 'all') {
                $normUnit = strtolower(\App\Services\PenaplusReportService::normalizeUnit($businessUnit));
                $bookingQuery->whereRaw("LOWER(COALESCE(NULLIF(business_unit, ''), 'Penapict')) = ?", [$normUnit]);
            }
            if ($startDate && $endDate) {
                try {
                    $sDateStr = \Carbon\Carbon::parse($startDate)->format('Y-m-d');
                    $eDateStr = \Carbon\Carbon::parse($endDate)->format('Y-m-d');
                    // BUG-29: Inclusive date boundaries
                    $bookingQuery->whereDate('event_date', '>=', $sDateStr)->whereDate('event_date', '<=', $eDateStr);
                } catch (\Throwable $e) {
                }
            }
            $bookings = $bookingQuery->get();

        $teamSummary = $this->buildAuthoritativeTeamCrewData($ownerIds, $employees, $bookings, $startDate, $endDate);
        $teamData = $teamSummary['team_data'];
        $totalCrewSalary = $teamSummary['total_salary'];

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
                return strcasecmp(trim((string) ($b->package_name ?? '')), trim((string) $pkg->name)) === 0;
            });
            $soldCount = $matchedBookings->count();
            $pkgPrice = (float) $pkg->price;
            $hppUnit = (float) $pkg->hpp_total;

            $sumOpsCost = 0.0;
            $sumLinkedExpenses = 0.0;
            if ($soldCount > 0) {
                $omset = 0.0;
                $totalHpp = 0.0;
                $profit = 0.0;
                foreach ($matchedBookings as $mb) {
                    // BUG-07: Single-source BookingProfit calculation (includes ops_cost, package_hpp, linked expenses, discount & addons)
                    $calc = \App\Services\BookingProfit::calculate($mb);
                    $omset += $calc['gross'];
                    $sumOpsCost += $calc['ops_cost'];
                    $sumLinkedExpenses += $calc['linked_expenses'];
                    $totalHpp += $calc['total_cost'];
                    $profit += $calc['net_profit'];
                }
                $margin = $omset > 0 ? round(($profit / $omset) * 100, 1) : 0;
            } else {
                $omset = 0.0;
                $totalHpp = 0.0;
                $profit = 0.0;
                $margin = $pkgPrice > 0 ? round((max(0, $pkgPrice - $hppUnit) / $pkgPrice) * 100, 1) : 0;
            }

            $packageStats[] = [
                'id' => $pkg->id,
                'uuid' => $pkg->uuid,
                'name' => $pkg->name,
                'category' => $pkg->category ?: 'Studio',
                'status' => $pkg->status ?: 'aktif',
                'description' => $pkg->description ?: '',
                'price' => $pkgPrice,
                'sold' => $soldCount,
                'omset' => $omset,
                'hpp' => $hppUnit,
                'ops_cost' => $sumOpsCost,
                'linked_expenses' => $sumLinkedExpenses,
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

            if (count($packageStats) >= 3) {
                $leastSorted = $packageStats;
                usort($leastSorted, fn($a, $b) => $a['sold'] <=> $b['sold']);
                $leastPopular = $leastSorted[0];
            }
        }
        $insufficientPkgComparison = count($packageStats) < 3;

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

        // Cash Flow (Pendapatan Kotor, Uang Masuk strictly from payments, Operasional + Pengeluaran + HRIS Payroll, Kas Bersih)
        $grossRevenue = (float) $bookings->sum(fn($b) => \App\Services\StudioHelper::getBookingContractTotal($b));
        $bookingIdsArr = $bookings->pluck('id')->all();
        $paymentsByBooking = !empty($bookingIdsArr)
            ? \App\Models\Payment::whereIn('user_id', $ownerIds)
                ->whereIn('booking_id', $bookingIdsArr)
                ->selectRaw('booking_id, SUM(amount) as total_paid')
                ->groupBy('booking_id')
                ->pluck('total_paid', 'booking_id')
            : collect();
        $cashInflow = (float) $paymentsByBooking->sum();
        $monthlyOpsCost = (float) \App\Models\FinancialMonthlyOperation::whereIn('user_id', $ownerIds)->sum('total');

        $expenseFilterQuery = \App\Models\FinancialExpense::whereIn('user_id', $ownerIds);
        $payrollFilterQuery = \App\Models\HrisPayroll::whereIn('user_id', $ownerIds)->whereIn('status', ['paid', 'published']);
        if ($startDate && $endDate) {
            try {
                $sD = \Carbon\Carbon::parse($startDate)->format('Y-m-d');
                $eD = \Carbon\Carbon::parse($endDate)->format('Y-m-d');
                $expenseFilterQuery->whereDate('date', '>=', $sD)->whereDate('date', '<=', $eD);
                $payrollFilterQuery->whereBetween('period_month', [\Carbon\Carbon::parse($startDate)->format('Y-m'), \Carbon\Carbon::parse($endDate)->format('Y-m')]);
            } catch (\Throwable $e) {
            }
        }
        $extraExpenses = (float) $expenseFilterQuery->sum('amount');
        // AMB-02: Official published HRIS payroll automatically included as salary outflow
        $hrisPayrollCost = (float) $payrollFilterQuery->sum('net_salary');
        $totalOutflow = $monthlyOpsCost + $extraExpenses + $hrisPayrollCost;
        $netCashFlow = $cashInflow - $totalOutflow;
        $totalReceivables = max(0, $grossRevenue - $cashInflow);

        $pelunasanDays = (int) ($owner->pelunasan_days ?? 7);

        // Piutang Klien (AMB-04: Jatuh tempo pelunasan = event_date - pelunasan_days from Settings)
        $unpaidClients = $bookings->filter(function($b) use ($paymentsByBooking) {
            $contractTotal = \App\Services\StudioHelper::getBookingContractTotal($b);
            $paid = isset($paymentsByBooking[$b->id]) ? (float) $paymentsByBooking[$b->id] : (float) ($b->paid_amount ?: 0);
            return ($contractTotal > 0 && $paid < $contractTotal) || $b->payment_status !== 'Lunas';
        })->map(function($b) use ($pelunasanDays, $paymentsByBooking) {
            $pkgPrice = \App\Services\StudioHelper::getBookingContractTotal($b);
            $paid = isset($paymentsByBooking[$b->id]) ? (float) $paymentsByBooking[$b->id] : (float) ($b->paid_amount ?: 0);
            $rem = max(0, $pkgPrice - $paid);
            $dueMeta = $this->formatPelunasanDueState($b->event_date, $pelunasanDays);

            return [
                'id' => $b->id,
                'uuid' => $b->uuid,
                'client_name' => $b->client_name ?: 'Klien',
                'client_phone' => $b->client_wa_number ?: $b->client_phone ?: '-',
                'event_date' => $b->event_date ? (\Carbon\Carbon::parse($b->event_date)->format('Y-m-d')) : '-',
                'pelunasan_due_date' => $dueMeta['due_date'],
                'days_diff' => $dueMeta['days_diff'],
                'is_overdue' => $dueMeta['is_overdue'],
                'package_name' => $b->package_name ?: 'Paket Studio',
                'package_price' => $pkgPrice,
                'paid_amount' => $paid,
                'dp_required' => (float) ($b->dp_required ?: $b->dp_amount ?: 0),
                'dp_proof_url' => $b->dp_proof_url,
                'verified_by' => $b->verified_by,
                'verified_at' => $b->verified_at ? \Carbon\Carbon::parse($b->verified_at)->timezone('Asia/Jakarta')->format('d M Y H:i') : null,
                'payment_status' => $b->payment_status ?: 'Menunggu DP',
                'remaining' => $rem,
                'due_status' => $dueMeta['due_status'],
                'lead_source' => $b->lead_source ?: $b->source ?: 'Chat WhatsApp',
            ];
        })->sortBy('days_diff')->values();

        // Asal Kedatangan Klien (Lead Sources)
        $leadSources = $bookings->groupBy(fn($b) => trim($b->lead_source ?: $b->source ?: 'Chat WhatsApp'));
        $leadSourceData = [];
        $topLeadSource = null;

        foreach ($leadSources as $src => $srcBookings) {
            if (!$src) $src = 'Chat WhatsApp';
            $cnt = $srcBookings->count();
            $leadsCnt = $cnt;
            $rev = (float) $srcBookings->sum('package_price');
            $pct = $totalBookingsCount > 0 ? round(($cnt / $totalBookingsCount) * 100, 1) : 0;
            // BUG-19: Closing % computed properly with % sign
            $closingRatePct = $leadsCnt > 0 ? round(($cnt / $leadsCnt) * 100) : 0;
            $leadSourceData[] = [
                'channel' => $src,
                'leads' => $leadsCnt,
                'closing' => $cnt,
                'closing_rate' => $closingRatePct . '%',
                'closing_rate_pct' => $closingRatePct,
                'share_pct' => $pct,
                'revenue' => $rev,
            ];
        }
        usort($leadSourceData, fn($a, $b) => $b['leads'] <=> $a['leads'] ?: $b['revenue'] <=> $a['revenue']);
        if (!empty($leadSourceData)) {
            $topLeadSource = $leadSourceData[0];
        }

        // AMB-09: Sample counts for UI hide/confirm
        $sampleCounts = [
            'bookings' => Booking::whereIn('user_id', $ownerIds)->where('is_sample', true)->count(),
            'expenses' => FinancialExpense::whereIn('user_id', $ownerIds)->where('is_sample', true)->count(),
            'employees' => \App\Models\HrisEmployee::whereIn('user_id', $ownerIds)->where('is_sample', true)->count(),
            'reviews' => \App\Models\ClientReview::whereIn('user_id', $ownerIds)->where('is_sample', true)->count(),
            'evaluations' => \App\Models\OfficeWorkEvaluation::whereIn('user_id', $ownerIds)->where('is_sample', true)->count(),
        ];
        $sampleCounts['total'] = array_sum($sampleCounts);

        $penaplusSummary = \App\Services\PenaplusReportService::buildSummary($ownerId, $businessUnit ?: 'all', $startDate, $endDate);

        return response()->json([
            'success' => true,
            'data' => [
                'sample_counts' => $sampleCounts,
                'penaplus' => $penaplusSummary,
                'team' => [
                    'total_crew' => $employees->count(),
                    'total_salary' => $totalCrewSalary,
                    'hris_payroll_cost' => $hrisPayrollCost,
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
                    'insufficient_comparison' => $insufficientPkgComparison,
                    'addons' => $addonsList,
                    'top_addon' => $topAddon,
                    'seasonal_chart' => $seasonalChart,
                    'peak_season' => $peakSeasonInfo,
                    'low_season' => $lowSeasonInfo,
                ],
                'operations' => [
                    'settings' => $opsSetting,
                    'pelunasan_days' => $pelunasanDays,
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
                    'hris_payroll_cost' => $hrisPayrollCost,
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

                // RT-21: Do NOT insert custom booking package names into studio_packages table.
                // Keep custom booking stats in-memory only so AI and official catalog remain strictly Owner-managed.
                $virtualPkg = new \App\Models\StudioPackage([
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
                    'description' => 'Paket custom dari transaksi booking (analitik in-memory, tidak masuk katalog resmi)',
                ]);
                $definedPackages->push($virtualPkg);
                $existingPkgNames[] = strtolower($trimmedBp);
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

        return [$definedPackages, $definedAddons];
    }

    // ==================== PENAPLUS SYNC ENDPOINTS ====================

    public function exportPenaplusExcel(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;
        $unit = (string) $request->query('business_unit', 'all');
        $startDate = $request->query('start');
        $endDate = $request->query('end');

        $summary = \App\Services\PenaplusReportService::buildSummary($ownerId, $unit, $startDate, $endDate);
        $unitSlug = $summary['business_unit'] === 'all' ? 'semua-unit' : \Illuminate\Support\Str::slug($summary['business_unit']);
        $filename = "laporan-penaplus-{$unitSlug}-{$summary['period_month']}.xlsx";

        return \App\Services\PenaplusExcelService::toXlsxResponse($summary, $filename);
    }

    public function exportPenaplusCsv(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;
        $unit = (string) $request->query('business_unit', 'all');
        $startDate = $request->query('start');
        $endDate = $request->query('end');

        $summary = \App\Services\PenaplusReportService::buildSummary($ownerId, $unit, $startDate, $endDate);
        $unitSlug = $summary['business_unit'] === 'all' ? 'semua-unit' : \Illuminate\Support\Str::slug($summary['business_unit']);
        $filename = "laporan-penaplus-{$unitSlug}-{$summary['period_month']}.csv";

        return response()->streamDownload(function () use ($summary) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));

            fputcsv($out, ['LAPORAN BULANAN PENAPLUS', strtoupper($summary['business_unit']), $summary['period_month']]);
            fputcsv($out, ['Omzet', $summary['omzet'], 'Total HPP', $summary['hpp']['total'], 'Laba Bersih', $summary['laba_bersih'], 'Extras (Setoran)', $summary['extras'], 'Setoran Fix', $summary['setoran']['jumlah_setoran_fix']]);
            fputcsv($out, []);

            // Sheet Laporan columns
            fputcsv($out, ['BAGIAN 1: LAPORAN']);
            fputcsv($out, ['No', 'Tanggal', 'Klien', 'Unit Usaha', 'Paket utama', 'Paket tambahan', 'Alamat', 'No. HP', 'Marketing', 'Harga paket', 'Extras', 'Bulan', 'PENGELUARAN (HPP)', 'PENDAPATAN', 'VALIDASI JUMLAH']);
            foreach ($summary['bookings'] as $b) {
                fputcsv($out, [
                    $b['no'], $b['tanggal'], $b['client_name'], $b['business_unit'], $b['package_name'],
                    $b['addon_package'], $b['address'], $b['phone'], $b['marketing'], $b['package_price'],
                    $b['extras'], $b['bulan'], $b['total_hpp'], $b['pendapatan'], $b['validasi_jumlah'],
                ]);
            }
            fputcsv($out, []);

            // Sheet HPP columns
            fputcsv($out, ['BAGIAN 2: HPP PER KLIEN']);
            fputcsv($out, ['No', 'Tanggal', 'Klien', 'Harga paket', 'Crew foto', 'Cetak 4R', 'Packaging', 'Album', 'Cetak jumbo & frame', 'Crew cinema', 'Laba cinema', 'Crew liputan', 'Laba liputan', 'Crew konten', 'Laba konten', 'Sales fee', 'Diskon', 'Total HPP', 'Bulan', 'Item cetak 4R', 'Item jumbo & frame']);
            foreach ($summary['bookings'] as $b) {
                fputcsv($out, [
                    $b['no'], $b['tanggal'], $b['client_name'], $b['package_price'], $b['crew_foto'], $b['cetak_4r'],
                    $b['packaging'], $b['album'], $b['cetak_jumbo'], $b['crew_cinema'], $b['laba_cinema'],
                    $b['crew_liputan'], $b['laba_liputan'], $b['crew_konten'], $b['laba_konten'],
                    $b['sales_fee'], $b['discount'], $b['total_hpp'], $b['bulan'], $b['print_4r_item'], $b['print_jumbo_item'],
                ]);
            }

            fclose($out);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'max-age=0, no-cache, must-revalidate',
        ]);
    }

    public function getCrewTariffs(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false], 401);
        }
        $rows = \App\Models\CrewFeeTariff::where('user_id', $owner->id)
            ->orderBy('role')
            ->orderBy('crew_name')
            ->get();

        return response()->json(['success' => true, 'data' => $rows]);
    }

    public function storeCrewTariff(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false], 401);
        }

        $validated = $request->validate([
            'crew_name' => 'required|string|max:120',
            'role' => 'required|string|max:80',
            'business_unit' => 'nullable|string|max:60',
            'standard_fee' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:255',
        ]);

        $unit = \App\Services\PenaplusReportService::normalizeUnit($validated['business_unit'] ?? 'Penapict');
        if ($unit === 'all') {
            $unit = 'Penapict';
        }

        if ($request->filled('id')) {
            $row = \App\Models\CrewFeeTariff::findForOwner($owner->id, $request->input('id'));
            if (!$row) {
                return response()->json(['success' => false, 'message' => 'Tarif kru tidak ditemukan'], 404);
            }
            $this->authorize('update', $row);
            $row->update(array_merge($validated, ['business_unit' => $unit]));
            return response()->json(['success' => true, 'data' => $row]);
        }

        $row = \App\Models\CrewFeeTariff::create(array_merge($validated, [
            'user_id' => $owner->id,
            'business_unit' => $unit,
        ]));

        return response()->json(['success' => true, 'data' => $row]);
    }

    public function deleteCrewTariff($id)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false], 401);
        }
        $row = \App\Models\CrewFeeTariff::findForOwner($owner->id, $id);
        if (!$row) {
            return response()->json(['success' => false, 'message' => 'Tarif kru tidak ditemukan'], 404);
        }
        $this->authorize('delete', $row);
        $row->delete();

        return response()->json(['success' => true]);
    }

    public function getPrintConfig(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false], 401);
        }
        $unit = \App\Services\PenaplusReportService::normalizeUnit($request->query('business_unit', 'Penapict'));
        if ($unit === 'all') {
            $unit = 'Penapict';
        }
        $period = (string) $request->query('period_month', now('Asia/Jakarta')->format('Y-m'));

        return response()->json([
            'success' => true,
            'data' => \App\Services\PenaplusReportService::getPrintPricesForPeriod($owner->id, $unit, $period),
            'business_unit' => $unit,
            'period_month' => $period,
        ]);
    }

    public function savePrintConfig(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false], 401);
        }

        $validated = $request->validate([
            'business_unit' => 'nullable|string|max:60',
            'period_month' => 'nullable|string|max:10',
            'price_4r_sheet' => 'required|numeric|min:0',
            'price_10r' => 'nullable|numeric|min:0',
            'price_12r_cetak' => 'nullable|numeric|min:0',
            'price_12r_frame' => 'nullable|numeric|min:0',
            'price_16r_cetak' => 'nullable|numeric|min:0',
            'price_16r_frame' => 'nullable|numeric|min:0',
            'price_20r_cetak' => 'nullable|numeric|min:0',
            'price_20r_frame' => 'nullable|numeric|min:0',
            'price_wedding_book' => 'nullable|numeric|min:0',
        ]);

        $unit = \App\Services\PenaplusReportService::normalizeUnit($validated['business_unit'] ?? 'Penapict');
        if ($unit === 'all') {
            $unit = 'Penapict';
        }
        $period = trim((string) ($validated['period_month'] ?? '')) ?: now('Asia/Jakarta')->format('Y-m');

        $cfg = \App\Models\PrintPriceConfig::updateOrCreate(
            ['user_id' => $owner->id, 'business_unit' => $unit, 'period_month' => $period],
            [
                'price_4r_sheet' => (float) $validated['price_4r_sheet'],
                'price_10r' => (float) ($validated['price_10r'] ?? 8500),
                'price_12r_cetak' => (float) ($validated['price_12r_cetak'] ?? 24000),
                'price_12r_frame' => (float) ($validated['price_12r_frame'] ?? 48000),
                'price_16r_cetak' => (float) ($validated['price_16r_cetak'] ?? 50000),
                'price_16r_frame' => (float) ($validated['price_16r_frame'] ?? 65000),
                'price_20r_cetak' => (float) ($validated['price_20r_cetak'] ?? 0),
                'price_20r_frame' => (float) ($validated['price_20r_frame'] ?? 0),
                'price_wedding_book' => (float) ($validated['price_wedding_book'] ?? 395000),
            ]
        );

        return response()->json(['success' => true, 'data' => $cfg]);
    }

    public function getSettlement(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false], 401);
        }
        $unit = \App\Services\PenaplusReportService::normalizeUnit($request->query('business_unit', 'Penapict'));
        if ($unit === 'all') {
            $unit = 'Penapict';
        }
        $period = trim((string) $request->query('period_month', '')) ?: now('Asia/Jakarta')->format('Y-m');

        $settlement = \App\Models\MonthlySettlement::where('user_id', $owner->id)
            ->where('business_unit', $unit)
            ->where('period_month', $period)
            ->first();

        return response()->json([
            'success' => true,
            'data' => $settlement ?: [
                'business_unit' => $unit,
                'period_month' => $period,
                'saldo_awal' => 0,
                'saldo_cetak_frame' => 0,
                'kasbon_owner' => 0,
                'koreksi_cetak' => null,
                'koreksi_frame' => null,
                'album_magnetik_setoran' => null,
                'profit_share_rules' => \App\Services\PenaplusReportService::defaultProfitShareRules($unit),
                'notes' => '',
            ],
        ]);
    }

    public function saveSettlement(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        if (!$owner) {
            return response()->json(['success' => false], 401);
        }

        $validated = $request->validate([
            'business_unit' => 'nullable|string|max:60',
            'period_month' => 'required|string|max:10',
            'saldo_awal' => 'nullable|numeric',
            'saldo_cetak_frame' => 'nullable|numeric',
            'kasbon_owner' => 'nullable|numeric|min:0',
            'koreksi_cetak' => 'nullable|numeric|min:0',
            'koreksi_frame' => 'nullable|numeric|min:0',
            'album_magnetik_setoran' => 'nullable|numeric|min:0',
            'profit_share_rules' => 'nullable|array',
            'notes' => 'nullable|string',
        ]);

        $unit = \App\Services\PenaplusReportService::normalizeUnit($validated['business_unit'] ?? 'Penapict');
        if ($unit === 'all') {
            $unit = 'Penapict';
        }

        $settlement = \App\Models\MonthlySettlement::updateOrCreate(
            [
                'user_id' => $owner->id,
                'business_unit' => $unit,
                'period_month' => $validated['period_month'],
            ],
            [
                'saldo_awal' => (float) ($validated['saldo_awal'] ?? 0),
                'saldo_cetak_frame' => (float) ($validated['saldo_cetak_frame'] ?? 0),
                'kasbon_owner' => (float) ($validated['kasbon_owner'] ?? 0),
                'koreksi_cetak' => $request->filled('koreksi_cetak') ? (float) $validated['koreksi_cetak'] : null,
                'koreksi_frame' => $request->filled('koreksi_frame') ? (float) $validated['koreksi_frame'] : null,
                'album_magnetik_setoran' => $request->filled('album_magnetik_setoran') ? (float) $validated['album_magnetik_setoran'] : null,
                'profit_share_rules' => $request->has('profit_share_rules') ? $validated['profit_share_rules'] : null,
                'notes' => $validated['notes'] ?? null,
            ]
        );

        return response()->json(['success' => true, 'message' => 'Data setoran, kasbon, saldo cetak & pembagian laba berhasil disimpan!', 'data' => $settlement]);
    }
}

