<?php

namespace App\Exports;

use App\Models\FinancialStatement;
use App\Models\FsSection;
use App\Models\FsRatio;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * FinancialStatementExport
 *
 * Pure PhpSpreadsheet builder — no maatwebsite/excel dependency.
 * Mirrors the pattern used by FinancialResultsExporter.
 *
 * Call from controller:
 *   return FinancialStatementExport::download($statement, $filename);
 */
class FinancialStatementExport
{
    // ── Colour palette (ARGB) ─────────────────────────────────────────────
    private const NAVY  = 'FF0B1120';
    private const BLUE  = 'FF3B82F6';
    private const WHITE = 'FFFFFFFF';
    private const GRAY  = 'FF1E293B';
    private const GREEN = 'FF22C55E';
    private const RED   = 'FFEF4444';
    private const CYAN  = 'FF22D3EE';
    private const DARK  = 'FF0F1A2E';
    private const DIMTX = 'FFE2E8F0';
    private const NAVY2 = 'FF1E3A5F';

    // ── Public entry point ────────────────────────────────────────────────
    /**
     * Build the workbook and stream it as a download response.
     * Replace Excel::download(...) in the controller with this call.
     */
    public static function download(
        FinancialStatement $statement,
        string $filename
    ): \Symfony\Component\HttpFoundation\StreamedResponse {
        $bytes = (new self())->buildBytes($statement);

        return response()->streamDownload(function () use ($bytes) {
            echo $bytes;
        }, $filename, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="' . addslashes($filename) . '"',
        ]);
    }

    // ── Build workbook, return raw XLSX bytes ─────────────────────────────
    private function buildBytes(FinancialStatement $statement): string
    {
        // Load all sections + line items in one query
        $sections = FsSection::where('financial_statement_id', $statement->id)
            ->with('lineItems')
            ->orderBy('statement_type')
            ->orderBy('sort_order')
            ->get();

        $totals  = $this->computeTotals($sections);
        $grouped = $sections->groupBy('statement_type');

        // Company & period labels
        $company  = \App\Models\Company::find($statement->company_id);
        $compName = $company?->name ?? '';
        $currency = $statement->currency ?? $company?->currency ?? 'EGP';
        $from     = optional($statement->period_from)->format('M Y') ?? '';
        $to       = optional($statement->period_to)->format('M Y')   ?? '';
        $period   = $from . ($to && $to !== $from ? ' — ' . $to : '');

        // ── Build workbook ────────────────────────────────────────────────
        $spreadsheet = new Spreadsheet();

        // Sheet 1 — Income Statement
        $sh1 = $spreadsheet->getActiveSheet();
        $sh1->setTitle('Income Statement');
        $this->buildSheet($sh1, 'Income Statement', $compName, $period, $currency,
            $grouped->get('income', collect()), $totals);

        // Sheet 2 — Balance Sheet
        $sh2 = $spreadsheet->createSheet();
        $sh2->setTitle('Balance Sheet');
        $this->buildSheet($sh2, 'Balance Sheet', $compName, $period, $currency,
            $grouped->get('balance_sheet', collect()), $totals, isBalance: true);

        // Sheet 3 — Cash Flow
        $sh3 = $spreadsheet->createSheet();
        $sh3->setTitle('Cash Flow');
        $this->buildSheet($sh3, 'Cash Flow Statement', $compName, $period, $currency,
            $grouped->get('cashflow', collect()), $totals);

        // Sheet 4 — Ratio Analysis (only when ratios exist)
        $ratios = FsRatio::where('financial_statement_id', $statement->id)
            ->orderBy('ratio_group')
            ->orderBy('id')
            ->get();

        if ($ratios->isNotEmpty()) {
            $sh4 = $spreadsheet->createSheet();
            $sh4->setTitle('Ratio Analysis');
            $this->buildRatioSheet($sh4, $compName, $period, $ratios);
        }

        $spreadsheet->setActiveSheetIndex(0);

        // Capture XLSX output
        $writer = new Xlsx($spreadsheet);
        ob_start();
        $writer->save('php://output');
        return ob_get_clean();
    }

    // ── Build one financial statement sheet ───────────────────────────────
    private function buildSheet(
        $sheet,
        string $title,
        string $compName,
        string $period,
        string $currency,
        $sections,
        array  $totals,
        bool   $isBalance = false
    ): void {
        $sheet->getColumnDimension('A')->setWidth(42);
        $sheet->getColumnDimension('B')->setWidth(22);

        $row = 1;

        // Title row
        $sheet->setCellValue("A{$row}", $title);
        $this->applyStyle($sheet, "A{$row}", self::WHITE, self::NAVY, bold: true, size: 14);
        $sheet->mergeCells("A{$row}:B{$row}");
        $row++;

        // Company name
        $sheet->setCellValue("A{$row}", $compName);
        $this->applyStyle($sheet, "A{$row}", self::CYAN, self::NAVY, bold: true, size: 11);
        $sheet->mergeCells("A{$row}:B{$row}");
        $row++;

        // Period + currency
        $sheet->setCellValue("A{$row}", $period . ($currency ? '  |  ' . $currency : ''));
        $this->applyStyle($sheet, "A{$row}", 'FFCBD5E1', self::NAVY, size: 10);
        $sheet->mergeCells("A{$row}:B{$row}");
        $row++;

        // Spacer
        $sheet->getRowDimension($row)->setRowHeight(5);
        $row++;

        // Column headers
        $sheet->setCellValue("A{$row}", 'Line Item');
        $sheet->setCellValue("B{$row}", 'Amount (' . $currency . ')');
        $this->applyStyle($sheet, "A{$row}", self::WHITE, self::BLUE, bold: true);
        $this->applyStyle($sheet, "B{$row}", self::WHITE, self::BLUE, bold: true, align: 'right');
        $row++;

        if ($sections->isEmpty()) {
            $sheet->setCellValue("A{$row}", 'No data entered yet.');
            $sheet->getStyle("A{$row}")->getFont()->setItalic(true)->getColor()->setARGB('FF94A3B8');
            return;
        }

        foreach ($sections as $sec) {
            $isComputed = (bool) $sec->is_computed;
            $secTotal   = $totals[$sec->section_key] ?? 0;

            if ($isComputed) {
                // ── Computed / grand-total row ────────────────────────
                $sheet->setCellValue("A{$row}", $sec->display_name);
                $sheet->setCellValue("B{$row}", round($secTotal));
                $this->applyStyle($sheet, "A{$row}", self::WHITE, self::NAVY, bold: true, size: 11);
                $this->applyStyle($sheet, "B{$row}",
                    $secTotal >= 0 ? self::GREEN : self::RED,
                    self::NAVY, bold: true, align: 'right', numFmt: '#,##0');
                $row++;

                // Spacer after total
                $sheet->getRowDimension($row)->setRowHeight(5);
                $row++;
            } else {
                // ── Section header ────────────────────────────────────
                $sheet->setCellValue("A{$row}", strtoupper($sec->display_name));
                $sheet->mergeCells("A{$row}:B{$row}");
                $this->applyStyle($sheet, "A{$row}", self::CYAN, self::GRAY, bold: true, size: 10);
                $row++;

                // ── Line items ────────────────────────────────────────
                $items = $sec->lineItems->sortBy('sort_order');

                if ($items->isEmpty()) {
                    $sheet->setCellValue("A{$row}", '    (no entries)');
                    $this->applyStyle($sheet, "A{$row}", 'FF64748B', self::DARK, size: 10);
                    $sheet->setCellValue("B{$row}", 0);
                    $this->applyStyle($sheet, "B{$row}", 'FF64748B', self::DARK,
                        align: 'right', numFmt: '#,##0');
                    $row++;
                } else {
                    foreach ($items as $li) {
                        $sheet->setCellValue("A{$row}", '    ' . $li->label);
                        $sheet->setCellValue("B{$row}", round((float) $li->amount));
                        $this->applyStyle($sheet, "A{$row}", self::DIMTX, self::DARK, size: 10);
                        $this->applyStyle($sheet, "B{$row}", self::DIMTX, self::DARK,
                            align: 'right', numFmt: '#,##0', size: 10);
                        $row++;
                    }
                }

                // Section subtotal line
                $sheet->setCellValue("A{$row}", '  Total — ' . $sec->display_name);
                $sheet->setCellValue("B{$row}", round($secTotal));
                $this->applyStyle($sheet, "A{$row}", self::WHITE, self::NAVY2, bold: true, size: 10);
                $this->applyStyle($sheet, "B{$row}",
                    $secTotal >= 0 ? self::GREEN : self::RED,
                    self::NAVY2, bold: true, align: 'right', numFmt: '#,##0');
                $row++;

                // Spacer
                $sheet->getRowDimension($row)->setRowHeight(4);
                $row++;
            }
        }

        // ── Balance check (balance sheet only) ───────────────────────────
        if ($isBalance
            && isset($totals['total_assets'], $totals['total_liabilities_equity'])
        ) {
            $diff     = $totals['total_assets'] - $totals['total_liabilities_equity'];
            $balanced = abs($diff) < 1;
            $color    = $balanced ? self::GREEN : self::RED;

            $sheet->getRowDimension($row)->setRowHeight(5);
            $row++;

            $msg = $balanced
                ? '✓  Balance Sheet Balances'
                : '✗  Does NOT Balance — difference:';
            $sheet->setCellValue("A{$row}", $msg);
            $sheet->setCellValue("B{$row}", round(abs($diff)));
            $this->applyStyle($sheet, "A{$row}", $color, self::NAVY, bold: true);
            $this->applyStyle($sheet, "B{$row}", $color, self::NAVY,
                bold: true, align: 'right', numFmt: '#,##0');
        }
    }

    // ── Build Ratio Analysis sheet ────────────────────────────────────────
    private function buildRatioSheet($sheet, string $compName, string $period, $ratios): void
    {
        $sheet->getColumnDimension('A')->setWidth(38);
        $sheet->getColumnDimension('B')->setWidth(16);

        $row = 1;

        $sheet->setCellValue("A{$row}", 'Ratio Analysis');
        $this->applyStyle($sheet, "A{$row}", self::WHITE, self::NAVY, bold: true, size: 14);
        $sheet->mergeCells("A{$row}:B{$row}");
        $row++;

        $sheet->setCellValue("A{$row}", $compName . '  |  ' . $period);
        $this->applyStyle($sheet, "A{$row}", self::CYAN, self::NAVY, size: 10);
        $sheet->mergeCells("A{$row}:B{$row}");
        $row++;

        $sheet->getRowDimension($row)->setRowHeight(5);
        $row++;

        $sheet->setCellValue("A{$row}", 'Ratio');
        $sheet->setCellValue("B{$row}", 'Value');
        $this->applyStyle($sheet, "A{$row}", self::WHITE, self::BLUE, bold: true);
        $this->applyStyle($sheet, "B{$row}", self::WHITE, self::BLUE, bold: true, align: 'right');
        $row++;

        $currentGroup = null;

        foreach ($ratios as $r) {
            if ($r->ratio_group !== $currentGroup) {
                $currentGroup = $r->ratio_group;
                $sheet->getRowDimension($row)->setRowHeight(4);
                $row++;
                $sheet->setCellValue("A{$row}", strtoupper((string) $currentGroup));
                $sheet->mergeCells("A{$row}:B{$row}");
                $this->applyStyle($sheet, "A{$row}", self::CYAN, self::GRAY, bold: true, size: 10);
                $row++;
            }

            $val = $r->ratio_value !== null ? round((float) $r->ratio_value, 2) : null;
            $sheet->setCellValue("A{$row}", '  ' . $r->ratio_label);
            $sheet->setCellValue("B{$row}", $val ?? '—');
            $this->applyStyle($sheet, "A{$row}", self::DIMTX, self::DARK, size: 10);
            $this->applyStyle($sheet, "B{$row}",
                $val !== null ? self::DIMTX : 'FF64748B',
                self::DARK, align: 'right',
                numFmt: $val !== null ? '0.00' : '@');
            $row++;
        }
    }

    // ── Replicate controller's buildTotals (computed row propagation) ─────
    private function computeTotals($sections): array
    {
        $totals = [];

        // Pass 1 — non-computed: sum line items
        foreach ($sections as $sec) {
            if (!$sec->is_computed) {
                $totals[$sec->section_key] = $sec->lineItems->sum('amount');
            }
        }

        // Passes 2-11 — computed rows (up to 10 dependency levels)
        for ($pass = 0; $pass < 10; $pass++) {
            foreach ($sections as $sec) {
                if (!$sec->is_computed || !$sec->computed_from) {
                    continue;
                }

                $formula = $sec->computed_from;
                if (is_string($formula)) {
                    $formula = json_decode($formula, true) ?? [];
                }
                if (!is_array($formula) || empty($formula)) {
                    continue;
                }

                $result = 0.0;
                $ok     = true;

                foreach ($formula as $part) {
                    $key  = $part['key']  ?? null;
                    $sign = $part['sign'] ?? 1;
                    if ($key === null || !array_key_exists($key, $totals)) {
                        $ok = false;
                        break;
                    }
                    $result += $totals[$key] * $sign;
                }

                if ($ok) {
                    $totals[$sec->section_key] = $result;
                }
            }
        }

        return $totals;
    }

    // ── Cell styling helper ───────────────────────────────────────────────
    private function applyStyle(
        $sheet,
        string  $ref,
        string  $fontColor,
        string  $bgColor,
        bool    $bold    = false,
        int     $size    = 10,
        string  $align   = 'left',
        ?string $numFmt  = null
    ): void {
        $s = $sheet->getStyle($ref);

        $s->getFont()
          ->setBold($bold)
          ->setSize($size)
          ->getColor()->setARGB($fontColor);

        $s->getFill()
          ->setFillType(Fill::FILL_SOLID)
          ->getStartColor()->setARGB($bgColor);

        $s->getAlignment()
          ->setHorizontal($align === 'right'
              ? Alignment::HORIZONTAL_RIGHT
              : Alignment::HORIZONTAL_LEFT)
          ->setVertical(Alignment::VERTICAL_CENTER);

        if ($numFmt !== null) {
            $s->getNumberFormat()->setFormatCode($numFmt);
        }
    }
}