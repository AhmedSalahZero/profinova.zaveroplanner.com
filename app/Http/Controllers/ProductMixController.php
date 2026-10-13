<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Inertia\Inertia;
use App\Services\LoanEngine;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductMixController extends Controller
{
    // ── Product meta ─────────────────────────────────────────────────────────────
    private static array $PRODUCTS = [
        'leasing'            => ['label' => 'Leasing',            'color' => '#3B82F6'],
        'direct_factoring'   => ['label' => 'Direct Factoring',   'color' => '#8B5CF6'],
        'reverse_factoring'  => ['label' => 'Reverse Factoring',  'color' => '#06B6D4'],
        'ijara'              => ['label' => 'Ijara',              'color' => '#10B981'],
        'portfolio_mortgage' => ['label' => 'Portfolio Mortgage', 'color' => '#F59E0B'],
        'microfinance'       => ['label' => 'Microfinance',       'color' => '#F97316'],
        'consumer_finance'   => ['label' => 'Consumer Finance',   'color' => '#EC4899'],
    ];

    /**
     * Products that run through LoanEngine for income calculation.
     * Key → valid installment_interval options.
     */
    private static array $ENGINE_PRODUCTS = [
        'leasing'            => ['monthly', 'quarterly', 'semi_annual'],
        'ijara'              => ['monthly', 'quarterly'],
        'portfolio_mortgage' => ['monthly'],
        'consumer_finance'   => ['monthly'],
        'microfinance'       => ['monthly'],
    ];

    /**
     * Products that use simple interest (no amortisation).
     * Direct Factoring: lump-sum discount fee, tenor < 6 months.
     * Reverse Factoring: daily interest ODA-style.
     */
    private static array $SIMPLE_PRODUCTS = [
        'direct_factoring',
        'reverse_factoring',
    ];

    // ── Page ─────────────────────────────────────────────────────────────────────
    public function index()
    {
        return Inertia::render('Tools/ProductMix', [
            'products' => self::$PRODUCTS,
        ]);
    }

    // ── Calculate ─────────────────────────────────────────────────────────────────
    public function calculate(Request $request)
    {
        $validated = $request->validate([
            'target'                              => 'required|numeric|min:1',
            'strategy'                            => 'required|in:score,equal,manual',
            'discount_rate'                       => 'required|numeric|min:0|max:100',
            'liquidity_bands'                     => 'required|array',
            'liquidity_bands.*.max_tenor'         => 'required|numeric|min:0',
            'liquidity_bands.*.multiplier'        => 'required|numeric|min:0|max:2',
            'products'                            => 'required|array',
            'products.*.key'                      => 'required|string',
            'products.*.enabled'                  => 'required|boolean',
            'products.*.carry_on'                 => 'nullable|numeric|min:0',
            'products.*.carry_on_remaining_months'=> 'nullable|numeric|min:0',
            'products.*.installment_interval'     => 'nullable|string',
            'products.*.min_pct'                  => 'nullable|numeric|min:0|max:100',
            'products.*.max_pct'                  => 'nullable|numeric|min:0|max:100',
            'products.*.yield_pct'                => 'nullable|numeric|min:0',
            'products.*.ecl_pct'                  => 'nullable|numeric|min:0',
            'products.*.funding_cost_pct'         => 'nullable|numeric|min:0',
            'products.*.funding_ratio_pct'        => 'nullable|numeric|min:0|max:100',
            'products.*.avg_tenor_months'         => 'nullable|numeric|min:1',
            'products.*.weight'                   => 'nullable|numeric|min:0',
        ]);

        $target         = (float) $validated['target'];
        $strategy       = $validated['strategy'];
        $discountRate   = (float) $validated['discount_rate'];   // global PV discount rate
        $liquidityBands = $validated['liquidity_bands'];
        $products       = $validated['products'];

        usort($liquidityBands, fn($a, $b) => $a['max_tenor'] <=> $b['max_tenor']);

        $enabled = array_filter($products, fn($p) => $p['enabled']);
        if (count($enabled) === 0) {
            return response()->json(['error' => 'At least one product must be enabled.'], 422);
        }

        // ── Build items ──────────────────────────────────────────────────────────
        $items = [];
        foreach ($enabled as $p) {
            $key                  = $p['key'];
            $carryOn              = (float)($p['carry_on']               ?? 0);
            $carryOnRemainingMonths = max(1, (float)($p['carry_on_remaining_months'] ?? ($p['avg_tenor_months'] ?? 12)));
            $installmentInterval  = $p['installment_interval'] ?? 'monthly';
            $minPct               = (float)($p['min_pct']                ?? 0);
            $maxPct               = isset($p['max_pct']) && $p['max_pct'] !== '' && $p['max_pct'] !== null
                                    ? (float)$p['max_pct'] : 100.0;
            $yieldPct             = (float)($p['yield_pct']              ?? 0);
            $eclPct               = (float)($p['ecl_pct']                ?? 0);
            $fundingCostPct       = (float)($p['funding_cost_pct']       ?? 0);
            $fundingRatioPct      = (float)($p['funding_ratio_pct']      ?? 0);
            $avgTenorMonths       = max(1, (float)($p['avg_tenor_months']?? 12));
            $weight               = (float)($p['weight']                 ?? 1);

            // ── Compute effective yield via LoanEngine or simple formula ─────────
            $isEngine  = isset(self::$ENGINE_PRODUCTS[$key]);
            $isSimple  = in_array($key, self::$SIMPLE_PRODUCTS);

            // New disbursement: representative EGP 1,000,000 loan
            $newEngineIncomePer1M  = $this->computeIncomePer1M(
                $key, $isEngine, $isSimple,
                $yieldPct, $avgTenorMonths, $installmentInterval,
                $discountRate
            );

            // Carry-on: run with remaining tenor (already seasoned book)
            $carryOnEngineIncomePer1M = $carryOn > 0
                ? $this->computeIncomePer1M(
                    $key, $isEngine, $isSimple,
                    $yieldPct, $carryOnRemainingMonths, $installmentInterval,
                    $discountRate
                  )
                : 0.0;

            // Effective annual yield % = PV income / principal, expressed as annual
            // For the scoring formula we need an "annualised effective yield" so the
            // liquidity multiplier still works on the same scale as ECL/funding drag.
            // Formula: effective_yield_pct = (pvIncomePer1M / 1_000_000) × 100
            // This is already the TOTAL PV return — NOT per-year — so we annualise:
            // effective_annual_yield = (pvIncomePer1M / 1_000_000) / (avgTenorMonths / 12) × 100
            $effectiveYieldPct = $avgTenorMonths > 0
                ? ($newEngineIncomePer1M / 1_000_000) / ($avgTenorMonths / 12) * 100
                : $yieldPct;

            // ── Option C Scoring Formula (uses effective yield) ──────────────────
            $fundingDrag  = $fundingCostPct * $fundingRatioPct / 100;
            $netSpread    = $effectiveYieldPct - $eclPct - $fundingDrag;
            $liquidityMult= $this->getLiquidityMultiplier($avgTenorMonths, $liquidityBands);
            $finalScore   = $netSpread * $liquidityMult;

            $items[$key] = [
                'key'                         => $key,
                'label'                       => self::$PRODUCTS[$key]['label'] ?? $key,
                'color'                       => self::$PRODUCTS[$key]['color'] ?? '#3B82F6',
                'carry_on'                    => $carryOn,
                'carry_on_remaining_months'   => $carryOnRemainingMonths,
                'installment_interval'        => $installmentInterval,
                'min_pct'                     => $minPct,
                'max_pct'                     => $maxPct,
                'yield_pct'                   => $yieldPct,
                'effective_yield_pct'         => round($effectiveYieldPct, 4),
                'ecl_pct'                     => $eclPct,
                'funding_cost_pct'            => $fundingCostPct,
                'funding_ratio_pct'           => $fundingRatioPct,
                'avg_tenor_months'            => $avgTenorMonths,
                'weight'                      => $weight,
                'funding_drag'                => round($fundingDrag, 4),
                'net_spread'                  => round($netSpread, 4),
                'liquidity_multiplier'        => round($liquidityMult, 4),
                'final_score'                 => round($finalScore, 4),
                'min_amt'                     => $target * $minPct / 100,
                'max_amt'                     => $target * $maxPct / 100,
                'alloc'                       => 0.0,
                // Income per EGP of portfolio (PV-based)
                'new_income_per_egp'          => $newEngineIncomePer1M / 1_000_000,
                'carry_on_income_per_egp'     => $carryOnEngineIncomePer1M / 1_000_000,
                'is_engine'                   => $isEngine,
            ];
        }

        // ── Constraint checks ────────────────────────────────────────────────────
        $totalMinPct    = array_sum(array_column($items, 'min_pct'));
        $totalMaxPct    = array_sum(array_column($items, 'max_pct'));
        $freeToScorePct = max(0.0, 100.0 - $totalMinPct);
        $totalMinAmt    = array_sum(array_column($items, 'min_amt'));
        $warnings       = [];

        if ($totalMinPct > 100) {
            return response()->json([
                'error'    => 'Minimum floors sum to ' . round($totalMinPct, 1) . '% — this exceeds 100% and cannot be satisfied. Please reduce some minimums.',
                'warnings' => [],
            ], 422);
        }
        if ($totalMinPct > 0 && $freeToScorePct < 30) {
            $warnings[] = [
                'type'    => 'warning',
                'message' => 'Minimum floors sum to ' . round($totalMinPct, 1) . '%'
                           . ' (EGP ' . number_format($totalMinAmt, 0) . ').'
                           . ' Only ' . round($freeToScorePct, 1) . '%'
                           . ' (EGP ' . number_format($target * $freeToScorePct / 100, 0) . ')'
                           . ' remains for score-based distribution.'
                           . ' Consider lowering some minimums to give the optimizer more room.',
            ];
        }
        if ($totalMaxPct < 100) {
            $maxAbsorbable = $target * $totalMaxPct / 100;
            $warnings[] = [
                'type'    => 'ceiling',
                'message' => 'Product ceilings sum to only ' . round($totalMaxPct, 1) . '%'
                           . ' (EGP ' . number_format($maxAbsorbable, 0) . ').'
                           . ' The full target of EGP ' . number_format($target, 0) . ' cannot be allocated.'
                           . ' EGP ' . number_format($target - $maxAbsorbable, 0) . ' will be unallocated.'
                           . ' Raise at least one ceiling to fix this.',
            ];
        }

        // ── Allocate ─────────────────────────────────────────────────────────────
        $items = $this->allocate($items, $target, $strategy);

        // ── Build result rows ─────────────────────────────────────────────────────
        $rows               = [];
        $totalAlloc         = 0;
        $totalCarryOn       = 0;
        $totalIncomeYear    = 0;
        $totalEclCost       = 0;
        $totalFundingCost   = 0;
        $weightedScoreNum   = 0;
        $weightedScoreDenom = 0;

        foreach ($items as $item) {
            $alloc          = $item['alloc'];
            $totalPortfolio = $alloc + $item['carry_on'];

            // ── PV-based income (engine-driven or simple) ────────────────────────
            // New disbursement income: PV of future interest over full tenor
            $newDisbIncome  = $alloc * $item['new_income_per_egp'];
            // Carry-on income: PV of future interest over remaining tenor
            $carryOnIncome  = $item['carry_on'] * $item['carry_on_income_per_egp'];
            $yieldIncome    = $newDisbIncome + $carryOnIncome;

            // ECL: annual rate × total portfolio × (tenor / 12) — provision over life
            $eclCost        = $totalPortfolio * $item['ecl_pct'] / 100 * ($item['avg_tenor_months'] / 12);

            // Funding cost: over new disbursement tenure
            $fundingCost    = $alloc
                            * ($item['funding_ratio_pct'] / 100)
                            * ($item['funding_cost_pct']  / 100)
                            * ($item['avg_tenor_months']  / 12);

            $netIncome      = $yieldIncome - $eclCost - $fundingCost;

            // Annual equivalents for KPI summary (divide back by tenor years)
            $tenorYears     = max(1/12, $item['avg_tenor_months'] / 12);
            $yieldIncomeAnn = $yieldIncome  / $tenorYears;
            $eclCostAnn     = $eclCost      / $tenorYears;
            $fundingCostAnn = $fundingCost  / $tenorYears;
            $netIncomeAnn   = $netIncome    / $tenorYears;

            $totalAlloc         += $alloc;
            $totalCarryOn       += $item['carry_on'];
            $totalIncomeYear    += $yieldIncomeAnn;
            $totalEclCost       += $eclCostAnn;
            $totalFundingCost   += $fundingCostAnn;
            $weightedScoreNum   += $alloc * $item['final_score'];
            $weightedScoreDenom += $alloc;

            $rows[] = [
                'key'                   => $item['key'],
                'label'                 => $item['label'],
                'color'                 => $item['color'],
                'carry_on'              => round($item['carry_on'],            2),
                'new_disbursement'      => round($alloc,                       2),
                'total_portfolio'       => round($totalPortfolio,              2),
                'pct_of_new'            => $target > 0 ? round($alloc / $target * 100, 4) : 0,
                'yield_pct'             => $item['yield_pct'],
                'effective_yield_pct'   => $item['effective_yield_pct'],
                'ecl_pct'               => $item['ecl_pct'],
                'funding_drag'          => round($item['funding_drag'],        4),
                'net_spread'            => round($item['net_spread'],          4),
                'liquidity_multiplier'  => $item['liquidity_multiplier'],
                'final_score'           => round($item['final_score'],         4),
                'avg_tenor_months'      => $item['avg_tenor_months'],
                'installment_interval'  => $item['installment_interval'],
                'is_engine'             => $item['is_engine'],
                // PV-based income figures (full life)
                'yield_income_life'     => round($yieldIncome,                 2),
                'ecl_cost_life'         => round($eclCost,                     2),
                'funding_cost_life'     => round($fundingCost,                 2),
                'net_income_life'       => round($netIncome,                   2),
                // Annual equivalents
                'yield_income'          => round($yieldIncomeAnn,              2),
                'ecl_cost'              => round($eclCostAnn,                  2),
                'funding_cost'          => round($fundingCostAnn,              2),
                'net_income'            => round($netIncomeAnn,                2),
                'min_pct'               => $item['min_pct'],
                'max_pct'               => $item['max_pct'],
                'weight'                => $item['weight'],
                // Funding cost pct fields for display
                'funding_cost_pct'      => $item['funding_cost_pct'],
                'funding_ratio_pct'     => $item['funding_ratio_pct'],
            ];
        }

        $grandTotal = $totalAlloc + $totalCarryOn;
        foreach ($rows as &$row) {
            $row['pct_of_total'] = $grandTotal > 0
                ? round(($row['new_disbursement'] + $row['carry_on']) / $grandTotal * 100, 4)
                : 0;
        }
        unset($row);

        usort($rows, fn($a, $b) => $b['final_score'] <=> $a['final_score']);

        $weightedAvgScore = $weightedScoreDenom > 0
            ? round($weightedScoreNum / $weightedScoreDenom, 4) : 0;
        $netIncomeTotal   = $totalIncomeYear - $totalEclCost - $totalFundingCost;

        // ── Sensitivity ──────────────────────────────────────────────────────────
        $sensitivity   = [];
        $baseNetIncome = $netIncomeTotal;

        foreach ([-30, -20, -10, 0, 10, 20, 30] as $deltaPct) {
            $newTarget  = $target * (1 + $deltaPct / 100);
            $sensItems  = $items;
            foreach ($sensItems as &$si) {
                $si['min_amt'] = $newTarget * $si['min_pct'] / 100;
                $si['max_amt'] = $newTarget * $si['max_pct'] / 100;
                $si['alloc']   = 0;
            }
            unset($si);
            $sensItems  = $this->allocate($sensItems, $newTarget, $strategy);

            $sensIncome = $sensEcl = $sensFunding = 0;
            foreach ($sensItems as $si) {
                $tenorYrs    = max(1/12, $si['avg_tenor_months'] / 12);
                $tp          = $si['alloc'] + $si['carry_on'];
                $sensIncome  += ($si['alloc'] * $si['new_income_per_egp'] + $si['carry_on'] * $si['carry_on_income_per_egp']) / $tenorYrs;
                $sensEcl     += $tp * $si['ecl_pct'] / 100;
                $sensFunding += $si['alloc'] * ($si['funding_ratio_pct'] / 100) * ($si['funding_cost_pct'] / 100);
            }
            $sensNet = $sensIncome - $sensEcl - $sensFunding;

            $sensitivity[] = [
                'delta_pct'    => $deltaPct,
                'target'       => round($newTarget,   0),
                'gross_income' => round($sensIncome,  2),
                'ecl_cost'     => round($sensEcl,     2),
                'funding_cost' => round($sensFunding, 2),
                'net_income'   => round($sensNet,     2),
                'vs_base'      => $deltaPct === 0 ? null : round($sensNet - $baseNetIncome, 2),
            ];
        }

        return response()->json([
            'summary' => [
                'target'             => round($target,           2),
                'discount_rate'      => $discountRate,
                'total_allocated'    => round($totalAlloc,       2),
                'total_carry_on'     => round($totalCarryOn,     2),
                'grand_portfolio'    => round($grandTotal,       2),
                'weighted_avg_score' => $weightedAvgScore,
                'total_income_year'  => round($totalIncomeYear,  2),
                'total_ecl_cost'     => round($totalEclCost,     2),
                'total_funding_cost' => round($totalFundingCost, 2),
                'net_income_year'    => round($netIncomeTotal,   2),
                'strategy'           => $strategy,
            ],
            'rows'                => $rows,
            'sensitivity'         => $sensitivity,
            'liquidity_bands'     => $liquidityBands,
            'warnings'            => $warnings,
            'constraint_summary'  => [
                'total_min_pct'     => round($totalMinPct,    2),
                'total_max_pct'     => round($totalMaxPct,    2),
                'free_to_score_pct' => round($freeToScorePct, 2),
                'total_min_amt'     => round($totalMinAmt,    0),
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────────
    // Engine income computation
    // Returns the PV of total interest earned on a EGP 1,000,000 representative loan.
    // For engine products: runs LoanEngine, sums interest per year, discounts back.
    // For simple products: uses simple interest formula (no amortisation).
    // ─────────────────────────────────────────────────────────────────────────────
    private function computeIncomePer1M(
        string $key,
        bool   $isEngine,
        bool   $isSimple,
        float  $yieldPct,
        float  $tenorMonths,
        string $interval,
        float  $discountRate
    ): float {

        $principal = 1_000_000.0;

        if ($isEngine && $tenorMonths >= 1) {
            // Validate interval is allowed for this product
            $allowed  = self::$ENGINE_PRODUCTS[$key] ?? ['monthly'];
            if (!in_array($interval, $allowed)) $interval = $allowed[0];

            // Use a stable reference date — first of current year
            $disbDate = date('Y-01-01');

            try {
                $result = LoanEngine::generate([
                    'principal'            => $principal,
                    'annual_rate'          => $yieldPct / 100,
                    'term_months'          => (int) round($tenorMonths),
                    'installment_interval' => $interval,
                    'schedule_type'        => 'normal',
                    'payment_timing'       => 'end',
                    'disbursement_date'    => $disbDate,
                    'corridor_changes'     => [],
                ]);

                $schedule = $result['schedule'] ?? [];
            } catch (\Throwable $e) {
                // Fallback to simple if engine fails
                return $principal * $yieldPct / 100 * ($tenorMonths / 12);
            }

            // Sum interest per calendar year from the schedule
            // For monthly: read row['interest']
            // For quarterly/semi-annual: read row['interest'] on payment rows,
            //   row['monthly_interest'] on accrual rows (row_type = accrual)
            $yearlyInterest = [];

            foreach ($schedule as $row) {
                $rowType = $row['row_type'] ?? 'payment';
                if ($rowType === 'disbursement') continue;

                // Determine which month this row belongs to
                $date = $row['date'] ?? ($row['payment_date'] ?? null);
                if (!$date) continue;

                $year = (int) date('Y', strtotime($date));
                // Year index relative to disbursement year (1-based)
                $disbYear  = (int) date('Y', strtotime($disbDate));
                $yearIndex = $year - $disbYear + 1; // 1, 2, 3 ...
                if ($yearIndex < 1) $yearIndex = 1;

                // Pick the right interest field
                if ($rowType === 'accrual') {
                    $interest = (float)($row['monthly_interest'] ?? 0);
                } else {
                    // payment row
                    if ($interval === 'monthly') {
                        $interest = (float)($row['interest'] ?? 0);
                    } else {
                        // quarterly / semi_annual payment row carries full period interest
                        $interest = (float)($row['interest'] ?? 0);
                    }
                }

                if (!isset($yearlyInterest[$yearIndex])) $yearlyInterest[$yearIndex] = 0.0;
                $yearlyInterest[$yearIndex] += $interest;
            }

            // Discount future years back to PV
            // Year 1 is not discounted (already in year 0 → 1 window).
            // Year N is discounted for (N-1) years at discountRate.
            $pvTotal = 0.0;
            $dr      = $discountRate / 100;

            foreach ($yearlyInterest as $yearIdx => $interest) {
                if ($dr > 0 && $yearIdx > 1) {
                    $pvTotal += $interest / pow(1 + $dr, $yearIdx - 1);
                } else {
                    $pvTotal += $interest;
                }
            }

            return max(0.0, $pvTotal);
        }

        // Simple interest (Direct Factoring, Reverse Factoring, or fallback)
        return $principal * $yieldPct / 100 * ($tenorMonths / 12);
    }

    // ── Liquidity multiplier lookup ───────────────────────────────────────────────
    private function getLiquidityMultiplier(float $tenorMonths, array $bands): float
    {
        foreach ($bands as $band) {
            if ($tenorMonths <= $band['max_tenor']) {
                return (float) $band['multiplier'];
            }
        }
        return (float) end($bands)['multiplier'];
    }

    // ── Allocation engine ─────────────────────────────────────────────────────────
    private function allocate(array $items, float $target, string $strategy): array
    {
        if ($strategy === 'score') {
            uasort($items, fn($a, $b) => $b['final_score'] <=> $a['final_score']);
            $remaining = $target;
            foreach ($items as &$item) {
                $item['alloc'] = $item['min_amt'];
                $remaining    -= $item['alloc'];
            }
            unset($item);
            foreach ($items as &$item) {
                $canAdd        = $item['max_amt'] - $item['alloc'];
                $fill          = min($canAdd, max(0.0, $remaining));
                $item['alloc'] += $fill;
                $remaining     -= $fill;
                if ($remaining <= 0.01) break;
            }
            unset($item);
            if ($remaining > 1) {
                $items = $this->redistributeRemainder($items, $target);
            }
        } elseif ($strategy === 'equal') {
            $count     = count($items);
            $baseAlloc = $count > 0 ? $target / $count : 0;
            foreach ($items as &$item) {
                $item['alloc'] = min(max($baseAlloc, $item['min_amt']), $item['max_amt']);
            }
            unset($item);
            $items = $this->redistributeRemainder($items, $target);
        } elseif ($strategy === 'manual') {
            $totalWeight = array_sum(array_column($items, 'weight'));
            if ($totalWeight <= 0) $totalWeight = count($items);
            foreach ($items as &$item) {
                $w             = $item['weight'] > 0 ? $item['weight'] : 1;
                $proposed      = $target * ($w / $totalWeight);
                $item['alloc'] = min(max($proposed, $item['min_amt']), $item['max_amt']);
            }
            unset($item);
            $items = $this->redistributeRemainder($items, $target);
        }

        return $items;
    }

    // ── Redistribute remainder ────────────────────────────────────────────────────
    private function redistributeRemainder(array $items, float $target): array
    {
        $maxIter = 15;
        while ($maxIter-- > 0) {
            $allocated = array_sum(array_column($items, 'alloc'));
            $remainder = $target - $allocated;
            if (abs($remainder) < 1) break;

            $uncapped = array_filter($items, fn($i) => $remainder > 0
                ? $i['alloc'] < $i['max_amt'] - 0.01
                : $i['alloc'] > $i['min_amt'] + 0.01
            );
            if (count($uncapped) === 0) break;

            $share = $remainder / count($uncapped);
            foreach ($uncapped as $key => $item) {
                $proposed             = $item['alloc'] + $share;
                $items[$key]['alloc'] = min(max($proposed, $item['min_amt']), $item['max_amt']);
            }
        }

        $allocated = array_sum(array_column($items, 'alloc'));
        if ($allocated > $target + 1) {
            $factor = $target / $allocated;
            foreach ($items as &$item) {
                $scaled        = $item['alloc'] * $factor;
                $item['alloc'] = max(round($scaled, 2), $item['min_amt']);
            }
            unset($item);
            $allocated = array_sum(array_column($items, 'alloc'));
            $overage   = $allocated - $target;
            if ($overage > 0.01) {
                uasort($items, fn($a, $b) => $b['alloc'] <=> $a['alloc']);
                foreach ($items as &$item) {
                    $canTrim = $item['alloc'] - $item['min_amt'];
                    if ($canTrim > 0) {
                        $trim          = min($canTrim, $overage);
                        $item['alloc'] = round($item['alloc'] - $trim, 2);
                        $overage      -= $trim;
                    }
                    if ($overage < 0.01) break;
                }
                unset($item);
            }
        }
        return $items;
    }

    // ── Export ────────────────────────────────────────────────────────────────────
    public function export(Request $request): StreamedResponse
    {
        $calcResp = $this->calculate($request);
        $data     = json_decode($calcResp->getContent(), true);
        if (isset($data['error'])) abort(422, $data['error']);

        $summary      = $data['summary'];
        $rows         = $data['rows'];
        $sensitivity  = $data['sensitivity'];

        $spreadsheet  = new Spreadsheet();
        $spreadsheet->getProperties()->setCreator('FinVero NBFS')->setTitle('Best Product Mix');

        $navBg   = 'FF1a2438'; $cardBg  = 'FF1e2d45'; $accent  = 'FF3B82F6';
        $textCol = 'FFE2E8F0'; $mutedCol= 'FF7fa8c9'; $darkBg  = 'FF0B1120';

        // ── Sheet 1: Allocation ──────────────────────────────────────────────────
        $ws   = $spreadsheet->getActiveSheet()->setTitle('Allocation');
        $cols = range('A', 'P');

        $ws->mergeCells('A1:O1');
        $ws->setCellValue('A1', 'Best Product Mix — FinVero NBFS (Engine-Driven Income)');
        $ws->getStyle('A1')->applyFromArray([
            'font'      => ['bold'=>true, 'size'=>14, 'color'=>['argb'=>$textCol]],
            'fill'      => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>$navBg]],
            'alignment' => ['horizontal'=>Alignment::HORIZONTAL_CENTER],
        ]);
        $ws->getRowDimension(1)->setRowHeight(28);

        $stratMap = ['score'=>'Max Score (Option C)', 'equal'=>'Equal Weight', 'manual'=>'Manual Weight'];
        $ws->mergeCells('A2:O2');
        $ws->setCellValue('A2',
            'Strategy: '.($stratMap[$summary['strategy']] ?? $summary['strategy'])
            .'   |   Target: EGP '.number_format($summary['target'], 0)
            .'   |   Discount Rate: '.number_format($summary['discount_rate'], 2).'%'
            .'   |   Weighted Avg Score: '.number_format($summary['weighted_avg_score'], 2).'%'
        );
        $ws->getStyle('A2')->applyFromArray([
            'font'      => ['size'=>10, 'color'=>['argb'=>$mutedCol]],
            'fill'      => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>$navBg]],
            'alignment' => ['horizontal'=>Alignment::HORIZONTAL_CENTER],
        ]);

        $ws->mergeCells('A3:O3');
        $ws->setCellValue('A3', 'Income = PV of LoanEngine interest (engine products) or Simple Interest (DF/RF). Score uses Effective Annual Yield.');
        $ws->getStyle('A3')->applyFromArray([
            'font'      => ['italic'=>true, 'size'=>9, 'color'=>['argb'=>'FF60a5fa']],
            'fill'      => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>'FF0d1f38']],
            'alignment' => ['horizontal'=>Alignment::HORIZONTAL_CENTER],
        ]);

        $headers = [
            'Product', 'Method', 'Interval', 'Carry-On', 'New Disb.', 'Total Port.',
            '% New', 'Yield % (Rate)', 'Eff.Yield % p.a.', 'ECL %', 'Fund.Drag %',
            'Net Spread %', 'Liq.Mult.', 'Final Score', 'Ann. Income (PV)', 'Net Income (Ann.)',
        ];
        foreach ($headers as $i => $h) {
            $ws->setCellValue($cols[$i].'5', $h);
        }
        $ws->getStyle('A5:P5')->applyFromArray([
            'font'      => ['bold'=>true, 'size'=>9, 'color'=>['argb'=>$mutedCol]],
            'fill'      => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>$darkBg]],
            'alignment' => ['horizontal'=>Alignment::HORIZONTAL_CENTER],
            'borders'   => ['bottom'=>['borderStyle'=>Border::BORDER_THIN, 'color'=>['argb'=>'FF2d4163']]],
        ]);

        $r = 6;
        foreach ($rows as $row) {
            $method = $row['is_engine'] ? 'LoanEngine' : 'Simple';
            $ws->setCellValue('A'.$r, $row['label']);
            $ws->setCellValue('B'.$r, $method);
            $ws->setCellValue('C'.$r, strtoupper($row['installment_interval'] ?? '—'));
            $ws->setCellValue('D'.$r, $row['carry_on']);
            $ws->setCellValue('E'.$r, $row['new_disbursement']);
            $ws->setCellValue('F'.$r, $row['total_portfolio']);
            $ws->setCellValue('G'.$r, $row['pct_of_new'] / 100);
            $ws->setCellValue('H'.$r, $row['yield_pct'] / 100);
            $ws->setCellValue('I'.$r, $row['effective_yield_pct'] / 100);
            $ws->setCellValue('J'.$r, $row['ecl_pct'] / 100);
            $ws->setCellValue('K'.$r, $row['funding_drag'] / 100);
            $ws->setCellValue('L'.$r, $row['net_spread'] / 100);
            $ws->setCellValue('M'.$r, $row['liquidity_multiplier']);
            $ws->setCellValue('N'.$r, $row['final_score'] / 100);
            $ws->setCellValue('O'.$r, $row['yield_income']);
            $ws->setCellValue('P'.$r, $row['net_income']);
            $ws->getStyle('A'.$r.':P'.$r)->applyFromArray([
                'font'      => ['color'=>['argb'=>$textCol]],
                'fill'      => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>$cardBg]],
                'alignment' => ['horizontal'=>Alignment::HORIZONTAL_RIGHT],
            ]);
            $ws->getStyle('A'.$r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $ws->getStyle('B'.$r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            $ws->getStyle('C'.$r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            foreach (['D','E','F','O','P'] as $c) $ws->getStyle($c.$r)->getNumberFormat()->setFormatCode('#,##0.00');
            foreach (['G','H','I','J','K','L','N'] as $c) $ws->getStyle($c.$r)->getNumberFormat()->setFormatCode('0.00%');
            $ws->getStyle('M'.$r)->getNumberFormat()->setFormatCode('0.00');
            $r++;
        }

        // Totals row
        $ws->setCellValue('A'.$r, 'TOTAL');
        $ws->setCellValue('D'.$r, $summary['total_carry_on']);
        $ws->setCellValue('E'.$r, $summary['total_allocated']);
        $ws->setCellValue('F'.$r, $summary['grand_portfolio']);
        $ws->setCellValue('G'.$r, 1.0);
        $ws->setCellValue('O'.$r, $summary['total_income_year']);
        $ws->setCellValue('P'.$r, $summary['net_income_year']);
        $ws->getStyle('A'.$r.':P'.$r)->applyFromArray([
            'font'    => ['bold'=>true, 'color'=>['argb'=>$textCol]],
            'fill'    => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>'FF0d1f38']],
            'borders' => ['top'=>['borderStyle'=>Border::BORDER_MEDIUM, 'color'=>['argb'=>$accent]]],
            'alignment' => ['horizontal'=>Alignment::HORIZONTAL_RIGHT],
        ]);
        $ws->getStyle('A'.$r)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
        foreach (['D','E','F','O','P'] as $c) $ws->getStyle($c.$r)->getNumberFormat()->setFormatCode('#,##0.00');
        $ws->getStyle('G'.$r)->getNumberFormat()->setFormatCode('0.00%');

        foreach (['A'=>20,'B'=>12,'C'=>12,'D'=>16,'E'=>16,'F'=>16,'G'=>9,'H'=>14,'I'=>16,'J'=>9,'K'=>12,'L'=>14,'M'=>10,'N'=>13,'O'=>18,'P'=>18] as $c=>$w) {
            $ws->getColumnDimension($c)->setWidth($w);
        }

        // ── Sheet 2: Score Breakdown ──────────────────────────────────────────────
        $ws2 = $spreadsheet->createSheet()->setTitle('Score Breakdown');
        $ws2->mergeCells('A1:I1');
        $ws2->setCellValue('A1', 'Score Breakdown — Effective Yield via LoanEngine');
        $ws2->getStyle('A1')->applyFromArray([
            'font'      => ['bold'=>true, 'size'=>13, 'color'=>['argb'=>$textCol]],
            'fill'      => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>$navBg]],
            'alignment' => ['horizontal'=>Alignment::HORIZONTAL_CENTER],
        ]);
        $ws2->mergeCells('A2:I2');
        $ws2->setCellValue('A2', 'Effective Annual Yield = PV(LoanEngine interest) / Principal / (Tenor/12). Score = (Eff.Yield − ECL − Fund.Drag) × Liq.Multiplier');
        $ws2->getStyle('A2')->applyFromArray([
            'font'      => ['italic'=>true, 'size'=>9, 'color'=>['argb'=>'FF60a5fa']],
            'fill'      => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>'FF0d1f38']],
            'alignment' => ['horizontal'=>Alignment::HORIZONTAL_CENTER],
        ]);

        $hdrs2 = ['Product','Method','Rate Yield%','Eff. Yield% p.a.','− ECL%','− Funding Drag%','= Net Spread%','× Liq. Mult.','= Final Score%'];
        foreach ($hdrs2 as $i => $h) $ws2->setCellValue($cols[$i].'4', $h);
        $ws2->getStyle('A4:I4')->applyFromArray([
            'font'    => ['bold'=>true, 'size'=>9, 'color'=>['argb'=>$mutedCol]],
            'fill'    => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>$darkBg]],
            'borders' => ['bottom'=>['borderStyle'=>Border::BORDER_THIN, 'color'=>['argb'=>'FF2d4163']]],
        ]);

        $r2 = 5;
        foreach ($rows as $row) {
            $ws2->setCellValue('A'.$r2, $row['label']);
            $ws2->setCellValue('B'.$r2, $row['is_engine'] ? 'LoanEngine' : 'Simple');
            $ws2->setCellValue('C'.$r2, $row['yield_pct'] / 100);
            $ws2->setCellValue('D'.$r2, $row['effective_yield_pct'] / 100);
            $ws2->setCellValue('E'.$r2, $row['ecl_pct'] / 100);
            $ws2->setCellValue('F'.$r2, $row['funding_drag'] / 100);
            $ws2->setCellValue('G'.$r2, $row['net_spread'] / 100);
            $ws2->setCellValue('H'.$r2, $row['liquidity_multiplier']);
            $ws2->setCellValue('I'.$r2, $row['final_score'] / 100);
            $ws2->getStyle('A'.$r2.':I'.$r2)->applyFromArray([
                'font'      => ['color'=>['argb'=>$textCol]],
                'fill'      => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>$cardBg]],
                'alignment' => ['horizontal'=>Alignment::HORIZONTAL_RIGHT],
            ]);
            $ws2->getStyle('A'.$r2)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            $ws2->getStyle('B'.$r2)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
            foreach (['C','D','E','F','G','I'] as $c) $ws2->getStyle($c.$r2)->getNumberFormat()->setFormatCode('0.00%');
            $ws2->getStyle('H'.$r2)->getNumberFormat()->setFormatCode('0.00');
            $r2++;
        }
        foreach (['A'=>20,'B'=>12,'C'=>14,'D'=>16,'E'=>10,'F'=>16,'G'=>14,'H'=>16,'I'=>16] as $c=>$w)
            $ws2->getColumnDimension($c)->setWidth($w);

        // ── Sheet 3: Sensitivity ──────────────────────────────────────────────────
        $ws3 = $spreadsheet->createSheet()->setTitle('Sensitivity');
        $ws3->mergeCells('A1:G1');
        $ws3->setCellValue('A1', 'Sensitivity Analysis — Target ±30% (Annualised PV Income)');
        $ws3->getStyle('A1')->applyFromArray([
            'font'      => ['bold'=>true, 'size'=>12, 'color'=>['argb'=>$textCol]],
            'fill'      => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>$navBg]],
            'alignment' => ['horizontal'=>Alignment::HORIZONTAL_CENTER],
        ]);
        $hdrs3 = ['Scenario','Target (EGP)','Gross Income','ECL Cost','Funding Cost','Net Income','vs Base'];
        foreach ($hdrs3 as $i => $h) $ws3->setCellValue($cols[$i].'3', $h);
        $ws3->getStyle('A3:G3')->applyFromArray([
            'font'   => ['bold'=>true, 'size'=>9, 'color'=>['argb'=>$mutedCol]],
            'fill'   => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>$darkBg]],
        ]);

        $r3 = 4;
        foreach ($sensitivity as $s) {
            $label = $s['delta_pct'] === 0 ? '▶ Base Scenario' : ($s['delta_pct'] > 0 ? '+' : '').$s['delta_pct'].'%';
            $ws3->setCellValue('A'.$r3, $label);
            $ws3->setCellValue('B'.$r3, $s['target']);
            $ws3->setCellValue('C'.$r3, $s['gross_income']);
            $ws3->setCellValue('D'.$r3, $s['ecl_cost']);
            $ws3->setCellValue('E'.$r3, $s['funding_cost']);
            $ws3->setCellValue('F'.$r3, $s['net_income']);
            $ws3->setCellValue('G'.$r3, $s['vs_base'] ?? 0);
            $bg = $s['delta_pct'] === 0 ? 'FF0d2040' : $cardBg;
            $ws3->getStyle('A'.$r3.':G'.$r3)->applyFromArray([
                'font'      => ['bold'=>$s['delta_pct'] === 0, 'color'=>['argb'=>$textCol]],
                'fill'      => ['fillType'=>Fill::FILL_SOLID, 'startColor'=>['argb'=>$bg]],
                'alignment' => ['horizontal'=>Alignment::HORIZONTAL_RIGHT],
            ]);
            $ws3->getStyle('A'.$r3)->getAlignment()->setHorizontal(Alignment::HORIZONTAL_LEFT);
            foreach (['B','C','D','E','F','G'] as $c) $ws3->getStyle($c.$r3)->getNumberFormat()->setFormatCode('#,##0.00');
            $r3++;
        }
        foreach (['A'=>22,'B'=>18,'C'=>18,'D'=>16,'E'=>16,'F'=>18,'G'=>16] as $c=>$w)
            $ws3->getColumnDimension($c)->setWidth($w);

        $spreadsheet->setActiveSheetIndex(0);
        $filename = 'ProductMix_'.date('Y-m-d').'.xlsx';
        $writer   = new XlsxWriter($spreadsheet);

        return response()->stream(function() use ($writer) {
            $writer->save('php://output');
        }, 200, [
            'Content-Type'        => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control'       => 'no-cache, no-store, must-revalidate',
            'Pragma'              => 'no-cache',
            'Expires'             => '0',
        ]);
    }
}