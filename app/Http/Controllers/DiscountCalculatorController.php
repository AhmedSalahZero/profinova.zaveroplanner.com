<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Services\LoanEngine;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Fill;

/**
 * DiscountCalculatorController
 *
 * Standalone tool (no company/study scope).
 * Mirrors the Direct Factoring engine logic but for a SINGLE invoice.
 *
 * Core formula (same as DirectFactoringController):
 *   net_disbursement = face_value / (1 + client_rate × tenor_days / 360)
 *   discount_fee     = face_value − net_disbursement
 *   deferred_rev_monthly = discount_fee / term_months
 *
 * Bank bridge (optional):
 *   bank_principal = net_disbursement × loans_pct%
 *   bank_rate      = cbe_rate + bank_margin
 *   → LoanEngine::generate([...]) variable schedule
 *
 * Overdraft:
 *   monthly_interest = bank_principal × bank_rate × days_in_month / 360
 *
 * Returns JSON with:
 *   invoice  – client side summary
 *   schedule – deferred revenue amortisation table (month by month)
 *   bank     – bridge amortisation schedule (LoanEngine output) or overdraft summary
 */
class DiscountCalculatorController extends Controller
{
    // ══════════════════════════════════════════════════════════════════════════
    //  INDEX
    // ══════════════════════════════════════════════════════════════════════════

    public function index()
    {
        return Inertia::render('Tools/DiscountCalculator');
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  CALCULATE  (POST /discount-calculator/calculate)
    //
    //  Expected input fields:
    //    face_value        numeric  (e.g. 1 000 000)
    //    tenor_days        int      (e.g. 90)
    //    cbe_rate          numeric  (e.g. 27.25  — percent)
    //    spread_rate       numeric  (e.g. 3       — percent, added to CBE)
    //    disbursement_date string   (e.g. "2025-01-01")
    //    funding_mode      string   "bridge" | "overdraft" | "self"
    //    loans_pct         numeric  (e.g. 80 — percent of net disb funded by bank)
    //    bank_margin       numeric  (e.g. 2  — percent, added to CBE for bank rate)
    // ══════════════════════════════════════════════════════════════════════════

    public function calculate(Request $request)
    {
        $request->validate([
            'face_value'        => 'required|numeric|min:1',
            'tenor_days'        => 'required|integer|min:1|max:3650',
            'cbe_rate'          => 'required|numeric|min:0',
            'spread_rate'       => 'required|numeric|min:0',
            'disbursement_date' => 'required|date',
            'funding_mode'      => 'required|in:bridge,overdraft,self',
            'loans_pct'         => 'nullable|numeric|min:0|max:100',
            'bank_margin'       => 'nullable|numeric|min:0',
        ]);

        $faceValue   = (float) $request->face_value;
        $tenorDays   = (int)   $request->tenor_days;
        $cbeRate     = (float) $request->cbe_rate   / 100;   // decimal
        $spreadRate  = (float) $request->spread_rate / 100;  // decimal
        $clientRate  = $cbeRate + $spreadRate;
        $disbDate    = \Carbon\Carbon::parse($request->disbursement_date)->startOfMonth();
        $fundingMode = $request->funding_mode;
        $loansPct    = (float) ($request->loans_pct   ?? 80) / 100;
        $bankMargin  = (float) ($request->bank_margin  ?? 0)  / 100;
        $bankRate    = $cbeRate + $bankMargin;

        $termMonths  = max(1, (int) ceil($tenorDays / 30));

        // ── Client side ──────────────────────────────────────────────────────
        $netDisb      = $faceValue / (1 + $clientRate * $tenorDays / 360);
        $discountFee  = $faceValue - $netDisb;
        $monthlyAmort = $discountFee / $termMonths;

        // Effective annual rate (for display)
        $effectiveAnnual = ($discountFee / $netDisb) * (360 / $tenorDays) * 100;

        // ── Deferred Revenue amortisation schedule ────────────────────────────
        $deferredSchedule = [];
        $deferredBalance  = $discountFee;
        for ($i = 0; $i < $termMonths; $i++) {
            $monthDate       = $disbDate->copy()->addMonths($i);
            $recognised      = round($monthlyAmort, 2);
            $deferredBalance = round($deferredBalance - $recognised, 2);
            $deferredSchedule[] = [
                'period'          => $i + 1,
                'month'           => $monthDate->format('M Y'),
                'date'            => $monthDate->format('Y-m-01'),
                'days'            => $monthDate->daysInMonth,
                'recognised'      => $recognised,
                'deferred_balance'=> max(0, $deferredBalance),
            ];
        }

        // ── Bank funding ──────────────────────────────────────────────────────
        $bankPrincipal = round($netDisb * $loansPct, 2);
        $bankResult    = null;
        $overdraftSummary = [];

        if ($fundingMode === 'bridge' && $bankPrincipal > 0) {
            // Variable schedule via LoanEngine (same as DirectFactoring bridge)
            $bankParams = [
                'principal'            => $bankPrincipal,
                'annual_rate'          => $bankRate,
                'term_months'          => $termMonths,
                'disbursement_date'    => $disbDate->format('Y-m-d'),
                'payment_timing'       => 'end',
                'installment_interval' => 'monthly',
                'schedule_type'        => 'variable',
                'grace_months'         => 0,
                'step_pct'             => 0,
                'step_interval'        => 'annual',
                'corridor_changes'     => [
                    [
                        'date'          => $disbDate->format('Y-m-d'),
                        'corridor_rate' => $cbeRate,
                        'margin'        => $bankMargin,
                    ]
                ],
                'margin'               => $bankMargin,
            ];
            try {
                $bankResult = LoanEngine::generate($bankParams);
            } catch (\Throwable $e) {
                $bankResult = null;
            }

        } elseif ($fundingMode === 'overdraft' && $bankPrincipal > 0) {
            // Revolving: simple interest each month on full balance
            $totalInterest = 0;
            for ($i = 0; $i < $termMonths; $i++) {
                $monthDate   = $disbDate->copy()->addMonths($i);
                $daysInMonth = $monthDate->daysInMonth;
                $interest    = round($bankPrincipal * $bankRate * $daysInMonth / 360, 2);
                $totalInterest += $interest;
                $overdraftSummary[] = [
                    'period'   => $i + 1,
                    'month'    => $monthDate->format('M Y'),
                    'balance'  => $bankPrincipal,
                    'days'     => $daysInMonth,
                    'interest' => $interest,
                ];
            }
        }

        // ── Net Income (Spread) summary ───────────────────────────────────────
        // LoanEngine::buildSummary already sums interest correctly (handles both
        // interest_payment and interest fields). Use it directly.
        $totalBankInterest = 0;
        if ($fundingMode === 'bridge' && $bankResult) {
            $totalBankInterest = (float)($bankResult['summary']['total_interest'] ?? 0);
        } elseif ($fundingMode === 'overdraft') {
            foreach ($overdraftSummary as $row) {
                $totalBankInterest += $row['interest'];
            }
        }

        $netIncome = round($discountFee - $totalBankInterest, 2);

        return response()->json([
            'invoice' => [
                'face_value'        => round($faceValue,       2),
                'net_disbursement'  => round($netDisb,         2),
                'discount_fee'      => round($discountFee,     2),
                'monthly_amort'     => round($monthlyAmort,    2),
                'client_rate_pct'   => round($clientRate * 100, 4),
                'effective_annual'  => round($effectiveAnnual,  4),
                'cbe_rate_pct'      => round($cbeRate    * 100, 4),
                'spread_rate_pct'   => round($spreadRate * 100, 4),
                'tenor_days'        => $tenorDays,
                'term_months'       => $termMonths,
                'disbursement_date' => $disbDate->format('d M Y'),
                'maturity_date'     => $disbDate->copy()->addDays($tenorDays)->format('d M Y'),
            ],
            'deferred_schedule' => $deferredSchedule,
            'funding' => [
                'mode'              => $fundingMode,
                'loans_pct'         => $loansPct  * 100,
                'bank_principal'    => $bankPrincipal,
                'bank_rate_pct'     => round($bankRate * 100, 4),
                'bank_margin_pct'   => round($bankMargin * 100, 4),
                'total_bank_interest' => round($totalBankInterest, 2),
                'net_income'        => $netIncome,
                'bridge_schedule'   => $fundingMode === 'bridge'    ? ($bankResult['schedule'] ?? []) : [],
                'bridge_summary'    => $fundingMode === 'bridge'    ? ($bankResult['summary']  ?? []) : [],
                'overdraft_schedule'=> $fundingMode === 'overdraft' ? $overdraftSummary             : [],
            ],
        ]);
    }

    // ══════════════════════════════════════════════════════════════════════════
    //  EXPORT  (POST /discount-calculator/export)
    //  Same payload as /calculate — re-calculates and streams an XLSX
    // ══════════════════════════════════════════════════════════════════════════

    public function export(Request $request)
    {
        // Re-use calculate logic, get the array directly
        $calcResponse = $this->calculate($request);
        $data         = json_decode($calcResponse->getContent(), true);

        $invoice   = $data['invoice'];
        $deferred  = $data['deferred_schedule'];
        $funding   = $data['funding'];

        $NAVY    = '0B1120';
        $WHITE   = 'FFFFFF';
        $HDR_BG  = '1e3a5f';
        $HDR_GRN = '0f3a2a';
        $EVEN    = '0b1323';
        $ODD     = '0e1520';

        $spreadsheet = new Spreadsheet();
        $spreadsheet->removeSheetByIndex(0);

        // ── Sheet 1: Summary ─────────────────────────────────────────────────
        $ws = $spreadsheet->createSheet();
        $ws->setTitle('Invoice Summary');

        $ws->setCellValue('A1', 'ProFinova — Discount Calculator');
        $ws->setCellValue('A2', 'Generated: ' . now()->format('d M Y H:i'));
        $ws->getStyle('A1')->getFont()->setBold(true)->setSize(13)->getColor()->setRGB($WHITE);
        $ws->getStyle('A2')->getFont()->setSize(9)->getColor()->setRGB('94a3b8');
        $ws->getStyle('A1:D2')->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $NAVY]],
        ]);

        $summaryData = [
            ['Label', 'Value'],
            ['Face Value',          number_format($invoice['face_value'],       2)],
            ['Net Disbursement',    number_format($invoice['net_disbursement'],  2)],
            ['Discount Fee',        number_format($invoice['discount_fee'],      2)],
            ['Monthly Amortisation',number_format($invoice['monthly_amort'],     2)],
            ['Client Rate %',       number_format($invoice['client_rate_pct'],   4) . '%'],
            ['Effective Annual %',  number_format($invoice['effective_annual'],   4) . '%'],
            ['CBE Rate %',          number_format($invoice['cbe_rate_pct'],       4) . '%'],
            ['Spread %',            number_format($invoice['spread_rate_pct'],    4) . '%'],
            ['Tenor (days)',        $invoice['tenor_days']],
            ['Term (months)',       $invoice['term_months']],
            ['Disbursement Date',   $invoice['disbursement_date']],
            ['Maturity Date',       $invoice['maturity_date']],
            ['---', '---'],
            ['Funding Mode',        strtoupper($funding['mode'])],
            ['Bank Principal',      number_format($funding['bank_principal'],     2)],
            ['Bank Rate %',         number_format($funding['bank_rate_pct'],      4) . '%'],
            ['Total Bank Interest', number_format($funding['total_bank_interest'],2)],
            ['Net Income (Spread)', number_format($funding['net_income'],          2)],
        ];

        $r = 4;
        foreach ($summaryData as $i => $row) {
            $ws->setCellValue("A{$r}", $row[0]);
            $ws->setCellValue("B{$r}", $row[1]);
            $bg = ($i === 0) ? $HDR_BG : (($r % 2 === 0) ? $EVEN : $ODD);
            $ws->getStyle("A{$r}:B{$r}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]],
                'font' => ['color' => ['rgb' => $i === 0 ? $WHITE : 'cbd5e1'], 'bold' => $i === 0, 'size' => 9],
            ]);
            if ($i === 0) {
                $ws->getStyle("A{$r}:B{$r}")->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            }
            $r++;
        }
        $ws->getColumnDimension('A')->setWidth(24);
        $ws->getColumnDimension('B')->setWidth(20);

        // ── Sheet 2: Deferred Revenue ─────────────────────────────────────────
        $ds = $spreadsheet->createSheet();
        $ds->setTitle('Deferred Revenue');
        $ds->setCellValue('A1', 'Deferred Revenue Amortisation');
        $ds->getStyle('A1:D1')->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $NAVY]],
            'font' => ['bold' => true, 'color' => ['rgb' => $WHITE], 'size' => 11],
        ]);

        foreach (['A3' => 'Period', 'B3' => 'Month', 'C3' => 'Days', 'D3' => 'Recognised', 'E3' => 'Balance'] as $cell => $hdr) {
            $ds->setCellValue($cell, $hdr);
        }
        $ds->getStyle('A3:E3')->applyFromArray([
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $HDR_BG]],
            'font' => ['bold' => true, 'color' => ['rgb' => $WHITE], 'size' => 9],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
        ]);

        $r = 4;
        foreach ($deferred as $row) {
            $ds->setCellValue("A{$r}", $row['period']);
            $ds->setCellValue("B{$r}", $row['month']);
            $ds->setCellValue("C{$r}", $row['days']);
            $ds->setCellValue("D{$r}", $row['recognised']);
            $ds->setCellValue("E{$r}", $row['deferred_balance']);
            foreach (['D', 'E'] as $col) {
                $ds->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
            }
            $bg = ($r % 2 === 0) ? $EVEN : $ODD;
            $ds->getStyle("A{$r}:E{$r}")->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]],
                'font' => ['color' => ['rgb' => 'cbd5e1'], 'size' => 8],
            ]);
            $r++;
        }
        foreach (['A' => 8, 'B' => 12, 'C' => 8, 'D' => 16, 'E' => 16] as $col => $w) {
            $ds->getColumnDimension($col)->setWidth($w);
        }

        // ── Sheet 3: Bank Schedule (bridge or overdraft) ──────────────────────
        if ($funding['mode'] === 'bridge' && !empty($funding['bridge_schedule'])) {
            $bs = $spreadsheet->createSheet();
            $bs->setTitle('Bank Bridge Schedule');
            $bs->setCellValue('A1', 'Bank Bridge Loan — Amortisation Schedule');
            $bs->setCellValue('A2',
                'Principal: ' . number_format($funding['bank_principal'], 2) .
                '  |  Rate: ' . number_format($funding['bank_rate_pct'],  4) . '%'
            );
            $bs->getStyle('A1:H2')->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $NAVY]],
                'font' => ['color' => ['rgb' => $WHITE]],
            ]);

            foreach (['A4' => 'Period', 'B4' => 'Date', 'C4' => 'Days',
                      'D4' => 'Opening Bal', 'E4' => 'Interest', 'F4' => 'Installment',
                      'G4' => 'Principal', 'H4' => 'Closing Bal'] as $cell => $hdr) {
                $bs->setCellValue($cell, $hdr);
            }
            $bs->getStyle('A4:H4')->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $HDR_GRN]],
                'font' => ['bold' => true, 'color' => ['rgb' => $WHITE], 'size' => 9],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);

            $r = 5;
            foreach ($funding['bridge_schedule'] as $row) {
                $isDisb = ($row['row_type'] ?? '') === 'disbursement';
                $bs->setCellValue("A{$r}", $row['period']          ?? '');
                $bs->setCellValue("B{$r}", $row['date']            ?? ($row['period_end'] ?? ''));
                $bs->setCellValue("C{$r}", $row['days_in_period'] ?? $row['days'] ?? '');
                $bs->setCellValue("D{$r}", $row['opening_balance'] ?? 0);
                $bs->setCellValue("E{$r}", $row['interest'] ?? 0);
                $bs->setCellValue("F{$r}", $row['installment']     ?? 0);
                $bs->setCellValue("G{$r}", $row['principal']       ?? 0);
                $bs->setCellValue("H{$r}", $row['closing_balance'] ?? 0);
                foreach (['D', 'E', 'F', 'G', 'H'] as $col) {
                    $bs->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
                }
                $bg    = $isDisb ? '0d2a1e' : (($r % 2 === 0) ? $EVEN : $ODD);
                $color = $isDisb ? '4ade80' : 'a7f3d0';
                $bs->getStyle("A{$r}:H{$r}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]],
                    'font' => ['color' => ['rgb' => $color], 'size' => 8],
                ]);
                $r++;
            }
            foreach (['A' => 7, 'B' => 12, 'C' => 6, 'D' => 15, 'E' => 13, 'F' => 14, 'G' => 13, 'H' => 15] as $col => $w) {
                $bs->getColumnDimension($col)->setWidth($w);
            }

        } elseif ($funding['mode'] === 'overdraft' && !empty($funding['overdraft_schedule'])) {
            $os = $spreadsheet->createSheet();
            $os->setTitle('Overdraft Schedule');
            $os->setCellValue('A1', 'Overdraft Funding — Monthly Interest');
            $os->getStyle('A1:E1')->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $NAVY]],
                'font' => ['bold' => true, 'color' => ['rgb' => $WHITE]],
            ]);
            foreach (['A3' => 'Period', 'B3' => 'Month', 'C3' => 'Balance', 'D3' => 'Days', 'E3' => 'Interest'] as $cell => $hdr) {
                $os->setCellValue($cell, $hdr);
            }
            $os->getStyle('A3:E3')->applyFromArray([
                'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $HDR_GRN]],
                'font' => ['bold' => true, 'color' => ['rgb' => $WHITE], 'size' => 9],
                'alignment' => ['horizontal' => Alignment::HORIZONTAL_CENTER],
            ]);
            $r = 4;
            foreach ($funding['overdraft_schedule'] as $row) {
                $os->setCellValue("A{$r}", $row['period']);
                $os->setCellValue("B{$r}", $row['month']);
                $os->setCellValue("C{$r}", $row['balance']);
                $os->setCellValue("D{$r}", $row['days']);
                $os->setCellValue("E{$r}", $row['interest']);
                foreach (['C', 'E'] as $col) {
                    $os->getStyle("{$col}{$r}")->getNumberFormat()->setFormatCode('#,##0.00');
                }
                $bg = ($r % 2 === 0) ? $EVEN : $ODD;
                $os->getStyle("A{$r}:E{$r}")->applyFromArray([
                    'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => $bg]],
                    'font' => ['color' => ['rgb' => 'cbd5e1'], 'size' => 8],
                ]);
                $r++;
            }
            foreach (['A' => 8, 'B' => 12, 'C' => 16, 'D' => 8, 'E' => 14] as $col => $w) {
                $os->getColumnDimension($col)->setWidth($w);
            }
        }

        $spreadsheet->setActiveSheetIndex(0);

        $filename = 'DiscountCalculator_' . now()->format('Ymd_His') . '.xlsx';
        $writer   = new Xlsx($spreadsheet);

        return response()->streamDownload(
            fn() => $writer->save('php://output'),
            $filename,
            [
                'Content-Type'  => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'max-age=0',
            ]
        );
    }
}