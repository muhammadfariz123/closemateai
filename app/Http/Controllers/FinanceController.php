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
            Log::error('Error generating XLSX via PhpSpreadsheet: ' . $e->getMessage());
            // Safe fallback if reader/writer encounters unexpected environment issue
            $filename = 'laporan-keuangan-penapict-' . date('Y-m-d') . '.xml';
            return response($xml, 200, [
                'Content-Type' => 'application/xml; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="' . $filename . '"',
                'Cache-Control' => 'max-age=0, no-cache, must-revalidate, proxy-revalidate',
            ]);
        }
    }

    public function exportCsv(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $startDate = $request->query('start');
        $endDate = $request->query('end');

        $bookingQuery = Booking::where('user_id', $ownerId)->orderBy('event_date', 'asc');
        if ($startDate && $endDate) {
            $bookingQuery->whereBetween('event_date', [$startDate, $endDate]);
        }
        $bookings = $bookingQuery->get();

        $expenseQuery = FinancialExpense::where('user_id', $ownerId)->orderBy('date', 'desc');
        if ($startDate && $endDate) {
            $expenseQuery->whereBetween('date', [$startDate, $endDate]);
        }
        $expenses = $expenseQuery->get();

        $employees = \App\Models\HrisEmployee::where('user_id', $ownerId)->orderBy('id', 'asc')->get();
        $officeEvals = \App\Models\OfficeWorkEvaluation::where('user_id', $ownerId)->orderByDesc('created_at')->get();
        $reviews = \App\Models\ClientReview::where('user_id', $ownerId)->orderByDesc('created_at')->get();

        $filename = 'laporan-keuangan-penapict-' . date('Y-m-d') . '.csv';

        return response()->streamDownload(function () use ($bookings, $expenses, $employees, $officeEvals, $reviews, $ownerId, $startDate, $endDate) {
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
                $overtime = ($countSessions > 10 ? ($countSessions - 10) * $overtimeRate : 0);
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

    public function resetSampleData(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        Booking::where('user_id', $ownerId)->delete();
        \App\Models\HrisEmployee::where('user_id', $ownerId)->delete();
        FinancialExpense::where('user_id', $ownerId)->delete();
        FinancialMasterSalary::where('user_id', $ownerId)->delete();
        FinancialMonthlyOperation::where('user_id', $ownerId)->delete();
        \App\Models\ClientReview::where('user_id', $ownerId)->delete();
        \App\Models\OfficeWorkEvaluation::where('user_id', $ownerId)->delete();

        return response()->json([
            'success' => true,
            'message' => 'Seluruh data sampel berhasil dibersihkan! Sistem sekarang dalam kondisi murni (0) untuk pengujian Anda.',
        ]);
    }

    public function getAnalytics(Request $request)
    {
        $owner = $this->getEffectiveOwnerUser();
        $ownerId = $owner ? $owner->id : 1;

        $startDate = $request->query('start');
        $endDate = $request->query('end');

        // 1. Team & Crew Performance Report (Pure Real Database Records)
        $employees = \App\Models\HrisEmployee::where('user_id', $ownerId)->get();
        $reviews = \App\Models\ClientReview::where('user_id', $ownerId)->orderByDesc('id')->get();
        $officeEvals = \App\Models\OfficeWorkEvaluation::where('user_id', $ownerId)->orderByDesc('id')->get();

        $bookingQuery = Booking::where('user_id', $ownerId);
        if ($startDate && $endDate) {
            $bookingQuery->whereBetween('event_date', [$startDate, $endDate]);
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
            $overtime = ($countSessions > 10 ? ($countSessions - 10) * $overtimeRate : 0);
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

        // 2. Packages & Sales Performance
        $packageGroups = $bookings->groupBy('package_name');
        $packageStats = [];
        foreach ($packageGroups as $pkgName => $pkgBookings) {
            $count = $pkgBookings->count();
            $omset = (float) $pkgBookings->sum('package_price');
            $avgPrice = $count > 0 ? ($omset / $count) : 0;
            $hpp = (float) ($pkgBookings->sum('hpp_amount') ?: ($omset * 0.35));
            $profit = max(0, $omset - $hpp);
            $margin = $omset > 0 ? round(($profit / $omset) * 100, 1) : 0;

            $packageStats[] = [
                'name' => $pkgName ?: 'Paket Reguler',
                'category' => (stripos($pkgName, 'wedding') !== false ? 'Wedding' : (stripos($pkgName, 'prewed') !== false ? 'Prewedding' : 'Studio')),
                'price' => $avgPrice,
                'sold' => $count,
                'omset' => $omset,
                'hpp' => $hpp,
                'profit' => $profit,
                'margin' => $margin,
            ];
        }
        usort($packageStats, fn($a, $b) => $b['sold'] <=> $a['sold']);
        $mostPopular = $packageStats[0] ?? null;
        usort($packageStats, fn($a, $b) => $b['profit'] <=> $a['profit']);
        $mostProfitable = $packageStats[0] ?? null;
        usort($packageStats, fn($a, $b) => $a['sold'] <=> $b['sold']);
        $leastPopular = $packageStats[0] ?? null;

        // Addons from bookings
        $addonsMap = [];
        foreach ($bookings as $b) {
            if ($b->extras_detail) {
                $extras = is_array($b->extras_detail) ? $b->extras_detail : json_decode($b->extras_detail, true);
                if (is_array($extras)) {
                    foreach ($extras as $ex) {
                        $itemName = $ex['name'] ?? $ex['item'] ?? 'Addon';
                        $price = (float)($ex['price'] ?? 0);
                        if (!isset($addonsMap[$itemName])) {
                            $addonsMap[$itemName] = ['item' => $itemName, 'price' => $price, 'sold' => 0, 'revenue' => 0];
                        }
                        $addonsMap[$itemName]['sold']++;
                        $addonsMap[$itemName]['revenue'] += $price;
                    }
                }
            }
        }
        $addons = array_values($addonsMap);

        // 3. Studio Operations & Cash Flow
        $totalReceivables = (float) $bookings->where('payment_status', '!=', 'Lunas')->sum(function($b) {
            return max(0, (float)$b->package_price - (float)$b->paid_amount);
        });

        $leadSources = $bookings->groupBy('lead_source');
        $leadSourceData = [];
        foreach ($leadSources as $src => $srcBookings) {
            if (!$src) continue;
            $cnt = $srcBookings->count();
            $rev = (float) $srcBookings->sum('package_price');
            $leadSourceData[] = [
                'channel' => $src,
                'leads' => $cnt,
                'closing' => '100%',
                'revenue' => $rev,
            ];
        }

        $unpaidClients = $bookings->where('payment_status', '!=', 'Lunas')->take(10)->map(function($b) {
            return [
                'client_name' => $b->client_name,
                'client_phone' => $b->client_wa_number ?: $b->client_phone,
                'event_date' => $b->event_date ? $b->event_date->format('Y-m-d') : '-',
                'package_name' => $b->package_name,
                'package_price' => (float)$b->package_price,
                'paid_amount' => (float)$b->paid_amount,
                'remaining' => max(0, (float)$b->package_price - (float)$b->paid_amount),
            ];
        });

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
                    'addons' => $addons,
                ],
                'operations' => [
                    'studio_utilization' => $bookings->count() > 0 ? min(100, round(($bookings->count() / 30) * 100, 1)) . '%' : '0%',
                    'total_receivables' => $totalReceivables,
                    'lead_sources' => $leadSourceData,
                    'unpaid_clients' => $unpaidClients,
                ]
            ]
        ]);
    }
}

