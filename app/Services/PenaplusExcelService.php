<?php

namespace App\Services;

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class PenaplusExcelService
{
    public static function buildSpreadsheet(array $summary): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('PENAPICT App')
            ->setTitle('Laporan Keuangan PENAPLUS - ' . ($summary['period_month'] ?? ''));

        $unitLabel = ($summary['business_unit'] ?? 'all') === 'all' ? 'SEMUA UNIT' : strtoupper((string) $summary['business_unit']);
        $periodLabel = (string) ($summary['period_month'] ?? '');

        // Sheet 1: Ringkasan & Setoran
        $s1 = $spreadsheet->getActiveSheet();
        $s1->setTitle('Ringkasan & Setoran');
        self::writeRingkasanSheet($s1, $summary, $unitLabel, $periodLabel);

        // Sheet 2: Laporan (exact Laporan Penapict columns)
        $s2 = $spreadsheet->createSheet();
        $s2->setTitle('Laporan');
        self::writeLaporanSheet($s2, $summary, $unitLabel, $periodLabel);

        // Sheet 3: HPP (exact HPP Penapict columns)
        $s3 = $spreadsheet->createSheet();
        $s3->setTitle('HPP');
        self::writeHppSheet($s3, $summary, $unitLabel, $periodLabel);

        // Sheet 4: Penugasan Kru
        $s4 = $spreadsheet->createSheet();
        $s4->setTitle('Penugasan Kru');
        self::writeCrewSheet($s4, $summary);

        // Sheet 5: Extras
        $s5 = $spreadsheet->createSheet();
        $s5->setTitle('Extras');
        self::writeExtrasSheet($s5, $summary);

        // Sheet 6: Tagihan Cetak & Frame
        $s6 = $spreadsheet->createSheet();
        $s6->setTitle('Tagihan Cetak & Frame');
        self::writePrintBillingSheet($s6, $summary);

        // Sheet 7: Pembagian Laba
        $s7 = $spreadsheet->createSheet();
        $s7->setTitle('Pembagian Laba');
        self::writeProfitSharingSheet($s7, $summary);

        $spreadsheet->setActiveSheetIndex(0);
        return $spreadsheet;
    }

    public static function toXlsxResponse(array $summary, string $filename)
    {
        $spreadsheet = self::buildSpreadsheet($summary);
        $writer = new Xlsx($spreadsheet);

        return response()->streamDownload(function () use ($writer) {
            $writer->save('php://output');
        }, $filename, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0, no-cache, must-revalidate, proxy-revalidate',
        ]);
    }

    private static function styleHeaderRow($sheet, string $range): void
    {
        $sheet->getStyle($range)->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF'], 'size' => 10],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '1E3A8A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER, 'vertical' => Alignment::VERTICAL_CENTER],
            'borders' => ['allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'CBD5E1']]],
        ]);
    }

    private static function writeRingkasanSheet($s, array $summary, string $unitLabel, string $periodLabel): void
    {
        $s->setCellValue('A1', "RINGKASAN LABA RUGI & SETORAN ({$unitLabel}) - {$periodLabel}");
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(13);

        $rows = [
            ['A. PENDAPATAN', '', ''],
            ['Jumlah Klien', $summary['client_count'], ''],
            ['Total Omzet (Harga Paket)', $summary['omzet'], 'Tidak termasuk Extras'],
            ['', '', ''],
            ['B. BIAYA LANGSUNG (HPP PER KLIEN)', '', ''],
            ['Crew Foto', $summary['hpp']['crew_foto'], ''],
            ['Cetak 4R', $summary['hpp']['cetak_4r'], ''],
            ['Packaging', $summary['hpp']['packaging'], 'Dibelanjakan Owner (dikembalikan lewat setoran)'],
            ['Album', $summary['hpp']['album'], 'Album magnetik dikembalikan lewat setoran; Wedding Book tidak'],
            ['Cetak Jumbo & Frame', $summary['hpp']['cetak_jumbo'], ''],
            ['Crew Cinema', $summary['hpp']['crew_cinema'], ''],
            ['Crew Liputan', $summary['hpp']['crew_liputan'], ''],
            ['Crew Konten', $summary['hpp']['crew_konten'], ''],
            ['Sales Fee', $summary['hpp']['sales_fee'], ''],
            ['Diskon', $summary['hpp']['discount'], ''],
            ['Total Biaya Langsung (HPP)', $summary['hpp']['total'], ''],
            ['', '', ''],
            ['C. MARGIN KOTOR', $summary['margin_kotor'], 'Omzet - HPP'],
            ['', '', ''],
            ['D. BIAYA TETAP / OPERASIONAL', '', ''],
            ['Gaji Tetap (HRIS Payroll / Master)', $summary['biaya_tetap']['gaji_tetap'], ''],
            ['Operasional Bulanan', $summary['biaya_tetap']['operasional_bulanan'], 'Dibayar Owner (penetral di setoran)'],
            ['Operasional Lainnya', $summary['biaya_tetap']['operasional_lainnya'], ''],
            ['Total Biaya Tetap', $summary['biaya_tetap']['total'], ''],
            ['', '', ''],
            ['E. LABA BERSIH', $summary['laba_bersih'], 'Margin Kotor - Biaya Tetap'],
            ['Total Pengeluaran (HPP + Biaya Tetap)', $summary['total_pengeluaran'], ''],
            ['Margin (%)', $summary['margin_percent'] . '%', ''],
            ['', '', ''],
            ['F. SETORAN KE OWNER & SALDO CETAK', '', ''],
            ['Saldo Awal', $summary['setoran']['saldo_awal'], ''],
            ['+ Laba Bersih', $summary['setoran']['laba_bersih'], ''],
            ['+ Packaging', $summary['setoran']['packaging'], ''],
            ['+ Album Magnetik', $summary['setoran']['album_magnetik'], ''],
            ['+ Extras (Masuk Setoran, Bukan Omzet)', $summary['setoran']['extras'], ''],
            ['+ Operasional Bulanan (Penetral)', $summary['setoran']['operasional_bulanan'], ''],
            ['- Potongan Kasbon Owner', $summary['setoran']['kasbon_owner'], ''],
            ['Jumlah Setoran Fix', $summary['setoran']['jumlah_setoran_fix'], ''],
            ['Saldo Cetak & Frame dari Owner', $summary['setoran']['saldo_cetak_frame'], ''],
            ['- Tagihan Cetak', $summary['setoran']['tagihan_cetak'], ''],
            ['- Tagihan Frame', $summary['setoran']['tagihan_frame'], ''],
            ['Sisa Saldo Cetak & Frame', $summary['setoran']['sisa_saldo_cetak_frame'], ''],
            ['Setoran Fix + Sisa Saldo', $summary['setoran']['setoran_plus_sisa_saldo'], ''],
        ];

        $r = 3;
        foreach ($rows as $row) {
            $s->setCellValue("A{$r}", $row[0]);
            $s->setCellValue("B{$r}", $row[1]);
            $s->setCellValue("C{$r}", $row[2]);
            if (is_numeric($row[1])) {
                $s->getStyle("B{$r}")->getNumberFormat()->setFormatCode('#,##0');
            }
            if (in_array($row[0], ['Total Omzet (Harga Paket)', 'Total Biaya Langsung (HPP)', 'C. MARGIN KOTOR', 'Total Biaya Tetap', 'E. LABA BERSIH', 'Jumlah Setoran Fix', 'Setoran Fix + Sisa Saldo'], true)) {
                $s->getStyle("A{$r}:B{$r}")->getFont()->setBold(true);
            }
            $r++;
        }

        $s->getColumnDimension('A')->setWidth(42);
        $s->getColumnDimension('B')->setWidth(20);
        $s->getColumnDimension('C')->setWidth(56);
    }

    private static function writeLaporanSheet($s, array $summary, string $unitLabel, string $periodLabel): void
    {
        $s->setCellValue('A1', "LAPORAN {$unitLabel} - {$periodLabel}");
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $headers = [
            'No', 'Tanggal', 'Klien', 'Unit Usaha', 'Paket utama', 'Paket tambahan',
            'Alamat', 'No. HP', 'Marketing', 'Harga paket', 'Extras', 'Bulan',
            'PENGELUARAN (HPP)', 'PENDAPATAN', 'VALIDASI JUMLAH',
        ];
        $s->fromArray($headers, null, 'A3');
        self::styleHeaderRow($s, 'A3:O3');

        $r = 4;
        foreach ($summary['bookings'] as $b) {
            $s->fromArray([
                $b['no'],
                $b['tanggal'],
                $b['client_name'],
                $b['business_unit'],
                $b['package_name'],
                $b['addon_package'],
                $b['address'],
                $b['phone'],
                $b['marketing'],
                $b['package_price'],
                $b['extras'],
                $b['bulan'],
                $b['total_hpp'],
                $b['pendapatan'],
                $b['validasi_jumlah'],
            ], null, "A{$r}");
            foreach (['J', 'K', 'M', 'N', 'O'] as $col) {
                $s->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode('#,##0');
            }
            $r++;
        }

        // Total row
        $s->setCellValue("C{$r}", 'TOTAL (' . $summary['client_count'] . ' klien)');
        $s->setCellValue("J{$r}", $summary['omzet']);
        $s->setCellValue("K{$r}", $summary['extras']);
        $s->setCellValue("M{$r}", $summary['hpp']['total']);
        $s->setCellValue("N{$r}", $summary['margin_kotor']);
        $s->setCellValue("O{$r}", $summary['omzet']);
        $s->getStyle("A{$r}:O{$r}")->getFont()->setBold(true);
        foreach (['J', 'K', 'M', 'N', 'O'] as $col) {
            $s->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode('#,##0');
        }

        foreach (range('A', 'O') as $col) {
            $s->getColumnDimension($col)->setAutoSize(true);
        }
    }

    private static function writeHppSheet($s, array $summary, string $unitLabel, string $periodLabel): void
    {
        $s->setCellValue('A1', "HPP (BIAYA POKOK) PER KLIEN - {$unitLabel} - {$periodLabel}");
        $s->getStyle('A1')->getFont()->setBold(true)->setSize(12);

        $headers = [
            'No', 'Tanggal', 'Klien', 'Harga paket', 'Crew foto', 'Cetak 4R', 'Packaging', 'Album',
            'Cetak jumbo & frame', 'Crew cinema', 'Laba cinema', 'Crew liputan', 'Laba liputan',
            'Crew konten', 'Laba konten', 'Sales fee', 'Diskon', 'Total HPP', 'Bulan',
            'Item cetak 4R', 'Item jumbo & frame',
        ];
        $s->fromArray($headers, null, 'A3');
        self::styleHeaderRow($s, 'A3:U3');

        $r = 4;
        foreach ($summary['bookings'] as $b) {
            $s->fromArray([
                $b['no'],
                $b['tanggal'],
                $b['client_name'],
                $b['package_price'],
                $b['crew_foto'],
                $b['cetak_4r'],
                $b['packaging'],
                $b['album'],
                $b['cetak_jumbo'],
                $b['crew_cinema'],
                $b['laba_cinema'],
                $b['crew_liputan'],
                $b['laba_liputan'],
                $b['crew_konten'],
                $b['laba_konten'],
                $b['sales_fee'],
                $b['discount'],
                $b['total_hpp'],
                $b['bulan'],
                $b['print_4r_item'],
                $b['print_jumbo_item'],
            ], null, "A{$r}");
            foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R'] as $col) {
                $s->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode('#,##0');
            }
            $r++;
        }

        // Total row
        $s->setCellValue("C{$r}", 'TOTAL (' . $summary['client_count'] . ' klien)');
        $s->fromArray([
            $summary['omzet'],
            $summary['hpp']['crew_foto'],
            $summary['hpp']['cetak_4r'],
            $summary['hpp']['packaging'],
            $summary['hpp']['album'],
            $summary['hpp']['cetak_jumbo'],
            $summary['hpp']['crew_cinema'],
            $summary['hpp']['laba_cinema'],
            $summary['hpp']['crew_liputan'],
            $summary['hpp']['laba_liputan'],
            $summary['hpp']['crew_konten'],
            $summary['hpp']['laba_konten'],
            $summary['hpp']['sales_fee'],
            $summary['hpp']['discount'],
            $summary['hpp']['total'],
        ], null, "D{$r}");
        $s->getStyle("A{$r}:U{$r}")->getFont()->setBold(true);
        foreach (['D', 'E', 'F', 'G', 'H', 'I', 'J', 'K', 'L', 'M', 'N', 'O', 'P', 'Q', 'R'] as $col) {
            $s->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode('#,##0');
        }

        foreach (range('A', 'U') as $col) {
            $s->getColumnDimension($col)->setAutoSize(true);
        }
    }

    private static function writeCrewSheet($s, array $summary): void
    {
        $s->fromArray(['No', 'Klien', 'Tanggal', 'Paket', 'Kru', 'Peran', 'Tarif standar', 'Fee khusus', 'Fee'], null, 'A1');
        self::styleHeaderRow($s, 'A1:I1');
        $r = 2;
        $no = 1;
        foreach ($summary['crew_assignments'] as $row) {
            $s->fromArray([
                $no++,
                $row['client_name'],
                $row['event_date'],
                $row['package_name'],
                $row['crew_name'],
                $row['role'],
                $row['standard_fee'],
                $row['custom_fee'] ?? '',
                $row['effective_fee'],
            ], null, "A{$r}");
            $s->getStyle("G{$r}:I{$r}")->getNumberFormat()->setFormatCode('#,##0');
            $r++;
        }
        foreach (range('A', 'I') as $col) {
            $s->getColumnDimension($col)->setAutoSize(true);
        }
    }

    private static function writeExtrasSheet($s, array $summary): void
    {
        $s->fromArray(['No', 'Klien', 'Tanggal', 'Jenis', 'Nominal', 'Keterangan'], null, 'A1');
        self::styleHeaderRow($s, 'A1:F1');
        $r = 2;
        $no = 1;
        foreach ($summary['extras_rows'] as $row) {
            $s->fromArray([$no++, $row['client_name'], $row['tanggal'], $row['jenis'], $row['nominal'], $row['keterangan']], null, "A{$r}");
            $s->getStyle("E{$r}")->getNumberFormat()->setFormatCode('#,##0');
            $r++;
        }
        $s->setCellValue("D{$r}", 'TOTAL EXTRAS (Masuk Setoran)');
        $s->setCellValue("E{$r}", $summary['extras']);
        $s->getStyle("D{$r}:E{$r}")->getFont()->setBold(true);
        $s->getStyle("E{$r}")->getNumberFormat()->setFormatCode('#,##0');
        foreach (range('A', 'F') as $col) {
            $s->getColumnDimension($col)->setAutoSize(true);
        }
    }

    private static function writePrintBillingSheet($s, array $summary): void
    {
        $s->fromArray(['Komponen Cetak & Frame', 'Jumlah / Nilai'], null, 'A1');
        self::styleHeaderRow($s, 'A1:B1');
        $qty = $summary['print_qty_totals'];
        $set = $summary['setoran'];
        $rows = [
            ['Wedding Book (pcs)', $qty['wedding_book']],
            ['Cetak 4R (lembar)', $qty['4r']],
            ['Cetak 10R (pcs)', $qty['10r']],
            ['Cetak / Frame 12R Jumbo (pcs)', $qty['12r_jumbo']],
            ['Cetak / Frame 16R (pcs)', $qty['16r']],
            ['Cetak / Frame 20R (pcs)', $qty['20r']],
            ['Saldo Cetak & Frame dari Owner', $set['saldo_cetak_frame']],
            ['Tagihan Cetak', $set['tagihan_cetak']],
            ['Tagihan Frame', $set['tagihan_frame']],
            ['Sisa Saldo Cetak & Frame', $set['sisa_saldo_cetak_frame']],
        ];
        $r = 2;
        foreach ($rows as $row) {
            $s->fromArray($row, null, "A{$r}");
            $s->getStyle("B{$r}")->getNumberFormat()->setFormatCode('#,##0');
            $r++;
        }
        $s->getColumnDimension('A')->setWidth(36);
        $s->getColumnDimension('B')->setWidth(22);
    }

    private static function writeProfitSharingSheet($s, array $summary): void
    {
        $s->fromArray(['Nama Pembagian', 'Penerima', 'Persentase (%)', 'Nominal (Rp)'], null, 'A1');
        self::styleHeaderRow($s, 'A1:D1');
        $r = 2;
        foreach ($summary['profit_sharing']['rules'] as $rule) {
            $s->fromArray([$rule['name'], $rule['recipient'], $rule['percent'], $rule['amount']], null, "A{$r}");
            $s->getStyle("D{$r}")->getNumberFormat()->setFormatCode('#,##0');
            $r++;
        }
        $s->setCellValue("C{$r}", 'Total Pembagian');
        $s->setCellValue("D{$r}", $summary['profit_sharing']['total_bagi_hasil']);
        $s->getStyle("C{$r}:D{$r}")->getFont()->setBold(true);
        $s->getStyle("D{$r}")->getNumberFormat()->setFormatCode('#,##0');
        $r++;
        $s->setCellValue("C{$r}", 'Laba Bersih Akhir');
        $s->setCellValue("D{$r}", $summary['profit_sharing']['laba_bersih_akhir']);
        $s->getStyle("C{$r}:D{$r}")->getFont()->setBold(true);
        $s->getStyle("D{$r}")->getNumberFormat()->setFormatCode('#,##0');
        foreach (range('A', 'D') as $col) {
            $s->getColumnDimension($col)->setAutoSize(true);
        }
    }
}
