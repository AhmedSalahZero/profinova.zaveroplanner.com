<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CustomerCreditSession;
use App\Models\CustomerCreditCriterionScore;
use App\Models\CustomerCreditKpiCheck;
use App\Models\CustomerCreditSetting;
use App\Models\CustomerCreditKpiSetting;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CustomerCreditRatingController extends Controller
{
    // ═══════════════════════════════════════════════════════════════════
    // SCORECARD DEFINITIONS — Universal + Per-Product
    // ═══════════════════════════════════════════════════════════════════

    /**
     * Universal criteria applied to every product.
     * Default weight = 10% each (5 criteria × 10 = 50%).
     * Company can customise via Settings.
     */
    private function universalCriteria(): array
    {
        return [
            ['key' => 'repayment_history',  'label' => 'Repayment History',       'description' => 'CBE status, existing obligations, past defaults'],
            ['key' => 'legal_status',        'label' => 'Legal & Regulatory Status','description' => 'Registered entity, no legal disputes, tax compliance'],
            ['key' => 'management_quality',  'label' => 'Management Quality',      'description' => 'Years in business, ownership stability, key person risk'],
            ['key' => 'financial_health',    'label' => 'Financial Health',         'description' => 'Revenue trend, profitability, leverage ratio'],
            ['key' => 'collateral',          'label' => 'Collateral / Guarantee',   'description' => 'Type, coverage ratio, enforceability'],
        ];
    }

    /**
     * Product-specific add-on criteria.
     * Default weight = 10% each (5 criteria × 10 = 50%).
     */
    private function productCriteria(): array
    {
        return [
            'leasing' => [
                ['key' => 'asset_type_liquidity',  'label' => 'Asset Type & Liquidity',    'description' => 'How easily the asset can be repossessed and resold'],
                ['key' => 'asset_condition',        'label' => 'Asset Condition',            'description' => 'Current state and remaining useful life'],
                ['key' => 'ltv_ratio',              'label' => 'LTV Ratio',                  'description' => 'Loan-to-value; lower is better'],
                ['key' => 'asset_age',              'label' => 'Asset Age',                  'description' => 'Newer assets are preferred'],
                ['key' => 'client_business_strength','label' => 'Client Business Strength',  'description' => 'Revenue, profitability, sector outlook of the lessee'],
            ],
            'ijara_mortgage' => [
                ['key' => 'property_valuation',    'label' => 'Property Valuation',          'description' => 'Independent valuation vs. transaction price'],
                ['key' => 'location_grade',        'label' => 'Location Grade',              'description' => 'Prime / secondary / peripheral area classification'],
                ['key' => 'rental_yield',          'label' => 'Rental Yield',                'description' => 'Rental income relative to property value'],
                ['key' => 'title_clarity',         'label' => 'Title Clarity',               'description' => 'Clean title, no encumbrances or disputes'],
                ['key' => 'borrower_income',       'label' => 'Borrower Income Stability',   'description' => 'Employment / business income covering installments'],
            ],
            'direct_factoring' => [
                ['key' => 'seller_strength',       'label' => 'Seller Business Strength',    'description' => 'Seller revenue, profitability, and operational stability'],
                ['key' => 'invoice_diversification','label' => 'Invoice Diversification',    'description' => 'Spread of invoices across multiple buyers'],
                ['key' => 'buyer_quality',         'label' => 'Buyer Creditworthiness',      'description' => 'Buyer financial strength and payment track record'],
                ['key' => 'invoice_validity',      'label' => 'Invoice Validity',            'description' => 'Genuine underlying trade transaction, no fraud risk'],
                ['key' => 'sector_risk',           'label' => 'Sector Risk',                 'description' => 'Cyclicality and outlook of the client sector'],
            ],
            'reverse_factoring' => [
                ['key' => 'anchor_creditworthiness','label' => 'Anchor Buyer Creditworthiness','description' => 'Primary risk driver — anchor financial strength'],
                ['key' => 'supplier_concentration', 'label' => 'Supplier Concentration',      'description' => 'Spread of invoices across multiple suppliers'],
                ['key' => 'payment_terms',          'label' => 'Payment Terms & History',     'description' => 'Anchor historical on-time payment record'],
                ['key' => 'anchor_sector',          'label' => 'Anchor Sector Outlook',       'description' => 'Cyclicality and regulatory environment of the anchor'],
                ['key' => 'program_structure',      'label' => 'Program Structure',           'description' => 'Contractual protections and recourse mechanisms'],
            ],
            'portfolio_mortgage' => [
                ['key' => 'borrower_income',       'label' => 'Borrower Income',              'description' => 'Stable employment or business income'],
                ['key' => 'employment_stability',  'label' => 'Employment Stability',         'description' => 'Tenure, contract type, employer quality'],
                ['key' => 'debt_to_income',        'label' => 'Debt-to-Income Ratio',         'description' => 'Total monthly obligations vs net income'],
                ['key' => 'property_value',        'label' => 'Property Value & Title',       'description' => 'Independent valuation, clean title'],
                ['key' => 'down_payment',          'label' => 'Down Payment %',               'description' => 'Higher equity contribution reduces risk'],
            ],
            'micro_finance' => [
                ['key' => 'business_activity',     'label' => 'Business Activity Type',       'description' => 'Nature, seasonality, and stability of the micro-enterprise'],
                ['key' => 'household_income',      'label' => 'Household Income',             'description' => 'Total household cash flow covering repayment'],
                ['key' => 'guarantor_quality',     'label' => 'Guarantor Quality',            'description' => 'Guarantor income, assets, and willingness to pay'],
                ['key' => 'group_solidarity',      'label' => 'Group Solidarity',             'description' => 'Peer pressure and mutual guarantee within group (if applicable)'],
                ['key' => 'loan_utilization',      'label' => 'Loan Utilization Purpose',     'description' => 'Productive use aligned with business needs'],
            ],
            'consumer_finance' => [
                ['key' => 'employment_status',     'label' => 'Employment Status',            'description' => 'Government / private / self-employed stability'],
                ['key' => 'net_monthly_income',    'label' => 'Net Monthly Income',           'description' => 'Income level relative to requested installment'],
                ['key' => 'debt_to_income',        'label' => 'Debt-to-Income Ratio',         'description' => 'All monthly obligations vs net monthly income'],
                ['key' => 'social_stability',      'label' => 'Social Stability',             'description' => 'Family status, residence stability, length at address'],
                ['key' => 'purpose_of_loan',       'label' => 'Purpose of Loan',              'description' => 'Productive vs. consumptive purpose'],
            ],
            'sukuk' => [
                ['key' => 'project_feasibility',   'label' => 'Project Feasibility',          'description' => 'Technical and commercial viability of the underlying project'],
                ['key' => 'spv_structure',         'label' => 'SPV Structure Quality',        'description' => 'Legal ring-fencing, bankruptcy remoteness'],
                ['key' => 'asset_backing',         'label' => 'Asset Backing Quality',        'description' => 'Quality, liquidity, and valuation of underlying assets'],
                ['key' => 'cash_flow_coverage',    'label' => 'Cash Flow Coverage',           'description' => 'DSCR — projected cash flows vs. periodic distributions'],
                ['key' => 'sponsor_strength',      'label' => 'Sponsor / Issuer Strength',    'description' => 'Track record, financial capacity, and reputation of the sponsor'],
            ],
            'securitization' => [
                ['key' => 'pool_quality',          'label' => 'Pool Asset Quality',           'description' => 'Historical default rates and credit quality of pooled assets'],
                ['key' => 'overcollateralization', 'label' => 'Overcollateralization Level',  'description' => 'Buffer above par value of securities issued'],
                ['key' => 'servicer_quality',      'label' => 'Servicer Capability',          'description' => 'Operational capability and financial strength of the servicer'],
                ['key' => 'cash_flow_coverage',    'label' => 'Cash Flow Coverage',           'description' => 'Stress-tested waterfall coverage ratio'],
                ['key' => 'legal_structure',       'label' => 'Legal Structure Soundness',    'description' => 'True sale, SPV independence, regulatory compliance'],
            ],
        ];
    }

    /**
     * System-default KPI thresholds.
     * Seeded the first time a company opens Settings.
     */
    private function defaultKpiThresholds(): array
    {
        return [
            ['kpi_key' => 'current_ratio',      'kpi_label' => 'Current Ratio',              'threshold_operator' => 'gte', 'threshold_value' => 1.5,  'unit' => 'x',     'sort_order' => 1],
            ['kpi_key' => 'debt_to_equity',     'kpi_label' => 'Debt-to-Equity Ratio',       'threshold_operator' => 'lte', 'threshold_value' => 3.0,  'unit' => 'x',     'sort_order' => 2],
            ['kpi_key' => 'net_profit_margin',  'kpi_label' => 'Net Profit Margin',          'threshold_operator' => 'gte', 'threshold_value' => 5.0,  'unit' => '%',     'sort_order' => 3],
            ['kpi_key' => 'dscr',               'kpi_label' => 'Debt Service Coverage Ratio','threshold_operator' => 'gte', 'threshold_value' => 1.25, 'unit' => 'x',     'sort_order' => 4],
            ['kpi_key' => 'cbe_status',         'kpi_label' => 'CBE I-Score',                'threshold_operator' => 'gte', 'threshold_value' => 600,  'unit' => 'score', 'sort_order' => 5],
            ['kpi_key' => 'years_in_business',  'kpi_label' => 'Years in Business',          'threshold_operator' => 'gte', 'threshold_value' => 2.0,  'unit' => 'years', 'sort_order' => 6],
            ['kpi_key' => 'collateral_coverage','kpi_label' => 'Collateral Coverage Ratio',  'threshold_operator' => 'gte', 'threshold_value' => 1.2,  'unit' => 'x',     'sort_order' => 7],
            ['kpi_key' => 'loan_to_income',     'kpi_label' => 'Loan-to-Income Ratio',       'threshold_operator' => 'lte', 'threshold_value' => 40.0, 'unit' => '%',     'sort_order' => 8],
        ];
    }

    // ═══════════════════════════════════════════════════════════════════
    // SCORING ENGINE
    // ═══════════════════════════════════════════════════════════════════

    private function gradeFromScore(float $score): array
    {
        return match(true) {
            $score >= 85 => ['grade' => 'AAA', 'recommendation' => 'Approve — Standard terms'],
            $score >= 75 => ['grade' => 'AA',  'recommendation' => 'Approve — Minor conditions'],
            $score >= 65 => ['grade' => 'A',   'recommendation' => 'Approve — With conditions'],
            $score >= 55 => ['grade' => 'BBB', 'recommendation' => 'Conditional — Enhanced monitoring'],
            $score >= 45 => ['grade' => 'BB',  'recommendation' => 'Conditional — Strong collateral required'],
            $score >= 35 => ['grade' => 'B',   'recommendation' => 'Reject — High risk'],
            default      => ['grade' => 'D',   'recommendation' => 'Reject — Unacceptable risk'],
        };
    }

    /**
     * Core calculation.
     * $criteria  — array of ['key','weight','score']
     * $kpiChecks — array of ['kpi_key','threshold_value','threshold_operator','actual_value']
     * Returns: overall_score, grade, recommendation, red_flags_count, criterion_results, kpi_results
     */
    private function calculate(array $criteria, array $kpiChecks): array
    {
        // ── Weighted score ────────────────────────────────────────────
        $weightedSum  = 0;
        $totalWeight  = 0;

        foreach ($criteria as $c) {
            $score  = max(1, min(5, (int) round((float) $c['score'])));   // same rounding as Save
            $weight = (float) $c['weight'];
            $weightedSum  += $score * $weight;
            $totalWeight  += $weight;
        }

        // Normalize: max possible = 5 × totalWeight → map to 0–100
        $overallScore = $totalWeight > 0
            ? round(($weightedSum / ($totalWeight * 5)) * 100, 2)
            : 0;

        $gradeData = $this->gradeFromScore($overallScore);

        // ── KPI checks ────────────────────────────────────────────────
        $kpiResults   = [];
        $redFlagsCount = 0;

        foreach ($kpiChecks as $kpi) {
            $actual    = $kpi['actual_value'] !== null && $kpi['actual_value'] !== ''
                         ? (float) $kpi['actual_value']
                         : null;
            $threshold = (float) $kpi['threshold_value'];
            $op        = $kpi['threshold_operator'];

            $passed = null;
            if ($actual !== null) {
                $passed = $op === 'gte' ? $actual >= $threshold : $actual <= $threshold;
                if (!$passed) $redFlagsCount++;
            }

            $kpiResults[] = [
                'kpi_key'             => $kpi['kpi_key'],
                'threshold_value'     => $threshold,
                'threshold_operator'  => $op,
                'actual_value'        => $actual,
                'passed'              => $passed,
                'threshold_overridden'=> $kpi['threshold_overridden'] ?? false,
            ];
        }

        return [
            'overall_score'    => $overallScore,
            'overall_grade'    => $gradeData['grade'],
            'recommendation'   => $gradeData['recommendation'],
            'red_flags_count'  => $redFlagsCount,
            'kpi_results'      => $kpiResults,
        ];
    }

    // ═══════════════════════════════════════════════════════════════════
    // HELPERS — load weights for a product (company overrides or system defaults)
    // ═══════════════════════════════════════════════════════════════════

    private function getWeightsForProduct(Company $company, string $productType): array
    {
        $universal = $this->universalCriteria();
        $product   = $this->productCriteria()[$productType] ?? [];
        $allKeys   = array_merge(
            array_column($universal, 'key'),
            array_column($product,   'key')
        );
        $total     = count($allKeys);
        $defaultW  = $total > 0 ? round(100 / $total, 4) : 10;

        // Load company overrides
        $saved = CustomerCreditSetting::where('company_id', $company->id)
            ->where('product_type', $productType)
            ->pluck('weight', 'criterion_key')
            ->toArray();

        $weights = [];
        foreach ($allKeys as $key) {
            $weights[$key] = $saved[$key] ?? $defaultW;
        }
        return $weights;
    }

    private function getKpiDefaults(Company $company): array
    {
        $settings = CustomerCreditKpiSetting::where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->get();

        if ($settings->isEmpty()) {
            // Auto-seed defaults on first use
            $this->seedKpiDefaults($company);
            $settings = CustomerCreditKpiSetting::where('company_id', $company->id)
                ->where('is_active', true)
                ->orderBy('sort_order')
                ->get();
        }

        return $settings->toArray();
    }

    private function seedKpiDefaults(Company $company): void
    {
        foreach ($this->defaultKpiThresholds() as $d) {
            CustomerCreditKpiSetting::firstOrCreate(
                ['company_id' => $company->id, 'kpi_key' => $d['kpi_key']],
                array_merge($d, ['company_id' => $company->id])
            );
        }
    }

    // ═══════════════════════════════════════════════════════════════════
    // INDEX — load the tool page
    // ═══════════════════════════════════════════════════════════════════

    public function index(Company $company)
    {
        $this->authorizeCompany($company);

        $productTypes  = $company->product_types ?? [];
        $allProductCriteria = $this->productCriteria();

        // Build weights map for all active products
        $weightsByProduct = [];
        foreach ($productTypes as $pt) {
            $weightsByProduct[$pt] = $this->getWeightsForProduct($company, $pt);
        }

        $sessions = CustomerCreditSession::where('company_id', $company->id)
            ->with(['criterionScores', 'kpiChecks'])
            ->orderByDesc('created_at')
            ->get()
            ->map(fn($s) => $this->formatSession($s));

        return Inertia::render('Tools/CustomerCreditRating', [
            'company'            => $company,
            'productTypes'       => $productTypes,
            'universalCriteria'  => $this->universalCriteria(),
            'productCriteria'    => $allProductCriteria,
            'weightsByProduct'   => $weightsByProduct,
            'kpiDefaults'        => $this->getKpiDefaults($company),
            'sessions'           => $sessions,
            'gradeScale'         => $this->gradeScale(),
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════
    // CALCULATE (Run — no save)
    // ═══════════════════════════════════════════════════════════════════

    public function calculateAction(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'product_type'         => 'required|string',
            'criteria'             => 'required|array',
            'criteria.*.key'       => 'required|string',
            'criteria.*.weight'    => 'required|numeric|min:0|max:100',
            'criteria.*.score'     => 'required|numeric|min:1|max:5',
            'kpi_checks'           => 'present|array',
            'kpi_checks.*.kpi_key' => 'required|string',
            'kpi_checks.*.threshold_value'    => 'required|numeric',
            'kpi_checks.*.threshold_operator' => 'required|in:gte,lte',
            'kpi_checks.*.actual_value'       => 'nullable|numeric',
            'kpi_checks.*.threshold_overridden' => 'boolean',
        ]);

        $result = $this->calculate($data['criteria'], $data['kpi_checks']);

        return response()->json($result);
    }

    // ═══════════════════════════════════════════════════════════════════
    // SAVE
    // ═══════════════════════════════════════════════════════════════════

    public function save(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'session_name'         => 'required|string|max:255',
            'product_type'         => 'required|string',
            'criteria'             => 'required|array',
            'criteria.*.key'       => 'required|string',
            'criteria.*.layer'     => 'required|string',
            'criteria.*.weight'    => 'required|numeric|min:0|max:100',
            'criteria.*.score'     => 'required|numeric|min:1|max:5',
            'criteria.*.notes'     => 'nullable|string',
            'kpi_checks'           => 'present|array',
            'kpi_checks.*.kpi_key' => 'required|string',
            'kpi_checks.*.threshold_value'     => 'required|numeric',
            'kpi_checks.*.threshold_operator'  => 'required|in:gte,lte',
            'kpi_checks.*.actual_value'        => 'nullable|numeric',
            'kpi_checks.*.threshold_overridden'=> 'boolean',
        ]);

        $result = $this->calculate($data['criteria'], $data['kpi_checks']);

        $session = CustomerCreditSession::create([
            'company_id'      => $company->id,
            'user_id'         => auth()->id(),
            'session_name'    => $data['session_name'],
            'product_type'    => $data['product_type'],
            'overall_score'   => $result['overall_score'],
            'overall_grade'   => $result['overall_grade'],
            'recommendation'  => $result['recommendation'],
            'red_flags_count' => $result['red_flags_count'],
        ]);

        foreach ($data['criteria'] as $c) {
            CustomerCreditCriterionScore::create([
                'session_id'    => $session->id,
                'criterion_key' => $c['key'],
                'layer'         => $c['layer'],
                'score'         => (int) round($c['score']),
                'notes'         => $c['notes'] ?? null,
            ]);
        }

        foreach ($result['kpi_results'] as $kpi) {
            CustomerCreditKpiCheck::create([
                'session_id'           => $session->id,
                'kpi_key'              => $kpi['kpi_key'],
                'threshold_value'      => $kpi['threshold_value'],
                'threshold_operator'   => $kpi['threshold_operator'],
                'actual_value'         => $kpi['actual_value'],
                'passed'               => $kpi['passed'] ?? false,
                'threshold_overridden' => $kpi['threshold_overridden'],
            ]);
        }

        $session->load(['criterionScores', 'kpiChecks']);

        return response()->json([
            'success' => true,
            'session' => $this->formatSession($session),
        ]);
    }

    // ═══════════════════════════════════════════════════════════════════
    // LOAD SESSION (for history reload)
    // ═══════════════════════════════════════════════════════════════════

    public function loadSession(Company $company, int $sessionId)
    {
        $this->authorizeCompany($company);
        $session = CustomerCreditSession::where('id', $sessionId)
            ->where('company_id', $company->id)
            ->firstOrFail();

        $session->load(['criterionScores', 'kpiChecks']);
        return response()->json($this->formatSession($session));
    }

    // ═══════════════════════════════════════════════════════════════════
    // DELETE SESSION
    // ═══════════════════════════════════════════════════════════════════

    public function destroy(Company $company, int $sessionId)
    {
        $this->authorizeCompany($company);
        $session = CustomerCreditSession::where('id', $sessionId)
            ->where('company_id', $company->id)
            ->firstOrFail();

        $session->delete();
        return response()->json(['success' => true]);
    }

    // ═══════════════════════════════════════════════════════════════════
    // EXPORT (Excel)
    // ═══════════════════════════════════════════════════════════════════

    public function export(Company $company, int $sessionId)
    {
        $this->authorizeCompany($company);
        $session = CustomerCreditSession::where('id', $sessionId)
            ->where('company_id', $company->id)
            ->firstOrFail();

        $session->load(['criterionScores', 'kpiChecks']);
        $exporter = new \App\Exports\CustomerCreditRatingExporter($session, $company);
        return $exporter->download();
    }

    // ═══════════════════════════════════════════════════════════════════
    // SETTINGS — weights
    // ═══════════════════════════════════════════════════════════════════

    public function saveWeights(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'product_type'       => 'required|string',
            'weights'            => 'required|array',
            'weights.*.key'      => 'required|string',
            'weights.*.layer'    => 'required|string',
            'weights.*.weight'   => 'required|numeric|min:0|max:100',
        ]);

        foreach ($data['weights'] as $w) {
            CustomerCreditSetting::updateOrCreate(
                [
                    'company_id'   => $company->id,
                    'product_type' => $data['product_type'],
                    'criterion_key'=> $w['key'],
                ],
                [
                    'layer'  => $w['layer'],
                    'weight' => $w['weight'],
                ]
            );
        }

        return back()->with('success', 'Scorecard weights saved.');
    }

    // ─── KPI Settings ────────────────────────────────────────────────

    public function saveKpiSettings(Request $request, Company $company)
    {
        $this->authorizeCompany($company);

        $data = $request->validate([
            'kpis'                      => 'required|array',
            'kpis.*.kpi_key'            => 'required|string|max:100',
            'kpis.*.kpi_label'          => 'required|string|max:255',
            'kpis.*.threshold_operator' => 'required|in:gte,lte',
            'kpis.*.threshold_value'    => 'required|numeric',
            'kpis.*.unit'               => 'nullable|string|max:50',
            'kpis.*.is_active'          => 'boolean',
        ]);

        foreach ($data['kpis'] as $i => $kpi) {
            CustomerCreditKpiSetting::updateOrCreate(
                ['company_id' => $company->id, 'kpi_key' => $kpi['kpi_key']],
                [
                    'kpi_label'          => $kpi['kpi_label'],
                    'threshold_operator' => $kpi['threshold_operator'],
                    'threshold_value'    => $kpi['threshold_value'],
                    'unit'               => $kpi['unit'] ?? '',
                    'is_active'          => $kpi['is_active'] ?? true,
                    'sort_order'         => $i,
                ]
            );
        }

        return back()->with('success', 'KPI thresholds saved.');
    }

    // ═══════════════════════════════════════════════════════════════════
    // PRIVATE HELPERS
    // ═══════════════════════════════════════════════════════════════════

    private function formatSession(CustomerCreditSession $session): array
    {
        return [
            'id'              => (int) $session->id,
            'session_name'    => $session->session_name,
            'product_type'    => $session->product_type,
            'overall_score'   => (float) $session->overall_score,
            'overall_grade'   => $session->overall_grade,
            'recommendation'  => $session->recommendation,
            'red_flags_count' => $session->red_flags_count,
            'created_at'      => $session->created_at->format('d M Y, H:i'),
            'user_id'         => $session->user_id,
            'criteria_scores' => $session->criterionScores->map(fn($c) => [
                'criterion_key' => $c->criterion_key,
                'layer'         => $c->layer,
                'score'         => $c->score,
                'notes'         => $c->notes,
            ])->toArray(),
            'kpi_checks' => $session->kpiChecks->map(fn($k) => [
                'kpi_key'              => $k->kpi_key,
                'threshold_value'      => (float) $k->threshold_value,
                'threshold_operator'   => $k->threshold_operator,
                'actual_value'         => $k->actual_value !== null ? (float) $k->actual_value : null,
                'passed'               => $k->passed,
                'threshold_overridden' => $k->threshold_overridden,
            ])->toArray(),
        ];
    }

    private function gradeScale(): array
    {
        return [
            ['grade' => 'AAA', 'min' => 85, 'max' => 100, 'action' => 'Approve — Standard terms',              'color' => '#22c55e'],
            ['grade' => 'AA',  'min' => 75, 'max' => 84,  'action' => 'Approve — Minor conditions',            'color' => '#4ade80'],
            ['grade' => 'A',   'min' => 65, 'max' => 74,  'action' => 'Approve — With conditions',             'color' => '#a3e635'],
            ['grade' => 'BBB', 'min' => 55, 'max' => 64,  'action' => 'Conditional — Enhanced monitoring',     'color' => '#facc15'],
            ['grade' => 'BB',  'min' => 45, 'max' => 54,  'action' => 'Conditional — Strong collateral required','color' => '#fb923c'],
            ['grade' => 'B',   'min' => 35, 'max' => 44,  'action' => 'Reject — High risk',                    'color' => '#f87171'],
            ['grade' => 'D',   'min' => 0,  'max' => 34,  'action' => 'Reject — Unacceptable risk',            'color' => '#ef4444'],
        ];
    }

    private function authorizeCompany(Company $company): void
    {
        $user = auth()->user();
        if (!$user->is_super_admin && $user->company_id !== $company->id) {
            abort(403);
        }
    }
}