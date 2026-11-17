<?php

namespace App\Http\Controllers;

use App\Support\StudyPeriod;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Services\FinancialResults\FinancialResultsAggregator;

/**
 * ValuationController
 *
 * GET  /companies/{company}/financial-studies/{study}/valuation
 *
 * Only accessible for studies with duration_years >= 3.
 * Reads the same monthly aggregator output as FinancialResultsController,
 * then computes all valuation inputs server-side and passes them as clean props.
 *
 * Four methods:
 *   1. DCF           — discounted free cash flows + Gordon Growth terminal value
 *   2. Revenue        — last-year revenue × revenue_multiplier
 *   3. EBITDA         — last-year EBITDA × ebitda_multiplier
 *   4. P/BV (Equity)  — last-year book equity × equity_multiplier
 *
 * Blended value = weighted average of the four methods.
 * DCF weight = 100 − (rev_wt + ebitda_wt + pbv_wt)  [auto-calculated].
 */
class ValuationController extends Controller
{
    public function index(int $companyId, int $studyId)
    {
        [$company, $study] = $this->loadStudy($companyId, $studyId);

        // Guard: valuation only for 3+ year studies
        if ((int) $study->duration_years < 3) {
            return redirect()->route('company.financial-studies.results', [
                'company' => $companyId,
                'study'   => $studyId,
            ]);
        }

        $streams     = $this->decodeJson($study->products, []);
        $ga          = $this->decodeJson($study->general_assumptions, []);
        $studyMonths = $this->buildStudyMonths($study);

        $monthly = FinancialResultsAggregator::build($studyId, $studyMonths, $study, $ga, $streams);
        unset($monthly['__expense_lines'], $monthly['__manpower_dept_lines']);

        // ── Pull valuation assumptions from GA ────────────────────────────
        $revMultiplier     = (float) ($ga['revenues_multiplier']        ?? 0);
        $revWeight         = (float) ($ga['revenues_multiplier_weight'] ?? 0);
        $ebitdaMultiplier  = (float) ($ga['ebitda_multiplier']          ?? 0);
        $ebitdaWeight      = (float) ($ga['ebitda_multiplier_weight']   ?? 0);
        $pbvMultiplier     = (float) ($ga['equity_multiplier']          ?? 0);
        $pbvWeight         = (float) ($ga['equity_multiplier_weight']   ?? 0);
        $dcfWeight         = max(0, 100 - $revWeight - $ebitdaWeight - $pbvWeight);
        $costOfEquity      = (float) ($ga['cost_of_equity_pct']         ?? 15) / 100;
        $perpetualGrowth   = (float) ($ga['perpetual_growth_rate_pct']  ?? 3)  / 100;

        // ── Build year buckets ────────────────────────────────────────────
        $yearBuckets = $this->buildYearBuckets($studyMonths, $monthly);
        $years       = array_keys($yearBuckets);
        $lastYear    = end($years);

        // ── DCF: Free Cash Flow proxy = Net Profit + Depreciation − CAPEX ──
        // FCF per year, then discount each year + Gordon Growth terminal value
        $dcfData = $this->computeDcf(
            $yearBuckets, $years, $costOfEquity, $perpetualGrowth
        );

        // ── Multiples ────────────────────────────────────────────────────
        $lastRevenue   = $yearBuckets[$lastYear]['total_revenue']   ?? 0;
        // the EBITDA multiple is applied to the EBITDA after the ECL (buildYearBuckets), as before phase 8
        $lastEbitda    = $yearBuckets[$lastYear]['ebitda_after_ecl'] ?? 0;
        $lastEquity    = $yearBuckets[$lastYear]['last_equity']     ?? 0;

        $revValue      = $lastRevenue  * $revMultiplier;
        $ebitdaValue   = $lastEbitda   * $ebitdaMultiplier;
        $pbvValue      = $lastEquity   * $pbvMultiplier;
        $dcfValue      = $dcfData['total_dcf'];

        // ── Blended valuation ─────────────────────────────────────────────
        $totalWeight   = $revWeight + $ebitdaWeight + $pbvWeight + $dcfWeight;
        $blended       = $totalWeight > 0
            ? ($dcfValue   * $dcfWeight
             + $revValue   * $revWeight
             + $ebitdaValue * $ebitdaWeight
             + $pbvValue   * $pbvWeight) / $totalWeight
            : 0;

        // ── Sensitivity table: DCF at ±2% discount rate / ±1% growth ─────
        $sensitivity = $this->buildSensitivity(
            $dcfData['fcfs'],
            $dcfData['terminal_fcf'],
            $years,
            $costOfEquity,
            $perpetualGrowth
        );

        return Inertia::render('FinancialStudies/Valuation', [
            'company'   => ['id' => $company->id, 'name' => $company->name],
            'study'     => [
                'id'             => $study->id,
                'name'           => $study->name,
                'study_currency' => $study->study_currency,
                'duration_years' => (int) $study->duration_years,
                'start_date'     => $study->study_start_date,
            ],
            'assumptions' => [
                'cost_of_equity_pct'        => $costOfEquity      * 100,
                'perpetual_growth_rate_pct' => $perpetualGrowth   * 100,
                'rev_multiplier'            => $revMultiplier,
                'rev_weight'                => $revWeight,
                'ebitda_multiplier'         => $ebitdaMultiplier,
                'ebitda_weight'             => $ebitdaWeight,
                'pbv_multiplier'            => $pbvMultiplier,
                'pbv_weight'                => $pbvWeight,
                'dcf_weight'                => $dcfWeight,
            ],
            'yearBuckets'  => $yearBuckets,
            'years'        => $years,
            'dcfData'      => $dcfData,
            'methods'      => [
                ['key' => 'dcf',    'label' => 'DCF (Discounted Cash Flows)', 'value' => round($dcfValue),    'weight' => $dcfWeight,   'color' => '#3b82f6'],
                ['key' => 'rev',    'label' => 'Revenue Multiple',            'value' => round($revValue),    'weight' => $revWeight,   'color' => '#22c55e'],
                ['key' => 'ebitda', 'label' => 'EBITDA Multiple',             'value' => round($ebitdaValue), 'weight' => $ebitdaWeight,'color' => '#f59e0b'],
                ['key' => 'pbv',    'label' => 'P/BV Multiple',               'value' => round($pbvValue),    'weight' => $pbvWeight,   'color' => '#a78bfa'],
            ],
            'blendedValue' => round($blended),
            'sensitivity'  => $sensitivity,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  DCF computation
    // ─────────────────────────────────────────────────────────────────────
    private function computeDcf(
        array $yearBuckets,
        array $years,
        float $costOfEquity,
        float $perpetualGrowth
    ): array {
        $rows            = [];
        $fcfs            = [];
        $preDcfSum       = 0;
        $terminalFcf     = 0;
        $discountFactor  = 1 + $costOfEquity;

        foreach ($years as $i => $year) {
            $bucket   = $yearBuckets[$year];
            $np       = (float) ($bucket['net_profit']        ?? 0);
            // depreciation and the amortisation of the opening right-of-use assets: both are non-cash charges in the
            // net profit (the second one since fix R1), so both are added back
            $dep      = (float) ($bucket['total_depreciation']?? 0) + (float) ($bucket['ob_rou_amortisation'] ?? 0);
            $capex    = (float) ($bucket['cf_capex']          ?? 0);  // stored negative in CF, abs here
            $fcf      = $np + $dep - abs($capex);
            $period   = $i + 1;
            $df       = 1 / pow($discountFactor, $period);
            $pv       = $fcf * $df;
            $preDcfSum += $pv;
            $fcfs[]     = $fcf;

            $rows[] = [
                'year'   => $year,
                'np'     => round($np),
                'dep'    => round($dep),
                'capex'  => round(abs($capex)),
                'fcf'    => round($fcf),
                'df'     => round($df, 4),
                'pv'     => round($pv),
            ];

            if ($i === count($years) - 1) {
                $terminalFcf = $fcf;
            }
        }

        // Gordon Growth terminal value discounted to today
        $lastPeriod   = count($years);
        $terminalValue= $terminalFcf * (1 + $perpetualGrowth)
                      / max(0.001, $costOfEquity - $perpetualGrowth);
        $terminalPv   = $terminalValue / pow($discountFactor, $lastPeriod);
        $totalDcf     = $preDcfSum + $terminalPv;

        return [
            'rows'           => $rows,
            'pre_terminal_pv'=> round($preDcfSum),
            'terminal_value' => round($terminalValue),
            'terminal_pv'    => round($terminalPv),
            'total_dcf'      => round($totalDcf),
            'pre_terminal_dcf'=> $preDcfSum,
            'terminal_fcf'   => $terminalFcf,
            'fcfs'           => $fcfs,
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Sensitivity table: 5×5 grid (discount rate rows × growth rate cols)
    // ─────────────────────────────────────────────────────────────────────
    private function buildSensitivity(
        array $fcfs,
        float $terminalFcf,
        array $years,
        float $baseDiscount,
        float $baseGrowth
    ): array {
        $discountSteps = [-0.02, -0.01, 0, +0.01, +0.02];
        $growthSteps   = [-0.01, -0.005, 0, +0.005, +0.01];
        $n             = count($years);

        $rows = [];
        foreach ($discountSteps as $dr) {
            $rate = max(0.01, $baseDiscount + $dr);
            $cols = [];
            foreach ($growthSteps as $dg) {
                $g    = max(0, min($baseGrowth + $dg, $rate - 0.001));
                $tv   = $terminalFcf * (1 + $g) / max(0.001, $rate - $g);
                $tvPv = $tv / pow(1 + $rate, $n);
                // Re-discount every year's free cash flow at the new rate (exact, year by year)
                $rescaled = 0.0;
                foreach ($fcfs as $idx => $f) {
                    $rescaled += $f / pow(1 + $rate, $idx + 1);
                }
                $cols[]   = round($rescaled + $tvPv);
            }
            $rows[] = [
                'rate' => round($rate * 100, 1),
                'cols' => $cols,
            ];
        }

        return [
            'rows'        => $rows,
            'growth_labels'=> array_map(fn($dg) => round(($baseGrowth + $dg) * 100, 1) . '%', $growthSteps),
            'base_row'    => 2, // index of base case row (0-based)
            'base_col'    => 2, // index of base case col (0-based)
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Group monthly data into yearly buckets
    // ─────────────────────────────────────────────────────────────────────
    private function buildYearBuckets(array $studyMonths, array $monthly): array
    {
        $buckets = [];
        $sumKeys = [
            'total_revenue', 'gross_profit', 'ebitda', 'ebit', 'net_profit',
            'total_depreciation', 'ob_rou_amortisation', 'cf_capex', 'bank_funding_cost', 'ecl_provision',
            'ecl_release_securitization', 'new_disbursements',
        ];

        foreach ($studyMonths as $ym) {
            $year = substr($ym, 0, 4);
            if (!isset($buckets[$year])) {
                $buckets[$year] = array_fill_keys($sumKeys, 0.0);
                $buckets[$year]['last_equity']     = 0;
                $buckets[$year]['last_assets']     = 0;
                $buckets[$year]['last_portfolio']  = 0;
            }
            foreach ($sumKeys as $k) {
                $buckets[$year][$k] += (float) ($monthly[$ym][$k] ?? 0);
            }
            // Stock values — take last month of year
            $buckets[$year]['last_equity']    = (float) (
                ($monthly[$ym]['bs_total_assets']      ?? 0) -
                ($monthly[$ym]['bs_total_liabilities'] ?? 0)
            );
            $buckets[$year]['last_assets']    = (float) ($monthly[$ym]['bs_total_assets']    ?? 0);
            $buckets[$year]['last_portfolio'] = (float) ($monthly[$ym]['bs_portfolio']       ?? 0);
        }

        // The EBITDA after the ECL (net of the securitized cohort's ECL release): the EBITDA of the statements before
        // phase 8, which moved the ECL below EBITDA. The user's decision: moving a line on the income statement does not
        // change the valuation. Example: EBITDA 20,000,000 and ECL 2,000,000 → 18,000,000, so a multiple of 6 weighted
        // 30 % gives 18,000,000 × 6 × 30 % = 32,400,000 (on the EBITDA of the statements it would be 36,000,000).
        foreach ($buckets as $year => $bucket) {
            $buckets[$year]['ebitda_after_ecl'] = $bucket['ebitda'] - $bucket['ecl_provision'] + $bucket['ecl_release_securitization'];
        }

        return $buckets;
    }

    // ─────────────────────────────────────────────────────────────────────
    //  PRIVATE HELPERS (shared pattern with FinancialResultsController)
    // ─────────────────────────────────────────────────────────────────────
    private function loadStudy(int $companyId, int $studyId): array
    {
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();
        return [$company, $study];
    }

    private function buildStudyMonths(object $study): array
    {
        // 'YYYY-MM' from the start to December of the last year (round 3, as Vero; it was years × 12 months)
        return StudyPeriod::monthKeys($study);
    }

    private function decodeJson($value, $default = [])
    {
        if (is_array($value)) return $value;
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : $default;
        }
        return $default;
    }
}