<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingCrewAssignment;
use App\Models\CrewFeeTariff;
use App\Models\FinancialExpense;
use App\Models\FinancialMasterSalary;
use App\Models\FinancialMonthlyOperation;
use App\Models\HrisPayroll;
use App\Models\MonthlySettlement;
use App\Models\PrintPriceConfig;
use App\Models\StudioPackage;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class PenaplusReportService
{
    public const BUSINESS_UNITS = ['Penapict', 'Teras Studio', 'Penapict Studio'];

    public static function normalizeUnit(?string $unit): string
    {
        $u = strtolower(trim((string) $unit));
        if ($u === '' || $u === 'all' || $u === 'semua') {
            return 'all';
        }
        if (str_contains($u, 'teras')) {
            return 'Teras Studio';
        }
        if (str_contains($u, 'penapict studio') || $u === 'ps') {
            return 'Penapict Studio';
        }
        return 'Penapict';
    }

    public static function defaultPrintPrices(): array
    {
        return [
            'price_4r_sheet' => 1200.0,
            'price_10r' => 8500.0,
            'price_12r_cetak' => 24000.0,
            'price_12r_frame' => 48000.0,
            'price_16r_cetak' => 50000.0,
            'price_16r_frame' => 65000.0,
            'price_20r_cetak' => 0.0,
            'price_20r_frame' => 0.0,
            'price_wedding_book' => 395000.0,
        ];
    }

    public static function defaultProfitShareRules(string $unit = 'Penapict'): array
    {
        if ($unit === 'Teras Studio') {
            return [
                ['name' => 'Bagi Hasil Owner Bangunan', 'percent' => 30.0, 'recipient' => 'Owner Bangunan'],
                ['name' => 'Insentif Diana (TS)', 'percent' => 5.0, 'recipient' => 'Diana'],
            ];
        }
        return [
            ['name' => 'Insentif Edit Cetak', 'percent' => 1.0, 'recipient' => 'Diana'],
            ['name' => 'Saham Umi', 'percent' => 10.0, 'recipient' => 'Umi'],
            ['name' => 'Insentif Nanang', 'percent' => 0.0, 'recipient' => 'Nanang'],
        ];
    }

    public static function extractExtrasAmount(Booking $b): float
    {
        $direct = (float) ($b->extras_amount ?? 0);
        if ($direct > 0) {
            return $direct;
        }
        $detail = $b->extras_detail;
        if (!is_array($detail)) {
            return 0.0;
        }
        if (isset($detail['jumlah'])) {
            return (float) $detail['jumlah'];
        }
        // Array of extra line items [{jenis, nominal, keterangan}]
        $sum = 0.0;
        foreach ($detail as $k => $v) {
            if (is_array($v) && isset($v['nominal'])) {
                $sum += (float) $v['nominal'];
            } elseif (in_array($k, ['cetak', 'drive', 'transport', 'lainnya'], true)) {
                $sum += (float) $v;
            }
        }
        return $sum;
    }

    /**
     * Compute HPP cetak 4R & Jumbo/Frame automatically from package print_composition + PrintPriceConfig
     */
    public static function computePrintCostsFromComposition(?array $comp, array $prices): array
    {
        if (empty($comp)) {
            return [
                'cetak_4r' => 0.0,
                'cetak_jumbo' => 0.0,
                'cetak_only_bill' => 0.0,
                'frame_only_bill' => 0.0,
                'qty_4r' => 0,
                'qty_10r' => 0,
                'qty_12r_jumbo' => 0,
                'qty_16r' => 0,
                'qty_20r' => 0,
                'qty_wedding_book' => 0,
            ];
        }

        $q4r = (int) ($comp['qty_4r'] ?? 0);
        $q10r = (int) ($comp['qty_10r'] ?? 0);
        $q12r = (int) ($comp['qty_12r_jumbo'] ?? ($comp['qty_12r'] ?? 0));
        $q16r = (int) ($comp['qty_16r'] ?? 0);
        $q20r = (int) ($comp['qty_20r'] ?? 0);
        $qWb = (int) ($comp['wedding_book'] ?? 0);

        $c4r = $q4r * (float) ($prices['price_4r_sheet'] ?? 1200);
        $c10r = $q10r * (float) ($prices['price_10r'] ?? 8500);
        $c12rCetak = $q12r * (float) ($prices['price_12r_cetak'] ?? 24000);
        $c12rFrame = $q12r * (float) ($prices['price_12r_frame'] ?? 48000);
        $c16rCetak = $q16r * (float) ($prices['price_16r_cetak'] ?? 50000);
        $c16rFrame = $q16r * (float) ($prices['price_16r_frame'] ?? 65000);
        $c20rCetak = $q20r * (float) ($prices['price_20r_cetak'] ?? 0);
        $c20rFrame = $q20r * (float) ($prices['price_20r_frame'] ?? 0);
        $cWb = $qWb * (float) ($prices['price_wedding_book'] ?? 395000);

        $jumboHpp = $c10r + $c12rCetak + $c12rFrame + $c16rCetak + $c16rFrame + $c20rCetak + $c20rFrame;
        $cetakOnlyBill = $cWb + $c4r + $c10r + $c12rCetak + $c16rCetak + $c20rCetak;
        $frameOnlyBill = $c12rFrame + $c16rFrame + $c20rFrame;

        return [
            'cetak_4r' => $c4r,
            'cetak_jumbo' => $jumboHpp,
            'cetak_only_bill' => $cetakOnlyBill,
            'frame_only_bill' => $frameOnlyBill,
            'qty_4r' => $q4r,
            'qty_10r' => $q10r,
            'qty_12r_jumbo' => $q12r,
            'qty_16r' => $q16r,
            'qty_20r' => $q20r,
            'qty_wedding_book' => $qWb,
        ];
    }

    public static function getPrintPricesForPeriod(int $userId, string $unit, string $periodMonth): array
    {
        $cfg = PrintPriceConfig::where('user_id', $userId)
            ->when($unit !== 'all', fn ($q) => $q->where('business_unit', $unit))
            ->whereIn('period_month', [$periodMonth, 'default'])
            ->orderByRaw("CASE WHEN period_month = ? THEN 0 ELSE 1 END", [$periodMonth])
            ->first();

        if (!$cfg) {
            return self::defaultPrintPrices();
        }

        return [
            'price_4r_sheet' => (float) $cfg->price_4r_sheet,
            'price_10r' => (float) $cfg->price_10r,
            'price_12r_cetak' => (float) $cfg->price_12r_cetak,
            'price_12r_frame' => (float) $cfg->price_12r_frame,
            'price_16r_cetak' => (float) $cfg->price_16r_cetak,
            'price_16r_frame' => (float) $cfg->price_16r_frame,
            'price_20r_cetak' => (float) $cfg->price_20r_cetak,
            'price_20r_frame' => (float) $cfg->price_20r_frame,
            'price_wedding_book' => (float) $cfg->price_wedding_book,
        ];
    }

    /**
     * Build complete PENAPLUS summary (Laporan, HPP, Extras, Crew Assignments, Tagihan Cetak & Frame, Setoran & Kasbon, Pembagian Laba)
     */
    public static function buildSummary(int $userId, string $unit = 'all', ?string $startDate = null, ?string $endDate = null): array
    {
        $unit = self::normalizeUnit($unit);
        $periodMonth = Carbon::now('Asia/Jakarta')->format('Y-m');
        if ($startDate) {
            try {
                $periodMonth = Carbon::parse($startDate, 'Asia/Jakarta')->format('Y-m');
            } catch (\Throwable $e) {
            }
        }

        $bookingQuery = Booking::where('user_id', $userId)->with('crewAssignments')->orderBy('event_date', 'asc')->orderBy('id', 'asc');
        $expenseQuery = FinancialExpense::where('user_id', $userId)->orderBy('date', 'asc');

        if ($unit !== 'all') {
            $bookingQuery->where(function ($q) use ($unit) {
                $q->where('business_unit', $unit);
                if ($unit === 'Penapict') {
                    $q->orWhereNull('business_unit');
                }
            });
        }

        if ($startDate && $endDate) {
            try {
                $sD = Carbon::parse($startDate, 'Asia/Jakarta')->format('Y-m-d');
                $eD = Carbon::parse($endDate, 'Asia/Jakarta')->format('Y-m-d');
                $bookingQuery->whereDate('event_date', '>=', $sD)->whereDate('event_date', '<=', $eD);
                $expenseQuery->whereDate('date', '>=', $sD)->whereDate('date', '<=', $eD);
            } catch (\Throwable $e) {
            }
        }

        $bookings = $bookingQuery->get();
        $expenses = $expenseQuery->get();

        // Package lookup for print composition
        $packages = StudioPackage::where('user_id', $userId)->get()->keyBy(fn ($p) => strtolower(trim((string) $p->name)));
        $printPrices = self::getPrintPricesForPeriod($userId, $unit, $periodMonth);

        $bookingRows = [];
        $extrasRows = [];
        $crewAssignmentRows = [];

        $totOmzet = 0.0;
        $totExtras = 0.0;
        $totCrewFoto = 0.0;
        $totCetak4r = 0.0;
        $totPackaging = 0.0;
        $totAlbum = 0.0;
        $totCetakJumbo = 0.0;
        $totCrewCinema = 0.0;
        $totLabaCinema = 0.0;
        $totCrewLiputan = 0.0;
        $totLabaLiputan = 0.0;
        $totCrewKonten = 0.0;
        $totLabaKonten = 0.0;
        $totSalesFee = 0.0;
        $totDiscount = 0.0;
        $totHpp = 0.0;

        $autoTagihanCetak = 0.0;
        $autoTagihanFrame = 0.0;
        $printQtyTotals = [
            'wedding_book' => 0,
            '4r' => 0,
            '10r' => 0,
            '12r_jumbo' => 0,
            '16r' => 0,
            '20r' => 0,
        ];

        $no = 1;
        foreach ($bookings as $b) {
            $bDate = $b->event_date ? Carbon::parse($b->event_date) : null;
            $bMonthName = $bDate ? $bDate->locale('id')->translatedFormat('F') : '-';
            $bPrice = (float) ($b->package_price ?: 0) * max(1, (int) ($b->package_qty ?: 1));
            $bExtras = self::extractExtrasAmount($b);

            // Crew costs: prioritize BookingCrewAssignment if rows exist, else Booking columns
            $crewFoto = (float) ($b->cost_crew_foto ?? 0);
            $crewCinema = (float) ($b->cost_crew_cinema ?? 0);
            $crewLiputan = (float) ($b->cost_crew_liputan ?? 0);
            $crewKonten = (float) ($b->cost_crew_konten ?? 0);

            if ($b->crewAssignments && $b->crewAssignments->isNotEmpty()) {
                $byRole = ['foto' => 0.0, 'cinema' => 0.0, 'liputan' => 0.0, 'konten' => 0.0];
                foreach ($b->crewAssignments as $asg) {
                    $roleLow = strtolower((string) $asg->role);
                    $fee = (float) $asg->effective_fee;
                    if (str_contains($roleLow, 'cinema')) {
                        $byRole['cinema'] += $fee;
                    } elseif (str_contains($roleLow, 'liputan')) {
                        $byRole['liputan'] += $fee;
                    } elseif (str_contains($roleLow, 'konten') || str_contains($roleLow, 'content') || str_contains($roleLow, 'wcc')) {
                        $byRole['konten'] += $fee;
                    } else {
                        $byRole['foto'] += $fee;
                    }
                    $crewAssignmentRows[] = [
                        'id' => $asg->uuid,
                        'booking_id' => $b->id,
                        'client_name' => $b->client_name,
                        'event_date' => $bDate ? $bDate->format('d/m/Y') : '-',
                        'package_name' => $b->package_name,
                        'crew_name' => $asg->crew_name,
                        'role' => $asg->role,
                        'standard_fee' => (float) $asg->standard_fee,
                        'custom_fee' => $asg->custom_fee !== null ? (float) $asg->custom_fee : null,
                        'effective_fee' => $fee,
                    ];
                }
                if ($byRole['foto'] > 0) $crewFoto = $byRole['foto'];
                if ($byRole['cinema'] > 0) $crewCinema = $byRole['cinema'];
                if ($byRole['liputan'] > 0) $crewLiputan = $byRole['liputan'];
                if ($byRole['konten'] > 0) $crewKonten = $byRole['konten'];
            }

            // Print costs & composition
            $pkgModel = $packages->get(strtolower(trim((string) $b->package_name)));
            $comp = $pkgModel && is_array($pkgModel->print_composition) ? $pkgModel->print_composition : null;
            $bMonthPrices = $bDate
                ? self::getPrintPricesForPeriod($userId, $unit, $bDate->format('Y-m'))
                : $printPrices;
            $compCalc = self::computePrintCostsFromComposition($comp, $bMonthPrices);

            $cetak4r = (float) ($b->cost_cetak_4r ?? 0);
            if ($cetak4r <= 0 && $compCalc['cetak_4r'] > 0) {
                $cetak4r = $compCalc['cetak_4r'];
            }
            $cetakJumbo = (float) ($b->cost_cetak_jumbo ?? 0);
            if ($cetakJumbo <= 0 && $compCalc['cetak_jumbo'] > 0) {
                $cetakJumbo = $compCalc['cetak_jumbo'];
            }

            $packaging = (float) ($b->cost_packaging ?? 0);
            $album = (float) ($b->cost_album ?? 0);
            $salesFee = (float) ($b->sales_fee ?? 0);
            $discount = (float) ($b->discount ?? 0);

            $rowHpp = $crewFoto + $cetak4r + $packaging + $album + $cetakJumbo
                + $crewCinema + $crewLiputan + $crewKonten + $salesFee + $discount;

            // Tagihan cetak & frame accumulator
            if ($comp) {
                $printQtyTotals['wedding_book'] += $compCalc['qty_wedding_book'];
                $printQtyTotals['4r'] += $compCalc['qty_4r'];
                $printQtyTotals['10r'] += $compCalc['qty_10r'];
                $printQtyTotals['12r_jumbo'] += $compCalc['qty_12r_jumbo'];
                $printQtyTotals['16r'] += $compCalc['qty_16r'];
                $printQtyTotals['20r'] += $compCalc['qty_20r'];
                $autoTagihanCetak += $compCalc['cetak_only_bill'];
                $autoTagihanFrame += $compCalc['frame_only_bill'];
            } else {
                // Fallback when no composition is set: cetak_4r goes to cetak bill; jumbo splits if needed
                $autoTagihanCetak += $cetak4r;
                $autoTagihanFrame += $cetakJumbo;
            }

            $labaCinema = (float) ($b->laba_cinema ?? 0);
            $labaLiputan = (float) ($b->laba_liputan ?? 0);
            $labaKonten = (float) ($b->laba_konten ?? 0);

            $totOmzet += $bPrice;
            $totExtras += $bExtras;
            $totCrewFoto += $crewFoto;
            $totCetak4r += $cetak4r;
            $totPackaging += $packaging;
            $totAlbum += $album;
            $totCetakJumbo += $cetakJumbo;
            $totCrewCinema += $crewCinema;
            $totLabaCinema += $labaCinema;
            $totCrewLiputan += $crewLiputan;
            $totLabaLiputan += $labaLiputan;
            $totCrewKonten += $crewKonten;
            $totLabaKonten += $labaKonten;
            $totSalesFee += $salesFee;
            $totDiscount += $discount;
            $totHpp += $rowHpp;

            $bookingRows[] = [
                'no' => $no++,
                'uuid' => $b->uuid,
                'tanggal' => $bDate ? $bDate->format('d/m/Y') : '-',
                'client_name' => $b->client_name ?: '-',
                'business_unit' => $b->business_unit ?: 'Penapict',
                'package_name' => $b->package_name ?: '-',
                'addon_package' => $b->addon_package ?: '',
                'address' => $b->event_address ?: ($b->client_address ?: '-'),
                'phone' => $b->client_wa_number ?: '-',
                'marketing' => $b->marketing_name ?: '-',
                'package_price' => $bPrice,
                'extras' => $bExtras,
                'bulan' => $bMonthName,
                'crew_foto' => $crewFoto,
                'cetak_4r' => $cetak4r,
                'packaging' => $packaging,
                'album' => $album,
                'cetak_jumbo' => $cetakJumbo,
                'crew_cinema' => $crewCinema,
                'laba_cinema' => $labaCinema,
                'crew_liputan' => $crewLiputan,
                'laba_liputan' => $labaLiputan,
                'crew_konten' => $crewKonten,
                'laba_konten' => $labaKonten,
                'sales_fee' => $salesFee,
                'discount' => $discount,
                'total_hpp' => $rowHpp,
                'pendapatan' => $bPrice - $rowHpp,
                'validasi_jumlah' => $bPrice,
                'print_4r_item' => $b->print_4r_item ?: ($comp['item_4r_label'] ?? ''),
                'print_jumbo_item' => $b->print_jumbo_item ?: ($comp['item_jumbo_label'] ?? ''),
            ];

            if ($bExtras > 0) {
                $detail = is_array($b->extras_detail) ? $b->extras_detail : [];
                $jenis = $detail['jenis'] ?? 'Extras';
                $ket = $detail['keterangan'] ?? '';
                if (!$ket && isset($detail['cetak']) || isset($detail['drive']) || isset($detail['transport'])) {
                    $parts = [];
                    if (!empty($detail['cetak'])) $parts[] = 'Cetak: Rp ' . number_format((float) $detail['cetak'], 0, ',', '.');
                    if (!empty($detail['drive'])) $parts[] = 'Drive: Rp ' . number_format((float) $detail['drive'], 0, ',', '.');
                    if (!empty($detail['transport'])) $parts[] = 'Transport: Rp ' . number_format((float) $detail['transport'], 0, ',', '.');
                    $ket = implode(', ', $parts);
                }
                $extrasRows[] = [
                    'client_name' => $b->client_name,
                    'tanggal' => $bDate ? $bDate->format('d/m/Y') : '-',
                    'jenis' => $jenis,
                    'nominal' => $bExtras,
                    'keterangan' => $ket,
                ];
            }
        }

        // Fixed / Operational Costs (Biaya Tetap):
        // 1. Gaji Studio & Sosmed (HRIS Payroll + Master Salary when HRIS Payroll is empty)
        $payrollQuery = HrisPayroll::where('user_id', $userId)->whereIn('status', ['paid', 'published']);
        if ($startDate && $endDate) {
            try {
                $payrollQuery->whereBetween('period_month', [
                    Carbon::parse($startDate, 'Asia/Jakarta')->format('Y-m'),
                    Carbon::parse($endDate, 'Asia/Jakarta')->format('Y-m'),
                ]);
            } catch (\Throwable $e) {
            }
        }
        $hrisPayrollTotal = (float) $payrollQuery->sum('net_salary');
        $masterSalariesTotal = (float) FinancialMasterSalary::where('user_id', $userId)->sum('total');
        $gajiTetap = $hrisPayrollTotal > 0 ? $hrisPayrollTotal : $masterSalariesTotal;

        // 2. Operasional Bulanan (paid by Owner, neutralized in Setoran)
        $operasionalBulanan = (float) FinancialMonthlyOperation::where('user_id', $userId)->sum('total');

        // 3. Operasional Lainnya (FinancialExpense)
        $operasionalLainnya = (float) $expenses->sum('amount');

        $totalBiayaTetap = $gajiTetap + $operasionalBulanan + $operasionalLainnya;
        $marginKotor = $totOmzet - $totHpp;
        $totalPengeluaran = $totHpp + $totalBiayaTetap;
        $labaBersih = $marginKotor - $totalBiayaTetap; // exact: Omzet - (HPP + Biaya Tetap)
        $marginPercent = $totOmzet > 0 ? round(($labaBersih / $totOmzet) * 100, 2) : 0.0;

        // Monthly Settlement (Saldo Awal, Saldo Cetak & Frame, Kasbon Owner, Koreksi, Pembagian Laba)
        $settlementUnit = $unit === 'all' ? 'Penapict' : $unit;
        $settlement = MonthlySettlement::where('user_id', $userId)
            ->where('business_unit', $settlementUnit)
            ->where('period_month', $periodMonth)
            ->first();

        $saldoAwal = $settlement ? (float) $settlement->saldo_awal : 0.0;
        $saldoCetakFrame = $settlement ? (float) $settlement->saldo_cetak_frame : 0.0;
        $kasbonOwner = $settlement ? (float) $settlement->kasbon_owner : 0.0;

        $tagihanCetak = ($settlement && $settlement->koreksi_cetak !== null)
            ? (float) $settlement->koreksi_cetak
            : $autoTagihanCetak;
        $tagihanFrame = ($settlement && $settlement->koreksi_frame !== null)
            ? (float) $settlement->koreksi_frame
            : $autoTagihanFrame;
        $sisaSaldoCetakFrame = $saldoCetakFrame - $tagihanCetak - $tagihanFrame;

        // Album magnetik in setoran excludes Wedding Book (395.000/pcs)
        $weddingBookCost = $printQtyTotals['wedding_book'] * (float) ($printPrices['price_wedding_book'] ?? 395000);
        $albumMagnetikSetoran = ($settlement && $settlement->album_magnetik_setoran !== null)
            ? (float) $settlement->album_magnetik_setoran
            : max(0.0, $totAlbum - $weddingBookCost);

        // Rumus Setoran Fix PENAPLUS:
        // Saldo Awal + Laba Bersih + Packaging + Album Magnetik + Extras + Operasional Bulanan (penetral) - Kasbon Owner
        $jumlahSetoranFix = $saldoAwal
            + $labaBersih
            + $totPackaging
            + $albumMagnetikSetoran
            + $totExtras
            + $operasionalBulanan
            - $kasbonOwner;
        $setoranPlusSisaSaldo = $jumlahSetoranFix + $sisaSaldoCetakFrame;

        // Profit sharing (Pembagian Laba)
        $rules = ($settlement && !empty($settlement->profit_share_rules))
            ? $settlement->profit_share_rules
            : self::defaultProfitShareRules($settlementUnit);

        $profitShares = [];
        $totalBagiHasil = 0.0;
        foreach ($rules as $rule) {
            $pct = (float) ($rule['percent'] ?? 0);
            $amt = round($labaBersih * ($pct / 100));
            $totalBagiHasil += $amt;
            $profitShares[] = [
                'name' => $rule['name'] ?? 'Bagi Hasil',
                'recipient' => $rule['recipient'] ?? '-',
                'percent' => $pct,
                'amount' => $amt,
            ];
        }
        $labaSetelahBagiHasil = $labaBersih - $totalBagiHasil;

        return [
            'business_unit' => $unit,
            'period_month' => $periodMonth,
            'client_count' => count($bookingRows),
            'omzet' => $totOmzet,
            'extras' => $totExtras,
            'hpp' => [
                'crew_foto' => $totCrewFoto,
                'cetak_4r' => $totCetak4r,
                'packaging' => $totPackaging,
                'album' => $totAlbum,
                'cetak_jumbo' => $totCetakJumbo,
                'crew_cinema' => $totCrewCinema,
                'laba_cinema' => $totLabaCinema,
                'crew_liputan' => $totCrewLiputan,
                'laba_liputan' => $totLabaLiputan,
                'crew_konten' => $totCrewKonten,
                'laba_konten' => $totLabaKonten,
                'sales_fee' => $totSalesFee,
                'discount' => $totDiscount,
                'total' => $totHpp,
            ],
            'margin_kotor' => $marginKotor,
            'biaya_tetap' => [
                'gaji_tetap' => $gajiTetap,
                'operasional_bulanan' => $operasionalBulanan,
                'operasional_lainnya' => $operasionalLainnya,
                'total' => $totalBiayaTetap,
            ],
            'total_pengeluaran' => $totalPengeluaran,
            'laba_bersih' => $labaBersih,
            'margin_percent' => $marginPercent,
            'setoran' => [
                'saldo_awal' => $saldoAwal,
                'laba_bersih' => $labaBersih,
                'packaging' => $totPackaging,
                'album_magnetik' => $albumMagnetikSetoran,
                'extras' => $totExtras,
                'operasional_bulanan' => $operasionalBulanan,
                'kasbon_owner' => $kasbonOwner,
                'jumlah_setoran_fix' => $jumlahSetoranFix,
                'saldo_cetak_frame' => $saldoCetakFrame,
                'tagihan_cetak' => $tagihanCetak,
                'tagihan_frame' => $tagihanFrame,
                'sisa_saldo_cetak_frame' => $sisaSaldoCetakFrame,
                'setoran_plus_sisa_saldo' => $setoranPlusSisaSaldo,
                'koreksi_cetak' => $settlement?->koreksi_cetak,
                'koreksi_frame' => $settlement?->koreksi_frame,
                'notes' => $settlement?->notes,
            ],
            'print_qty_totals' => $printQtyTotals,
            'profit_sharing' => [
                'rules' => $profitShares,
                'total_bagi_hasil' => $totalBagiHasil,
                'laba_bersih_akhir' => $labaSetelahBagiHasil,
            ],
            'bookings' => $bookingRows,
            'extras_rows' => $extrasRows,
            'crew_assignments' => $crewAssignmentRows,
        ];
    }
}
