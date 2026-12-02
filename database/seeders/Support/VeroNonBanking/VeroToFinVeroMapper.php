<?php

namespace Database\Seeders\Support\VeroNonBanking;

use App\Support\StudyPeriod;
use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Translates one Vero Analysis non-banking study (fixture) into the request bodies that FinVero's OWN screens post,
 * section by section, so the seeded study is what a FinVero user would get by typing the same inputs.
 *
 * Pure: no database and no HTTP. The seeder sends these bodies to FinVero's controllers.
 *
 * Anything FinVero cannot represent exactly is recorded in approximations() with a code:
 *   IM-*  input-model difference (FinVero has no such input / a different rule)
 *   SL-*  seeder limitation or choice (labels, zero rows, values the UI would not offer)
 */
final class VeroToFinVeroMapper
{
    /** FinVero stream key (FinancialStudyController::store validation list order) => Vero `has_*` study flag */
    public const STREAM_FLAGS = [
        'leasing' => 'has_leasing',
        'direct_factoring' => 'has_direct_factoring',
        'reverse_factoring' => 'has_reverse_factoring',
        'ijara_mortgage' => 'has_ijara_mortgage',
        'portfolio_mortgage' => 'has_portfolio_mortgage',
        'consumer_finance' => 'has_consumer_finance',
        'securitization' => 'has_securitization',
        'micro_finance' => 'has_micro_finance',
    ];

    /** Vero `revenue_stream_type` of a securitized portfolio => FinVero SecuritizationController::ELIGIBLE_STREAMS */
    private const SECURITIZED_STREAMS = [
        'leasing' => 'leasing',
        'ijara' => 'ijara_mortgage',
        'portfolio-mortgage' => 'portfolio_mortgage',
        'microfinance' => 'micro_finance',
        'consumer-finance' => 'consumer_finance',
    ];

    /** Vero bank-margin group (general assumptions) => FinVero GeneralAssumptions.vue keys */
    private const MARGIN_KEYS = [
        'leasing' => ['margin_leasing'],
        'factoring' => ['margin_direct_factoring', 'margin_reverse_factoring'],
        'mortgage' => ['margin_ijara_mortgage', 'margin_portfolio_mortgage'],
        'microfinance' => ['margin_micro'],
        'consumer' => ['margin_consumer'],
    ];

    /** Margins Vero has no input for: GeneralAssumptions.vue defaults. */
    private const PAGE_DEFAULT_MARGINS = ['margin_sukuk' => 2, 'margin_sukuk_issuance' => 2, 'margin_securitization' => 2];

    /** Vero reverse-factoring category => FinVero payment structure (ReverseFactoringProjectionController::rfStructureParams). */
    public const RF_STRUCTURES = [
        'monthly-interest-and-principle' => 'm_interest_m_installment',
        'monthly-interest-and-quarterly-principle' => 'm_interest_q_installment',
        'quarterly-interest-and-principle' => 'q_interest_q_installment',
        'monthly-interest-and-semi-annually-principle' => 'm_interest_s_installment',
        'quarterly-interest-and-semi-annually-principle' => 'q_interest_s_installment',
        'semi-annually-interest-and-principle' => 's_interest_s_installment',
    ];

    /** LeasingProjection.vue category list, and Vero titles that only differ in wording. */
    private const LEASING_CATEGORIES = ['Real Estate', 'Commercial Vehicles', 'Urban Vehicles', 'Equipment', 'Medical Equipment', 'Manufacturing', 'Agriculture', 'Other'];
    private const LEASING_CATEGORY_ALIASES = ['commercial trucks' => 'Commercial Vehicles', 'others' => 'Other'];

    /** Tenors offered by DirectFactoringProjection.vue. */
    private const DF_UI_TENORS = [30, 45, 60, 90, 120, 150, 180, 270, 360];

    /** Vero expense / salary category => FinVero cost centre (CompanySettingsController allows these four). */
    public const COST_CENTRES = [
        'cost-of-service' => 'cost_of_service',
        'general-expense' => 'admin_general',
        'marketing-expense' => 'sales_marketing',
        'sales-expense' => 'sales_marketing',
        'other-operation-expense' => 'opex',
    ];

    public const EXPENSE_CATEGORY_NAMES = [
        'cost-of-service' => 'Cost Of Service',
        'general-expense' => 'General Expense',
        'marketing-expense' => 'Marketing Expense',
        'sales-expense' => 'Sales Expense',
        'other-operation-expense' => 'Other Operation Expense',
    ];

    /** Vero `percentage_of` => FinVero `pct_basis` (ExpensesAggregator::resolvePctBase). */
    private const PCT_BASIS = [
        'revenue' => 'pct_revenue',
        'outstanding' => 'pct_portfolio',
        'collection' => 'pct_collection',
        'contract' => 'pct_disbursement',
    ];

    private const CASH_POLICY = ['preset' => 'cash', 'tranches' => [['pct' => 100, 'days' => 0], ['pct' => 0, 'days' => 0], ['pct' => 0, 'days' => 0]]];

    private readonly array $study;
    private readonly int $years;
    private readonly int $months;
    private readonly int $calendarYears;
    private readonly CarbonImmutable $start;

    /** @var array<string, array{code:string, section:string, message:string, effect:string}> */
    private array $approximations = [];

    /**
     * @param array $fixture one database/seeders/data/vero_nonbanking/study_{id}.json
     * @param array $masters masters.json → companies[{vero company id}]
     * @param array $ids     FinVero ids of the company settings the seeder created:
     *                       titles[veroPositionId], departments[veroDepartmentId],
     *                       expense_items[veroExpenseNameId], expense_categories[veroCategory]
     */
    public function __construct(
        private readonly array $fixture,
        private readonly array $masters,
        private readonly array $ids = [],
    ) {
        $this->study = $fixture['studies'] ?? throw new InvalidArgumentException('Fixture has no study row.');
        $this->years = max(1, (int) $this->study['duration_in_years']);
        // Vero's study runs to December of its last year, as FinVero's since round 3 (App\Support\StudyPeriod)
        $this->months = StudyPeriod::monthsFor($this->study['study_start_date'], $this->years);
        // the yearly General Assumptions (profit distribution) run in calendar years, as Vero's and FinVero's pages
        $this->calendarYears = StudyPeriod::yearsFor($this->study['study_start_date'], $this->years);
        $this->start = CarbonImmutable::parse($this->study['study_start_date'])->startOfMonth();
    }

    public function months(): int
    {
        return $this->months;
    }

    /**
     * The study month of the operation start (0 = the study start), as FinVero's study takes it (study() above).
     * FinVero's pages lock the months before it and send 0 there (round 2); Vero's pages do not show them, but Vero
     * keeps what is stored in them (study 140: 5 cases per officer in January–August, with no product mix, so nothing
     * is lent). The bodies below send what FinVero's page would: 0 before the operation start.
     */
    public function operationStartIndex(): int
    {
        $date = $this->study['operation_start_date'] ?? null;
        if (! $date) {
            return 0;
        }
        $months = (int) $this->start->diffInMonths(CarbonImmutable::parse($date)->startOfMonth(), false);

        return $months > 0 && $months < $this->months ? $months : 0;
    }

    /** @param list<float|int> $monthly @return list<float|int> the same with the months before the operation start at 0 */
    private function withoutMonthsBeforeOperation(array $monthly): array
    {
        $operationStart = $this->operationStartIndex();
        foreach ($monthly as $i => $value) {
            if ($i < $operationStart) {
                $monthly[$i] = 0;
            }
        }

        return $monthly;
    }

    public function studyName(): string
    {
        return self::seededName($this->study);
    }

    /**
     * The FinVero name of a Vero study row. The comparison gate seeds every production study (round 2), and three names
     * repeat in a company (82 / 83, 126 / 127, 138 / 139): the Vero number keeps them apart. The four reference studies
     * keep their names.
     */
    public static function seededName(array $veroStudy): string
    {
        return (string) $veroStudy['name'].(getenv('VERO_FIXTURES_DIR') ? ' [Vero '.(int) $veroStudy['id'].']' : '');
    }

    /** FinVero stream keys of the study, in FinVero's canonical order. @return list<string> */
    public function revenueStreams(): array
    {
        return array_values(array_keys(array_filter(self::STREAM_FLAGS, fn (string $flag) => (int) ($this->study[$flag] ?? 0) === 1)));
    }

    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────
    //  Step 1 — "New study" form  (FinancialStudyController::store)
    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────

    public function studyForm(): array
    {
        $s = $this->study;
        $form = [
            'name' => $this->studyName(),
            'study_currency' => 'EGP',
            'study_type' => $this->years > 1 ? 'multiyear' : 'annual',
            'start_date' => $this->start->format('Y-m'),
            'duration_years' => $this->years,
            'corporate_tax_rate' => (float) $s['corporate_taxes_rate'],
            'salary_tax_rate' => (float) $s['salary_taxes_rate'],
            'social_insurance_rate' => (float) $s['social_insurance_rate'],
            'revenue_streams' => $this->revenueStreams(),
            'intro_paragraph' => '',
            'micro_mode' => 'all_branches',
            'micro_branches' => [],
            'submit_button' => 'save',
        ];

        // (IM-OPSTART gone in phase 6: FinVero's study takes the operation start, as Vero.)
        $operationStart = CarbonImmutable::parse($s['operation_start_date'])->startOfMonth();
        if ($operationStart->greaterThan($this->start)) {
            $form['operation_start_date'] = $operationStart->format('Y-m');
        }

        if ($this->years > 2) {
            $multipliers = [
                'revenues' => (float) $s['revenue_multiplier'],
                'ebitda' => (float) $s['ebitda_multiplier'],
                'equity' => (float) $s['shareholder_equity_multiplier'],
            ];
            $used = array_filter($multipliers, fn ($v) => $v > 0) ?: ['equity' => 0.0];
            $weights = array_fill_keys(array_keys($multipliers), 0.0);
            foreach (array_keys($used) as $key) {
                $weights[$key] = round(100 / count($used), 2);
            }
            $weights[array_key_last($used)] += 100 - array_sum($weights);

            $form += [
                'revenues_multiplier' => $multipliers['revenues'],
                'revenues_multiplier_weight' => $weights['revenues'],
                'ebitda_multiplier' => $multipliers['ebitda'],
                'ebitda_multiplier_weight' => $weights['ebitda'],
                'equity_multiplier' => $multipliers['equity'],
                'equity_multiplier_weight' => $weights['equity'],
                'cost_of_equity_pct' => (float) $s['cost_of_equity_rate'],
                'perpetual_growth_rate_pct' => (float) $s['perpetual_growth_rate'],
            ];
            $this->note('SL-VAL', 'study', 'Vero has no valuation weights; FinVero requires them for studies over 2 years, so the used multipliers share 100%.',
                'Valuation page only, no effect on the statements.');
        }

        return $form;
    }

    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────
    //  Step 2 — General assumptions  (saveGeneralAssumptionsStep; same body as GeneralAssumptions.vue submitForm)
    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────

    public function generalAssumptions(): array
    {
        $g = $this->fixture['general_and_reserve_assumptions'] ?? [];

        $lending = $this->repeatLastValue($g['cbe_lending_corridor_rates'] ?? null);
        $base = array_key_exists('cbe_base_lending_corridor_rates', $g) && $g['cbe_base_lending_corridor_rates'] !== null
            ? $this->repeatLastValue($g['cbe_base_lending_corridor_rates'])
            : $lending;
        $changes = array_map(fn (float $l, float $b) => round($l - $b, 6), $lending, $base);

        $ga = [
            'reserve' => [
                'legal_reserve_rate' => (float) ($g['legal_reserve_rate'] ?? 0),
                'max_legal_reserve' => (float) ($g['max_legal_reserve_rate'] ?? 0),
                'fra_reserve_rate' => (float) ($g['financial_regulatory_authority_rate'] ?? 0),
                'max_fra_reserve' => (float) ($g['max_financial_regulatory_authority_rate'] ?? 0),
            ],
            'profit_employee_share' => $this->yearly($g['employee_profit_share_rates'] ?? null),
            'profit_bod_share' => $this->yearly($g['border_of_directors_profit_share_rates'] ?? null),
            'profit_first_dividend' => $this->yearly($g['shareholders_first_dividend_portions'] ?? null),
            'profit_dividend_payout' => $this->yearly($g['shareholders_dividend_payout_ratios'] ?? null),
            'profit_dividend_type' => $this->dividendTypes($g['shareholders_dividend_in_cash_or_shares'] ?? null),
            'profit_mixed_cash_pct' => array_fill(0, $this->calendarYears, 50),
            'profit_mixed_shares_pct' => array_fill(0, $this->calendarYears, 50),
            'cbe_corridor' => $base,
            'cbe_changes' => $changes,
        ];
        foreach (self::MARGIN_KEYS as $group => $keys) {
            foreach ($keys as $key) {
                $ga[$key] = $this->bankMargins($group);
            }
        }
        foreach (self::PAGE_DEFAULT_MARGINS as $key => $default) {
            $ga[$key] = array_fill(0, $this->months, $default);
        }
        $ga['odas_margin'] = $this->repeatLastValue($g['odas_bank_lending_margin_rates'] ?? null);
        // not carried (Vero reads the surplus credit rate and the cash policy of a month with nothing saved as 0)
        $ga['credit_interest'] = $this->monthly($g['credit_interest_rate_for_surplus_cash'] ?? null);
        $ga['cash'] = ['disbursement_of' => $this->nextMonths($g['from_dispersement_of'] ?? null), 'costs_of' => $this->nextMonths($g['to_cover_cost'] ?? null)];
        $ga['cash_disbursement'] = $this->monthly($g['from_dispersement_of_rates'] ?? null);
        $ga['cash_costs'] = $this->monthly($g['to_cover_cost_rates'] ?? null);
        $ga['cash_fixed'] = $this->monthly($g['min_cash_balances'] ?? null);
        $ga['general_assumptions_complete'] = true;
        $ga['writeup'] = ['text' => '', 'lang' => 'en'];
        // a new company buys a per-employee asset for its month-0 staff too; an existing one has them already (phase 6)
        $ga['new_company'] = ($this->study['company_nature'] ?? 'new') !== 'existing';
        // (IM-RESERVE gone in phase 5: Vero posts the reserves and the profit distribution with FinVero's formula.)

        return $ga;
    }

    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────
    //  Revenue streams (each: LeasingProjectionController::save etc. with the body of its Vue page)
    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────

    public function leasingRows(): array
    {
        $rows = [];
        $rates = $this->streamRates('leasing');
        $lendingRate = $this->lendingRates('leasing');
        $titles = array_column($this->masters['leasing_categories'] ?? [], 'title', 'id');

        foreach ($this->fixture['leasing_revenue_stream_breakdowns'] ?? [] as $r) {
            $amounts = $this->monthly($r['monthly_loan_amounts'] ?? $r['loan_amounts'] ?? null);
            if (array_sum($amounts) <= 0) {
                $this->noteZeroRow('leasing');
                continue;
            }
            $rows[] = [
                'investing_category' => $this->leasingCategory($this->translated($titles[$r['category_id']] ?? null)),
                'loan_nature' => $this->loanNature($r['loan_nature'] ?? null),
                'loan_type' => $this->loanType($r['loan_type'] ?? null),
                'installment_interval' => $this->interval($r['installment_interval'] ?? null),
                'tenor_months' => (int) $r['tenor'],
                'grace_months' => (int) ($r['grace_period'] ?? 0),
                'spread_rate' => (float) $r['margin_rate'],
                'disbursement_month' => null,
                'installment_interval_step' => $this->stepInterval($r['step_interval'] ?? null),
                'step_pct' => (float) ($r['step_up'] ?? 0) - (float) ($r['step_down'] ?? 0),
                'portfolio_by_year' => $amounts,
                'admin_fee_monthly' => $rates['admin'],
                'ecl_rate_monthly' => $rates['ecl'],
                'funding_equity_pct' => $rates['equity'],
                'funding_loans_pct' => $rates['loans'],
                'funding_loans_rate' => $lendingRate,
            ];
        }

        return $rows;
    }

    public function directFactoringRows(): array
    {
        $rows = [];
        $rates = $this->streamRates('direct-factoring');
        $lendingRate = $this->lendingRates('factoring');

        foreach ($this->fixture['direct_factoring_breakdowns'] ?? [] as $r) {
            // Vero `loan_amounts` is the FACE value of the invoices; `monthly_loan_amounts` is Vero's net advance.
            $face = $this->monthly($r['loan_amounts'] ?? null);
            if (array_sum($face) <= 0) {
                $this->noteZeroRow('direct factoring');
                continue;
            }
            $days = (int) $r['category'];
            if (! in_array($days, self::DF_UI_TENORS, true)) {
                $this->note('SL-DF-TENOR', 'direct factoring', "Vero tenor bucket {$days} days is not in FinVero's tenor list (the controller accepts it).", 'No numeric effect; the page would not offer this value.');
            }
            $rows[] = [
                'investing_category' => "DF {$days} days",
                'funding_mode' => 'bridge',
                'invoice_tenor_days' => $days,
                'spread_rate' => (float) $r['margin_rate'],
                'face_value_monthly' => $face,
                'admin_fee_monthly' => $rates['admin'],
                'ecl_rate_monthly' => $rates['ecl'],
                'funding_equity_pct' => $rates['equity'],
                'funding_loans_pct' => $rates['loans'],
                'funding_loans_rate' => $lendingRate,
            ];
        }

        return $rows;
    }

    public function reverseFactoringRows(): array
    {
        $rows = [];
        $rates = $this->streamRates('reverse-factoring');
        $lendingRate = $this->lendingRates('factoring');

        foreach ($this->fixture['reverse_factoring_breakdowns'] ?? [] as $r) {
            $amounts = $this->monthly($r['monthly_loan_amounts'] ?? $r['loan_amounts'] ?? null);
            if (array_sum($amounts) <= 0) {
                $this->noteZeroRow('reverse factoring');
                continue;
            }
            $structure = self::RF_STRUCTURES[$r['category']] ?? throw new InvalidArgumentException("Unknown Vero reverse-factoring structure '{$r['category']}'.");
            $rows[] = [
                'client_name' => ucwords(str_replace('-', ' ', (string) $r['category'])),
                'tenor_months' => (int) round((float) $r['tenor']),
                'spread_rate' => (float) $r['margin_rate'],
                'admin_fee_pct' => $rates['admin'][0] ?? 0,
                'payment_structure' => $structure,
                'portfolio_by_year' => $amounts,
                'admin_fee_monthly' => $rates['admin'],
                'ecl_rate_monthly' => $rates['ecl'],
                'funding_equity_pct' => $rates['equity'],
                'funding_loans_pct' => $rates['loans'],
                'funding_loans_rate' => $lendingRate,
            ];
        }

        return $rows;
    }

    public function ijaraRows(): array
    {
        $rows = [];
        $rates = $this->streamRates('ijara');
        $lendingRate = $this->lendingRates('mortgage');

        foreach ($this->fixture['ijara_mortgage_breakdowns'] ?? [] as $r) {
            $amounts = $this->monthly($r['monthly_loan_amounts'] ?? $r['loan_amounts'] ?? null);
            if (array_sum($amounts) <= 0) {
                $this->noteZeroRow('ijara');
                continue;
            }
            $rows[] = [
                'property_type' => 'Residential',
                'loan_nature' => 'fixed_at_end',
                'loan_type' => 'normal',
                'installment_interval' => $this->interval($r['installment_interval'] ?? null),
                'tenor_months' => (int) round((float) $r['tenor']),
                'grace_months' => (int) ($r['grace_period'] ?? 0),
                'spread_rate' => (float) $r['margin_rate'],
                'installment_interval_step' => 'annual',
                'step_pct' => 0,
                'portfolio_by_year' => $amounts,
                'admin_fee_monthly' => $rates['admin'],
                'ecl_rate_monthly' => $rates['ecl'],
                'funding_equity_pct' => $rates['equity'],
                'funding_loans_pct' => $rates['loans'],
                'funding_loans_rate' => $lendingRate,
            ];
        }
        if ($rows) {
            $this->note('SL-LABEL', 'ijara', 'Vero ijara rows have no property type; FinVero\'s page default "Residential" is used.', 'Label only.');
        }

        return $rows;
    }

    public function portfolioMortgageRows(): array
    {
        // the stream can be on with its page never saved (Vero study 150): no purchase and no rates, nothing to post
        if (empty($this->fixture['portfolio_mortgage_revenue_projection_by_categories'])) {
            return [];
        }

        $rows = [];
        $rates = $this->streamRates('portfolio-mortgage');
        $lendingRate = $this->lendingRates('mortgage');

        foreach ($this->fixture['portfolio_mortgage_revenue_projection_by_categories'] ?? [] as $cat) {
            // One Vero purchase occurrence (face value of the cheque portfolio bought that month) = one FinVero row.
            $face = $this->monthly($cat['portfolio_mortgage_transactions_projections'] ?? null);
            $tenor = (int) $cat['portfolio_mortgage_duration'] * 12;
            foreach ($face as $month => $amount) {
                if ($amount <= 0) {
                    continue;
                }
                $rows[] = [
                    'portfolio_name' => 'Purchase '.$this->ym($month),
                    'total_face_value' => $amount,
                    'tenor_months' => $tenor,
                    'spread_rate' => (float) $cat['margin_rate'],
                    'purchase_month' => $month,
                    'admin_fee_monthly' => $rates['admin'],
                    'ecl_rate_monthly' => $rates['ecl'],
                    'funding_equity_pct' => $rates['equity'],
                    'funding_loans_pct' => $rates['loans'],
                    'funding_loans_rate' => $lendingRate,
                ];
            }
        }

        return $rows;
    }

    /** MicrofinanceProjectionController::save — body of MicrofinanceProjection.vue buildPayload(). */
    public function microfinanceSave(): array
    {
        $rates = $this->streamRates('microfinance');
        $titles = array_column($this->masters['microfinance_products'] ?? [], 'title', 'id');

        $officers = [];
        foreach ($this->fixture['microfinance_loan_officers_cases_projects'] ?? [] as $o) {
            if (($o['type'] ?? '') !== 'all-branches') {
                continue;   // the new branches' officers: microfinanceNewBranches()
            }
            $existing = (int) ($o['existing_count'] ?? 0);
            // Vero repeats the last value of the cases to the study end (MicrofinanceLoanOfficerCasesProjection saving)
            $existingCases = $this->withoutMonthsBeforeOperation($this->repeatLastValue($o['existing_cases'] ?? null));
            $hiring = $this->withoutMonthsBeforeOperation($this->monthly($o['hiring'] ?? null));
            $rampUp = $this->repeatLastValue($o['new_cases'] ?? null);
            if ($existing > 0 && array_sum($existingCases) > 0) {
                $officers[] = ['title' => 'Loan Officer', 'net_salary' => 0, 'initial_count' => $existing, 'hiring' => array_fill(0, $this->months, 0), 'cases' => $existingCases];
            }
            // Round 2: Vero's new-officer cases are a ramp-up from the hire (new_cases[i] in the i-th month after it), one
            // curve for every hiring month: 70 hired in April with 2, 3, 4, 5 … cases work 140 cases in April and 210 in
            // May. A FinVero position has one case load per calendar month, so each hiring month is a position of its
            // own, its cases the curve from its month. (One position for all of them read the curve as calendar months:
            // study 110 lent 1,783 million instead of 1,705.)
            if (array_sum($rampUp) > 0) {
                foreach ($hiring as $hireMonth => $hired) {
                    if ($hired <= 0) {
                        continue;
                    }
                    $cases = array_fill(0, $this->months, 0.0);
                    for ($month = $hireMonth; $month < $this->months; $month++) {
                        $cases[$month] = $rampUp[$month - $hireMonth];
                    }
                    $officerHiring = array_fill(0, $this->months, 0);
                    $officerHiring[$hireMonth] = (int) $hired;
                    $officers[] = ['title' => 'Loan Officer (hired '.$this->ym($hireMonth).')', 'net_salary' => 0, 'initial_count' => 0, 'hiring' => $officerHiring, 'cases' => $cases];
                }
            }
        }

        $rows = [];
        foreach ($this->fixture['microfinance_product_sales_projects'] ?? [] as $p) {
            $mix = $this->monthly($p['product_mixes'] ?? $p['monthly_product_mixes'] ?? null);
            if (($p['type'] ?? '') !== 'all-branches') {
                continue;   // the new branches' products: microfinanceNewBranches()
            }
            if (array_sum($mix) <= 0) {
                $this->noteZeroRow('microfinance');
                continue;
            }
            $rows[] = $this->microfinanceProductRow($p, $titles);
        }
        // (IM-MF-FLAT gone in phase 4: FinVero prices microfinance as Vero, the flat rate all-in with the setup fee.)

        return [
            'scope_type' => 'all_branches',
            'existing_branches_count' => (int) ($this->study['existing_branches_counts'] ?? 0),
            'admin_fee_monthly' => $rates['admin'],
            'ecl_rate_monthly' => $rates['ecl'],
            'rows' => $rows,
            'manpower' => [],
            'loan_officers' => $officers,
            'branch_expenses' => [],
        ];
    }

    /** One product row of the microfinance pages (existing and new branches) from a Vero product sales project. */
    private function microfinanceProductRow(array $p, array $titles): array
    {
        $avg = array_key_exists('monthly_amounts', $p) && is_array($p['monthly_amounts'])
            ? $this->monthly($p['monthly_amounts'])
            : array_fill(0, $this->months, (float) ($p['avg_amount'] ?? 0));

        return [
            'product_name' => $this->translated($titles[$p['microfinance_product_id']] ?? null) ?? 'Product '.$p['microfinance_product_id'],
            'tenor_months' => (int) $p['tenor'],
            'grace_months' => 0,
            'early_payment_installments_count' => (int) ($p['early_payment_installment_counts'] ?? 0),
            'funded_by' => $this->fundedBy($p['funded_by'] ?? null),
            'flat_rate_monthly' => $this->repeatLastValue($p['flat_rates'] ?? null),
            'product_mix_monthly' => $this->monthly($p['product_mixes'] ?? $p['monthly_product_mixes'] ?? null),
            'avg_amount_monthly' => $avg,
            'setup_fee_rate_monthly' => $this->repeatLastValue($p['fees_rates'] ?? null),
            'setup_fee_duration_monthly' => $this->repeatLastValue($p['setup_fees_durations'] ?? null),
        ];
    }

    /**
     * Vero's new-branch openings: the study month a batch starts, the month it operates, and its branches.
     *
     * @return list<array{start: int, operation: int, branches: int}>
     */
    private function newBranchOpenings(): array
    {
        $openings = [];
        foreach ($this->fixture['new_branch_microfinance_opening_projections'] ?? [] as $o) {
            $openings[] = [
                'start' => (int) ($o['start_date'] ?? 0),
                'operation' => (int) ($o['operation_date'] ?? $o['start_date'] ?? 0),
                'branches' => (int) ($o['counts'] ?? 0),
            ];
        }

        return $openings;
    }

    /**
     * MicrofinanceProjectionController::newBranchesSave — body of MicrofinanceNewBranches.vue (round 2: found with
     * study 109 among all production studies; the new branches were not seeded, 361 million of loans missing).
     * Vero's new-branch officers are a template per branch: hiring[h] officers h months after the batch operates, each
     * working new_cases[i] cases i months after the hire, times the batch's branches (MicrofinanceLoanOfficerCasesProjection
     * saving). As for the existing branches, each (batch, hiring month) is a FinVero position of its own.
     * Example: 15 branches operating in May, 7 hired per branch in their first month with 2, 3, 4, 5 … cases → 105
     * officers from May working 210 cases in May and 315 in June.
     *
     * @return array<string, mixed>|null null when the study has no new branches
     */
    public function microfinanceNewBranches(): ?array
    {
        $titles = array_column($this->masters['microfinance_products'] ?? [], 'title', 'id');
        $openings = $this->newBranchOpenings();
        $hiring = [];
        $cases = [];
        foreach ($this->fixture['microfinance_loan_officers_cases_projects'] ?? [] as $o) {
            if (($o['type'] ?? '') !== 'new-branches') {
                continue;
            }
            $template = $this->monthly($o['hiring'] ?? null);
            $rampUp = $this->repeatLastValue($o['new_cases'] ?? null);
            if (array_sum($rampUp) <= 0) {
                continue;
            }
            foreach ($openings as $opening) {
                foreach ($template as $afterOperation => $perBranch) {
                    $hireMonth = $afterOperation + $opening['operation'];
                    if ($perBranch <= 0 || $opening['branches'] <= 0 || $hireMonth >= $this->months) {
                        continue;
                    }
                    $title = 'Loan Officer (new branches, hired '.$this->ym($hireMonth).')';
                    $officerHiring = array_fill(0, $this->months, 0);
                    $officerHiring[$hireMonth] = (int) round($perBranch * $opening['branches']);
                    $officerCases = array_fill(0, $this->months, 0.0);
                    for ($month = $hireMonth; $month < $this->months; $month++) {
                        $officerCases[$month] = $rampUp[$month - $hireMonth];
                    }
                    $hiring[] = ['title' => $title, 'position' => $title, 'net_salary' => 0, 'initial_count' => 0, 'hiring_by_month' => $officerHiring];
                    $cases[] = ['position' => $title, 'cases_by_month' => $officerCases];
                }
            }
        }
        $products = [];
        foreach ($this->fixture['microfinance_product_sales_projects'] ?? [] as $p) {
            if (($p['type'] ?? '') === 'new-branches' && array_sum($this->monthly($p['product_mixes'] ?? $p['monthly_product_mixes'] ?? null)) > 0) {
                $products[] = $this->microfinanceProductRow($p, $titles);
            }
        }
        // a batch of 0 branches lends nothing (16 production studies have one): the page is left unsaved, as before
        if (array_sum(array_column($openings, 'branches')) <= 0) {
            return null;
        }

        return [
            'branch_openings' => array_map(fn (array $o) => ['start_date' => $this->ym($o['start']), 'operation_date' => $this->ym($o['operation']), 'count' => $o['branches']], $openings),
            'manpower_hiring' => [],
            'new_loan_officers_hiring' => $hiring,
            'new_loan_officers_cases' => $cases,
            'branch_expenses' => [],
            'product_mix_config' => $products,
        ];
    }

    /**
     * SecuritizationController::save — the portfolios Vero securitizes (round 2: found with study 87, the only production
     * study with one; it was not seeded, so FinVero kept the 6.4 million sold in September 2025). Each Vero row sells the
     * loans of one stream disbursed in one month, in another month: the same fields as FinVero's page.
     *
     * @return list<array<string, mixed>>
     */
    public function securitizationRows(): array
    {
        $rows = [];
        foreach ($this->fixture['securitizations'] ?? [] as $s) {
            $type = (string) ($s['revenue_stream_type'] ?? '');
            $rows[] = [
                'revenue_stream' => self::SECURITIZED_STREAMS[$type] ?? throw new InvalidArgumentException("Vero securitizes '{$type}', which FinVero cannot securitize."),
                'disbursement_date' => $this->ym((int) $s['disbursement_date']),
                'securitization_date' => $this->ym((int) $s['securitization_date']).'-01',   // a DATE column, as the page posts it
                'annual_discount_rate' => (float) $s['discount_rate'],
                'collection_revenue_rate' => (float) $s['collection_revenue_rate'],
                'mtl_early_settlement_rate' => (float) $s['early_settlements_expense_rate'],
                'securitization_expense' => (float) $s['expense_amount'],
            ];
        }

        return $rows;
    }

    /** MicrofinanceProjectionController::fundingSave — body of MicrofinanceFunding.vue buildPayload(). */
    public function microfinanceFunding(): array
    {
        $row = $this->rateRow('microfinance');
        $equity = is_array($row['equity_funding_rates'] ?? null) ? $row['equity_funding_rates'] : [];
        $odaEquity = $this->repeatLastValue($equity['by-odas'] ?? null);
        $mtlEquity = array_key_exists('by-mtls', $equity) ? $this->repeatLastValue($equity['by-mtls']) : array_fill(0, $this->months, 20.0);
        $corridor = $this->repeatLastValue(($this->fixture['general_and_reserve_assumptions'] ?? [])['cbe_lending_corridor_rates'] ?? null);
        $odaMargin = $this->repeatLastValue(($this->fixture['general_and_reserve_assumptions'] ?? [])['odas_bank_lending_margin_rates'] ?? null);
        $mfMargin = $this->bankMargins('microfinance');

        return ['funding' => [
            'oda_equity_pct' => $odaEquity,
            'oda_oda_pct' => array_map(fn ($e) => max(0, 100 - $e), $odaEquity),
            'oda_rate' => array_map(fn ($c, $m) => $c + $m, $corridor, $odaMargin),
            'mtl_equity_pct' => $mtlEquity,
            'mtl_loans_pct' => array_map(fn ($e) => max(0, 100 - $e), $mtlEquity),
            'mtl_loans_rate' => array_map(fn ($c, $m) => $c + $m, $corridor, $mfMargin),
        ]];
    }

    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────
    //  Manpower (ManpowerProjectionController::save)
    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────

    public function manpowerRows(): array
    {
        $positions = array_column($this->masters['positions'] ?? [], null, 'id');
        $departments = array_column($this->masters['departments'] ?? [], null, 'id');
        $increase = $this->uniformValue($this->fixture['general_and_reserve_assumptions']['salaries_annual_increase_rates'] ?? null) ?? 0.0;
        $rows = [];

        foreach ($this->fixture['manpowers'] ?? [] as $r) {
            $position = $positions[(int) $r['position_id']] ?? throw new InvalidArgumentException("Position {$r['position_id']} missing from masters.json.");
            $department = $departments[(int) $position['department_id']] ?? throw new InvalidArgumentException("Department {$position['department_id']} missing from masters.json.");
            $counts = $this->headcount($r);
            if (max($counts) <= 0) {
                $this->noteZeroRow('manpower');
                continue;
            }

            $annual = [];
            // every 12-month block after year 2 the study has, the last one possibly short (round 3: a study ends in
            // December of its last year, so a July study of 2 years has 30 months; it counted the duration's years)
            for ($year = 2; $year * 12 < $this->months; $year++) {
                $slice = array_slice($counts, $year * 12, 12);
                if (count(array_unique($slice)) > 1) {
                    $this->note('IM-HC-ANNUAL', 'manpower', 'FinVero holds one headcount per year from year 3; Vero changes it within the year.', 'Salary cost of that year differs.');
                }
                $annual[] = end($slice);
            }

            $rows[] = [
                'manpower_title_id' => $this->ids['titles'][(int) $position['id']] ?? null,
                'manpower_dept_id' => $this->ids['departments'][(int) $department['id']] ?? null,
                'title_name' => (string) $position['name'],
                'department_name' => (string) $department['name'],
                'net_salary' => (float) $r['monthly_net_salary'],
                'salary_taxes_pct' => (float) $this->study['salary_taxes_rate'],
                'social_insurance_pct' => (float) $this->study['social_insurance_rate'],
                'annual_increase_pct' => $increase,
                'y1_count' => array_slice($counts, 0, 12),
                // year 2 on the page always has 12 cells; a short year 2 (a July study of 1 year has 6 months of it)
                // keeps its last headcount in the cells after the study's end
                'y2_count' => $this->months > 12 ? array_pad(array_slice($counts, 12, 12), 12, $counts[$this->months - 1]) : array_fill(0, 12, 0),
                'annual_count' => $annual,
                // the staff already there when the study starts: no per-employee asset is bought for them (phase 6)
                'existing_count' => (int) ($r['existing_count'] ?? 0),
            ];
        }

        // (IM-SAL gone in phase 4: FinVero grosses salaries up as Vero does, net ÷ (1 − tax − social insurance).)

        return $rows;
    }

    /** Headcount by study month: existing count + cumulative hires (Vero Study::recalculateManpower rule). @return list<int> */
    public function headcount(array $manpowerRow): array
    {
        $hiring = $this->monthly($manpowerRow['hiring_counts'] ?? null);
        // round 2: a new-branches position is a template per branch (Mth-i from each batch's start), as its page saves
        // it and as Vero recalculates it (Study::newBranchesHiringCounts): i months after a batch starts, × its branches
        if (($manpowerRow['type'] ?? '') === 'new-branches') {
            $template = $hiring;
            $hiring = array_fill(0, $this->months, 0.0);
            foreach ($this->newBranchOpenings() as $opening) {
                foreach ($template as $fromStart => $perBranch) {
                    $month = $fromStart + $opening['start'];
                    if ($month < $this->months) {
                        $hiring[$month] += $perBranch * $opening['branches'];
                    }
                }
            }
        }
        $count = (int) ($manpowerRow['existing_count'] ?? 0);
        $out = [];
        foreach ($hiring as $hires) {
            $count += (int) $hires;
            $out[] = $count;
        }

        return $out;
    }

    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────
    //  Expenses (saveExpensesStep; row shape of ExpensesProjection.vue makeRow / buildPayload)
    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────

    public function expensesData(): array
    {
        $names = array_column($this->masters['expense_names'] ?? [], null, 'id');
        $activeStreams = $this->revenueStreams();
        $out = [];

        foreach ($this->fixture['expenses'] ?? [] as $e) {
            $category = (string) $e['expense_category'];
            $name = $names[(int) $e['expense_name_id']]['name'] ?? (self::EXPENSE_CATEGORY_NAMES[$category] ?? 'Expense');
            $row = [
                'tab_type' => 'fixed_recurring',
                'expense_category_id' => $this->ids['expense_categories'][$category] ?? null,
                'expense_item_id' => $this->ids['expense_items'][(int) $e['expense_name_id']] ?? null,
                'amount' => 0,
                'rate' => 0,
                'annual_increase_pct' => 0,
                'start_date' => $this->ym((int) $e['start_date']),
                'end_date' => $this->ym(min($this->months - 1, (int) ($e['end_date'] ?? $this->months - 1))),
                'frequency' => 'monthly',
                'amortization_months' => 12,
                'payment_policy' => self::CASH_POLICY,
                'pct_basis' => 'pct_revenue',
                'applied_streams' => [],
                'applied_products' => [],
                'applied_departments' => [],
                'applied_titles' => [],
                '_label' => (string) $name,
            ];

            switch ($e['relation_name']) {
                case 'fixed_monthly_repeating_amount':
                    $row['amount'] = (float) $e['amount'];
                    $row = $this->increase($row, $e);
                    break;
                case 'one_time_expense':
                    $row['tab_type'] = 'one_time';
                    $row['amount'] = (float) $e['amount'];
                    $row['amortization_months'] = max(1, (int) ($e['amortization_months'] ?? 1));
                    break;
                case 'percentage_of_sales':
                    $row['tab_type'] = 'percentage';
                    $row['rate'] = (float) $e['monthly_percentage'];
                    $row['pct_basis'] = self::PCT_BASIS[$e['percentage_of']] ?? throw new InvalidArgumentException("Unknown Vero percentage base '{$e['percentage_of']}'.");
                    $row['applied_streams'] = $this->appliedStreams($e['revenue_stream_type'] ?? null, $activeStreams);
                    break;
                case 'cost_per_unit':
                    $row['tab_type'] = 'percentage';
                    $row['pct_basis'] = 'cost_per_contract';
                    $row['rate'] = (float) $e['monthly_cost_of_unit'];
                    $row = $this->increase($row, $e);
                    $row['applied_streams'] = $this->appliedStreams($e['revenue_stream_type'] ?? null, $activeStreams);
                    break;
                case 'expense_per_employee':
                    $row['tab_type'] = 'per_employee';
                    $row['amount'] = (float) $e['monthly_cost_of_unit'];
                    $row = $this->increase($row, $e);
                    break;
                default:
                    throw new InvalidArgumentException("Unknown Vero expense type '{$e['relation_name']}'.");
            }

            if ((float) $row['amount'] === 0.0 && (float) $row['rate'] === 0.0) {
                $this->noteZeroRow('expenses');
                continue;
            }
            // round 2: FinVero pays the invoice by the expense's terms and books its VAT and withholding as Vero (3.3)
            $row['payment_policy'] = $this->paymentPolicy($e['payment_terms'] ?? 'cash', $e['custom_collection_policy'] ?? null, $name);
            $row['vat_rate'] = (float) ($e['vat_rate'] ?? 0);
            $row['is_deductible'] = (bool) ($e['is_deductible'] ?? false);
            $row['withhold_tax_rate'] = (float) ($e['withhold_tax_rate'] ?? 0);
            // (IM-PCT-REV gone in phase 6: FinVero's "% of revenue" base is the streams' interest revenue, as Vero.)
            // FinVero counts a contract per row and month with an amount for leasing, RF, ijara, DF and PM, as Vero (fix M1);
            // its microfinance and consumer-finance counts come from their own pages
            if ($e['relation_name'] === 'cost_per_unit' && array_intersect($row['applied_streams'] ?: $activeStreams, ['micro_finance', 'consumer_finance'])) {
                $this->note('IM-CONTRACT', 'expenses', 'Vero counts microfinance / consumer-finance "contracts" from its loan rows; FinVero from the new loans its pages report.',
                    'Number of contracts, hence this expense, may differ for those streams.');
            }

            $out[] = $row;
        }

        return $out;
    }

    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────
    //  Fixed assets (fixedAssetsGeneralSave / fixedAssetsPerEmployeeSave; shapes of the two Vue pages)
    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────

    public function fixedAssetsGeneral(): array
    {
        $names = array_column($this->masters['fixed_asset_names'] ?? [], 'name', 'id');
        $assets = [];
        foreach ($this->fixture['fixed_assets'] ?? [] as $fa) {
            if (($fa['type'] ?? '') !== 'ffe') {
                if (($fa['type'] ?? '') === 'new-branch' && (float) ($fa['ffe_item_cost'] ?? 0) > 0) {
                    $this->note('IM-FA-BRANCH', 'fixed assets', 'Vero new-branch fixed assets are not seeded.', 'Capex and depreciation of new branches would be missing.');
                }
                continue;
            }
            $unit = (float) $fa['ffe_item_cost'];
            foreach ($this->monthly($fa['ffe_counts'] ?? null) as $month => $count) {
                if ($count <= 0 || $unit <= 0) {
                    continue;
                }
                $assets[] = [
                    'asset_name' => (string) ($names[$fa['name_id']] ?? 'Fixed Asset'),
                    'count' => (int) $count,
                    'unit_amount' => $unit,
                    'unit_amount_increase_pct' => (float) ($fa['cost_annual_increase_rate'] ?? 0),
                    'total' => $count * $unit,
                    'depreciation_duration' => (int) $fa['depreciation_duration'],
                    'start_date' => $this->ym($month),
                    'end_date' => '',
                    'admin_dep_pct' => 0,
                    'cos_dep_pct' => 100,
                    'product_allocation' => [],
                    'alloc_mode' => 'revenue',
                    'replacement_cost_pct' => (float) ($fa['replacement_cost_rate'] ?? 0),
                    'replacement_interval' => ((int) ($fa['replacement_interval'] ?? 5)).'y',
                    'payment_term' => 'cash',
                    'installment_config' => null,
                    'custom_payment' => null,
                    'equity_pct' => 100,
                    'debt_pct' => 0,
                    'interest_pct' => 0,
                    'grace_months' => 0,
                    'tenor_months' => 0,
                ];
            }
            $this->noteAssetExtras($fa, (string) ($names[$fa['name_id']] ?? 'Fixed Asset'));
        }

        return $assets;
    }

    public function perEmployeeAssets(): array
    {
        $names = array_column($this->masters['fixed_asset_names'] ?? [], 'name', 'id');
        $assets = [];
        foreach ($this->fixture['fixed_assets'] ?? [] as $fa) {
            if (($fa['type'] ?? '') !== 'per-employee' || (float) ($fa['ffe_item_cost'] ?? 0) <= 0) {
                continue;
            }
            $name = (string) ($names[$fa['name_id']] ?? 'Per-employee Asset');
            // Vero buys one unit for each hire of the positions the asset is for; with no position it buys nothing.
            // FinVero buys for each hire of the titles it applies to (none = all), so an asset for no position is left out.
            $positions = $fa['position_ids'] ?? [];
            $positions = is_string($positions) ? (json_decode($positions, true) ?? []) : (array) $positions;
            $titles = array_values(array_filter(array_map(fn ($p) => $this->ids['titles'][(int) $p] ?? null, $positions)));
            if (! $titles) {
                $this->note('SL-PE-NOPOS', 'fixed assets', "Vero per-employee asset '{$name}' is for no position, so Vero buys none; it is not seeded (FinVero would buy it for everyone).",
                    'None: both buy nothing.');
                continue;
            }
            $assets[] = [
                'asset_name' => $name,
                'unit_amount' => (float) $fa['ffe_item_cost'],
                'unit_amount_increase_pct' => (float) ($fa['cost_annual_increase_rate'] ?? 0),
                'depreciation_duration' => (int) $fa['depreciation_duration'],
                'admin_dep_pct' => 0,
                'cos_dep_pct' => 100,
                'product_allocation' => [],
                'alloc_mode' => 'revenue',
                'applied_departments' => [],
                'applied_titles' => $titles,
                'replacement_cost_pct' => (float) ($fa['replacement_cost_rate'] ?? 0),
                'replacement_interval' => ((int) ($fa['replacement_interval'] ?? 5)).'y',
            ];
            $this->noteAssetExtras($fa, $name);
        }
        // (IM-FA-PE gone in phase 6: FinVero buys a per-employee asset for each new hire of its titles, as Vero.)

        return $assets;
    }

    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────
    //  Opening balance (OpeningBalanceController::store — body of OpeningBalanceStep.vue buildPayload())
    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────

    public function openingBalance(): ?array
    {
        $fx = $this->fixture;
        $cash = $fx['cash_and_bank_opening_balances'] ?? null;
        $supplier = $fx['supplier_payable_opening_balances'] ?? null;
        $equity = $fx['equity_opening_balances'] ?? null;
        if ($cash === null && $supplier === null && $equity === null && empty($fx['fixed_asset_opening_balances'])) {
            return null;
        }

        $faNames = array_column($this->masters['fixed_asset_names'] ?? [], 'name', 'id');
        $fixedAssets = array_map(fn (array $r) => [
            'label' => (string) ($faNames[$r['name_id']] ?? 'Fixed Asset'),
            'gross_amount' => (float) $r['gross_amount'],
            'accum_dep' => (float) ($r['accumulated_depreciation'] ?? 0),
            'monthly_dep' => (float) ($r['monthly_depreciation'] ?? 0),
            'dep_months_remaining' => (int) ($r['monthly_counts'] ?? 0),
        ], $fx['fixed_asset_opening_balances'] ?? []);

        $simple = fn (string $table) => array_map(fn (array $r) => [
            'label' => (string) $r['name'],
            'amount' => (float) $r['amount'],
            'settlement_schedule' => $this->schedule($r['payload'] ?? null),
        ], $fx[$table] ?? []);

        $payload = [
            'as_of_date' => $this->start->subDay()->format('Y-m-d'),
            'notes' => 'Seeded from Vero Analysis study '.$fx['_meta']['vero_study_id'].' (opening balances).',
            'cash_bank' => (float) ($cash['cash_and_bank_amount'] ?? 0),
            'fixed_assets' => $fixedAssets,
            'lt_investments' => array_map(fn (array $r) => ['label' => (string) $r['name'], 'amount' => (float) $r['amount'], 'settlement_schedule' => [], 'dividends_schedule' => []],
                $fx['long_term_investments_opening_balances'] ?? []),
            'other_lt_assets' => $simple('other_long_term_assets_opening_balances'),
            // Vero amortises the opening right-of-use asset through the income statement (`right_of_user_amortization`);
            // FinVero reads this schedule as the same amortisation (ob_rou_amortisation, fix R1).
            'rou_assets' => array_map(fn (array $r) => [
                'label' => (string) ($r['name'] ?? 'Right-of-use asset'),
                'amount' => (float) $r['amount'],
                'settlement_schedule' => $this->schedule($r['payload'] ?? null),
            ], $fx['right_of_use_asset_opening_balances'] ?? []),
            'portfolio' => [
                'performing' => [
                    'amount' => (float) ($cash['customer_receivable_amount'] ?? 0),
                    // Vero stores the opening ECL negative and negates it (CashAndBankOpeningBalance: expected_credit_loss * -1).
                    'ecl_amount' => -1 * (float) ($cash['expected_credit_loss'] ?? 0),
                    'ecl_rate' => (float) ($cash['ecl_existing_rate'] ?? 0),
                    'principal_schedule' => $this->schedule($cash['payload'] ?? null),
                    'interest_schedule' => $this->schedule($cash['interests'] ?? null),
                ],
                'non_performing' => [
                    'amount' => (float) ($cash['non_performing_outstanding'] ?? 0),
                    'ecl_amount' => -1 * (float) ($cash['non_performing_expected_credit_loss'] ?? 0),
                    'ecl_rate' => (float) ($cash['non_performing_ecl_existing_rate'] ?? 0),
                    'principal_schedule' => $this->schedule($cash['non_performing_payload'] ?? null),
                    'interest_schedule' => $this->schedule($cash['non_performing_interests'] ?? null),
                ],
            ],
            'other_debtors' => $simple('other_debtors_opening_balances'),
            'liabilities' => [
                'oda_amount' => (float) ($supplier['odas_outstanding_opening_amount'] ?? 0),
                'portfolio_loans_amount' => (float) ($supplier['amount'] ?? 0),
                'portfolio_loans_principal_schedule' => $this->schedule($supplier['payload'] ?? null),
                'portfolio_loans_interest_schedule' => $this->schedule($supplier['portfolio_interest_expenses'] ?? null),
            ],
            // round 2 (found with study 142 among all production studies: 50,000,000 missing from the opening
            // liabilities): Vero's existing branches' rent liability — its monthly payments and interest, as FinVero's
            // lease rent liability (balance = amount + interest − payments, the interest below EBIT as Vero since phase 8)
            'lease_rent_liabilities' => array_map(fn (array $r) => [
                'label' => (string) ($r['name'] ?? 'Existing Branches Rent Liability'),
                'amount' => (float) ($r['amount'] ?? 0),
                'rent_schedule' => $this->schedule($r['rent_payment'] ?? null),
                'interest_schedule' => $this->schedule($r['rent_interest'] ?? null),
            ], $fx['lease_rent_liability_opening_opening_balances'] ?? []),
            'other_creditors' => $simple('other_credits_opening_balances'),
            'lt_bank_loans' => array_map(fn (array $r) => [
                'label' => (string) ($r['name'] ?? 'Long-term loan'),
                'amount' => (float) $r['amount'],
                'interest_rate' => (float) ($r['interest_rate'] ?? 0),
                'installment_schedule' => $this->schedule($r['installments'] ?? null),
                'interest_schedule' => $this->schedule($r['interests'] ?? null),
            ], $fx['long_term_loan_opening_balances'] ?? []),
            'other_lt_liabilities' => $simple('other_long_term_liabilities_opening_balances'),
            'equity' => [
                'paid_up_capital' => (float) ($equity['paid_up_capital_amount'] ?? 0),
                'legal_reserve' => (float) ($equity['legal_reserve'] ?? 0),
                'fra_reserve' => 0,
                'general_reserve' => 0,
                'retained_earnings' => (float) ($equity['retained_earnings'] ?? 0),
                'retained_earnings_dividend_schedule' => $this->schedule($equity['retained_earning_distribution_amounts'] ?? null),
            ],
        ];

        $notSeeded = [
            'vat_and_credit_withhold_tax_opening_balances' => 'IM-OB-VAT',
        ];
        foreach ($notSeeded as $table => $code) {
            if (! empty($fx[$table])) {
                $this->note($code, 'opening balance', "Vero opening table {$table} is not seeded.", 'Its balances would be missing.');
            }
        }

        $sum = fn (array $rows) => array_sum(array_column($rows, 'amount'));
        $netFa = array_sum(array_map(fn ($r) => $r['gross_amount'] - $r['accum_dep'], $fixedAssets));
        $totalAssets = $netFa + $sum($payload['lt_investments']) + $sum($payload['other_lt_assets']) + $sum($payload['rou_assets'])
            + $payload['portfolio']['performing']['amount'] + $payload['portfolio']['non_performing']['amount']
            - $payload['portfolio']['performing']['ecl_amount'] - $payload['portfolio']['non_performing']['ecl_amount']
            + $sum($payload['other_debtors']) + $payload['cash_bank'];
        $totalLiabilities = $payload['liabilities']['oda_amount'] + $payload['liabilities']['portfolio_loans_amount']
            + $sum($payload['lease_rent_liabilities']) + $sum($payload['other_creditors']) + $sum($payload['lt_bank_loans']) + $sum($payload['other_lt_liabilities']);
        $totalEquity = $payload['equity']['paid_up_capital'] + $payload['equity']['legal_reserve'] + $payload['equity']['fra_reserve']
            + $payload['equity']['general_reserve'] + $payload['equity']['retained_earnings'];

        $payload['totals'] = [
            'total_assets' => round($totalAssets, 2),
            'total_liabilities' => round($totalLiabilities, 2),
            'total_equity' => round($totalEquity, 2),
            'total_net_fa' => round($netFa, 2),
        ];
        $payload['is_balanced'] = abs($totalAssets - $totalLiabilities - $totalEquity) < 1;

        return $payload;
    }

    /** FinancialResultsController::saveExtraEquity body: {'YYYY-MM' => amount}. */
    public function extraEquity(): array
    {
        $out = [];
        if ((int) ($this->fixture['manual_equity_injection']['has_manual_equity_injection'] ?? 0) !== 1) {
            return $out;
        }
        foreach ($this->monthly($this->fixture['manual_equity_injection']['amounts'] ?? null) as $month => $amount) {
            if ($amount > 0) {
                $out[$this->ym($month)] = $amount;
            }
        }

        return $out;
    }

    /** @return array<string, mixed> */
    public function expectedTotals(): array
    {
        return $this->fixture['expected'] ?? [];
    }

    /**
     * Every approximation the mapping needs, after building all sections.
     *
     * @return list<array{code:string, section:string, message:string, effect:string}>
     */
    public function approximations(): array
    {
        $this->studyForm();
        $this->generalAssumptions();
        foreach (['leasing' => 'leasingRows', 'direct_factoring' => 'directFactoringRows', 'reverse_factoring' => 'reverseFactoringRows',
            'ijara_mortgage' => 'ijaraRows', 'portfolio_mortgage' => 'portfolioMortgageRows', 'micro_finance' => 'microfinanceSave'] as $stream => $method) {
            if (in_array($stream, $this->revenueStreams(), true)) {
                $this->{$method}();
            }
        }
        $this->manpowerRows();
        $this->expensesData();
        $this->fixedAssetsGeneral();
        $this->perEmployeeAssets();
        $this->openingBalance();

        return array_values($this->approximations);
    }

    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────
    //  Helpers
    // ──────────────────────────────────────────────────────────────────────────────────────────────────────────

    /**
     * A series over the study months (0-based), from a Vero list, a map keyed by month index, a scalar or null.
     *
     * @return list<float>
     */
    /**
     * A monthly list with the last value it has repeated to the study end (Vero's HArr::repeatLastValueInArrayUntil).
     * Round 3: the rate series (the corridor, margins, flat rates, setup fees, funding shares, admin fees, ECL rates; not
     * the surplus credit rate or the cash policy, which Vero reads as 0) are read this way, as Vero reads a month with nothing saved (HArr::valueAtOrBefore); they were
     * 0 after the last saved month, so a study longer than its saved rates (a study from July runs to December of the
     * next year) had no corridor and no ECL there. Amounts keep monthly(): nothing lent in a month with nothing saved.
     *
     * @return list<float>
     */
    public function repeatLastValue(mixed $values): array
    {
        $out = $this->monthly($values);
        $present = is_array($values) ? array_map('intval', array_keys(array_filter($values, fn ($v) => $v !== null && $v !== ''))) : [];
        $last = $present === [] ? null : max($present);
        if ($last !== null && $last < $this->months - 1) {
            for ($i = $last + 1; $i < $this->months; $i++) {
                $out[$i] = $out[$last];
            }
        }

        return $out;
    }

    public function monthly(mixed $values, float $default = 0.0): array
    {
        if (is_numeric($values)) {
            return array_fill(0, $this->months, (float) $values);
        }
        $out = array_fill(0, $this->months, $default);
        if (! is_array($values)) {
            return $out;
        }
        foreach ($values as $index => $value) {
            $i = (int) $index;
            if ($i < 0 || $i >= $this->months || $value === null || $value === '' || ! is_numeric($value)) {
                continue;
            }
            $out[$i] = (float) $value;
        }

        return $out;
    }

    /** 'YYYY-MM' of study month $index (0 = study start). */
    public function ym(int $index): string
    {
        return $this->start->addMonths($index)->format('Y-m');
    }

    /** One value per study year (GeneralAssumptions.vue restoreYears needs exactly the number of years). @return list<float> */
    private function yearly(mixed $values): array
    {
        $values = is_array($values) ? array_values($values) : [];
        $out = [];
        for ($y = 0; $y < $this->calendarYears; $y++) {
            $v = $values[$y] ?? end($values);
            $out[] = is_numeric($v) ? (float) $v : 0.0;
        }

        return $out;
    }

    /** @return list<string> */
    private function dividendTypes(mixed $values): array
    {
        $values = is_array($values) ? array_values($values) : [];
        $out = [];
        for ($y = 0; $y < $this->calendarYears; $y++) {
            $v = (string) ($values[$y] ?? end($values) ?: 'in_cash');
            $out[] = match ($v) {
                'in_cash' => 'cash',
                'in_shares' => 'shares',
                default => 'mixed',
            };
        }

        return $out;
    }

    /** Bank margin of a Vero margin group. Older Vero data stored one flat list for every stream. */
    private function bankMargins(string $group): array
    {
        $margins = $this->fixture['general_and_reserve_assumptions']['bank_lending_margin_rates'] ?? null;
        if (is_array($margins) && array_is_list($margins)) {
            return $this->repeatLastValue($margins);
        }

        return $this->repeatLastValue(is_array($margins) ? ($margins[$group] ?? null) : null);
    }

    /** CBE lending corridor + bank margin (the informational "funding loans rate" the stream pages post). */
    private function lendingRates(string $group): array
    {
        $corridor = $this->repeatLastValue(($this->fixture['general_and_reserve_assumptions'] ?? [])['cbe_lending_corridor_rates'] ?? null);

        return array_map(fn (float $c, float $m) => round($c + $m, 6), $corridor, $this->bankMargins($group));
    }

    private function rateRow(string $veroType): array
    {
        foreach ($this->fixture['ecl_and_new_portfolio_funding_rates'] ?? [] as $row) {
            if (($row['revenue_stream_type'] ?? null) === $veroType) {
                return $row;
            }
        }

        throw new InvalidArgumentException("Fixture has no ECL / admin fee / funding rates for '{$veroType}'.");
    }

    /** @return array{admin: list<float>, ecl: list<float>, equity: list<float>, loans: list<float>} */
    private function streamRates(string $veroType): array
    {
        $row = $this->rateRow($veroType);
        $equitySource = $row['equity_funding_rates'] ?? null;
        $loansSource = $row['new_loans_funding_rates'] ?? null;
        if (is_array($equitySource) && ! array_is_list($equitySource) && (isset($equitySource['by-odas']) || isset($equitySource['by-mtls']))) {
            // microfinance keeps its funding split per funding source; FinVero takes it on the funding page instead
            $equitySource = null;
            $loansSource = null;
        }
        $equity = $this->repeatLastValue($equitySource);

        return [
            'admin' => $this->repeatLastValue($row['admin_fees_rates'] ?? null),
            // carried, as Vero reads it since round 3 (Study::recalculateMonthlyAndAccumulatedEcl: a month with no rate
            // takes the last one; the reserve used to vanish from Vero's balance sheet in the first month with no rate)
            'ecl' => $this->repeatLastValue($row['ecl_rates'] ?? null),
            'equity' => $equity,
            'loans' => $loansSource !== null ? $this->repeatLastValue($loansSource) : array_map(fn ($e) => max(0, 100 - $e), $equity),
        ];
    }

    /** @return list<array{month:string, amount:float}> */
    private function schedule(mixed $values): array
    {
        $out = [];
        foreach ($this->monthly($values) as $month => $amount) {
            if (abs($amount) > 0.000001) {
                $out[] = ['month' => $this->ym($month), 'amount' => $amount];
            }
        }

        return $out;
    }

    /** Vero `revenue_stream_type` list of has_* flags → FinVero stream keys ([] = all streams of the study). */
    private function appliedStreams(mixed $veroFlags, array $activeStreams): array
    {
        $flags = is_array($veroFlags) ? $veroFlags : [];
        $byFlag = array_flip(self::STREAM_FLAGS);
        $streams = array_values(array_unique(array_filter(array_map(fn ($f) => $byFlag[$f] ?? null, $flags))));
        sort($streams);
        $all = $activeStreams;
        sort($all);

        return ($streams === [] || $streams === $all) ? [] : $streams;
    }

    /**
     * Vero's increase of an expense (round 2: FinVero takes Vero's model): its interval and its rate per study year from
     * the second (Vero increase_rates[0] is the second year's). annual_increase_pct keeps the second year's rate for the
     * pages that show one figure.
     */
    private function increase(array $row, array $e): array
    {
        $rates = array_map('floatval', array_values(array_filter(is_array($e['increase_rates'] ?? null) ? $e['increase_rates'] : [], fn ($v) => $v !== null && $v !== '')));
        $row['increase_interval'] = match ($e['increase_interval'] ?? null) {
            'quarterly' => 'quarterly',
            'semi-annually' => 'semi_annual',
            default => 'annual',
        };
        $row['increase_rates'] = $rates;
        $row['annual_increase_pct'] = $rates[0] ?? 0.0;

        return $row;
    }

    private function uniformValue(mixed $values): ?float
    {
        $values = array_values(array_filter(is_array($values) ? $values : [], fn ($v) => is_numeric($v)));
        if ($values === []) {
            return null;
        }
        $unique = array_unique(array_map('floatval', $values));
        if (count($unique) > 1) {
            $this->note('IM-SAL-INCR', 'manpower', 'Vero salary increases vary by year; FinVero takes one rate (the first is used).', 'Salary cost in later years differs.');
        }

        return (float) reset($values);
    }

    /**
     * Vero's payment terms of an expense as FinVero's payment policy (round 2). "Customize" pays each share N months after
     * the invoice, N = 0 under 30 days and round(days / 30) from 30 (CollectionPolicyService); FinVero takes floor(days / 30),
     * so the days are seeded as 30 × N: Vero's 45 days (2 months) are seeded as 60.
     *
     * @return array{preset: string, tranches: list<array{pct: float, days: int}>}
     */
    private function paymentPolicy(string $terms, mixed $custom, string $name): array
    {
        $preset = match ($terms) {
            'cash' => 'cash',
            'quarterly' => 'quarterly',
            'semi-annually' => 'semi_annual',
            'annually' => 'annual',
            'customize' => 'custom',
            default => throw new InvalidArgumentException("Unknown Vero payment terms '{$terms}'."),
        };
        if ($preset !== 'custom') {
            return ['preset' => $preset, 'tranches' => self::CASH_POLICY['tranches']];
        }
        $custom = is_string($custom) ? (json_decode($custom, true) ?? []) : (array) $custom;
        $tranches = [];
        foreach ($custom as $days => $pct) {
            if ((float) $pct <= 0) {
                continue;
            }
            $months = (int) $days < 30 ? 0 : (int) round((int) $days / 30);
            if ($months * 30 !== (int) $days) {
                $this->note('IM-EXP-DAYS', 'expenses', "'{$name}' is paid {$days} days after the invoice in Vero, which Vero pays {$months} month(s) later; seeded as ".($months * 30).' days.',
                    'None on the numbers; FinVero would read the typed days as '.intdiv((int) $days, 30).' month(s).');
            }
            $tranches[] = ['pct' => (float) $pct, 'days' => $months * 30];
        }

        return ['preset' => 'custom', 'tranches' => $tranches ?: self::CASH_POLICY['tranches']];
    }

    private function noteAssetExtras(array $fa, string $name): void
    {
        // (IM-FA-REPL gone in phase 6: FinVero buys the replacement % again every interval, as Vero.)
        if ((float) ($fa['contingency_rate'] ?? 0) > 0 || (float) ($fa['vat_rate'] ?? 0) > 0) {
            $this->note('IM-FA-EXTRA', 'fixed assets', "'{$name}' has contingency / VAT in Vero, which FinVero does not model.", 'Asset cost differs.');
        }
    }

    private function nextMonths(mixed $months): string
    {
        $n = (int) $months;
        if ($n > 3) {
            $this->note('IM-CASH-NEXT', 'general assumptions', "Vero covers the next {$n} months in its minimum cash; FinVero offers up to 3.", 'Minimum cash differs.');
        }

        return 'next_'.min(3, max(1, $n));
    }

    private function leasingCategory(?string $title): string
    {
        $title = trim((string) $title);
        foreach (self::LEASING_CATEGORIES as $category) {
            if (strcasecmp($category, $title) === 0) {
                return $category;
            }
        }
        $mapped = self::LEASING_CATEGORY_ALIASES[strtolower($title)] ?? 'Other';
        $this->note('SL-CAT', 'leasing', 'Vero leasing categories that are not in FinVero\'s fixed list are renamed (e.g. "Commercial Trucks" → "Commercial Vehicles", "Others" → "Other").', 'Labels only.');

        return $mapped;
    }

    private function loanNature(?string $v): string
    {
        return match ($v) {
            'fixed-at-beginning' => 'fixed_at_beginning',
            default => 'fixed_at_end',
        };
    }

    /**
     * Vero's loan type as FinVero's (LoanEngine). Round 2 (scenario "leasing-loan-types"): FinVero names them differently;
     * Vero's two "grace + step without capitalization" types were added to FinVero (the user's decision).
     */
    private function loanType(?string $v): string
    {
        return match ($v) {
            null, '', 'normal' => 'normal',
            'step-up' => 'step_up',
            'step-down' => 'step_down',
            'grace_period_with_capitalization' => 'grace_cap',
            'grace_period_without_capitalization' => 'grace_no_cap',
            'grace_step-up_with_capitalization' => 'step_up_grace',
            'grace_step-down_with_capitalization' => 'step_down_grace',
            'grace_step-up_without_capitalization' => 'step_up_grace_no_cap',
            'grace_step-down_without_capitalization' => 'step_down_grace_no_cap',
            default => throw new InvalidArgumentException("Vero loan type '{$v}' has no FinVero equivalent."),
        };
    }

    private function interval(?string $v): string
    {
        return match ($v) {
            'quarterly' => 'quarterly',
            'semi annually', 'semi-annually', 'semi_annually', 'semi_annual' => 'semi_annual',   // Vero: "semi annually"
            'annually', 'annual' => 'annual',
            default => 'monthly',
        };
    }

    private function stepInterval(?string $v): string
    {
        return match ($v) {
            'quarterly' => 'quarterly',
            'semi annually', 'semi-annually', 'semi_annual' => 'semi_annual',   // Vero: "semi annually"
            default => 'annual',
        };
    }

    private function fundedBy(?string $v): string
    {
        return match ($v) {
            'by-mtls', 'by_mtls', 'by-mtl' => 'by_mtl',
            'by-bank', 'by_bank' => 'by_bank',
            default => 'by_odas',
        };
    }

    /** Vero stores some titles as {"en":…,"ar":…}. */
    private function translated(mixed $title): ?string
    {
        if (is_array($title)) {
            return (string) ($title['en'] ?? reset($title));
        }

        return $title === null ? null : (string) $title;
    }

    private function noteZeroRow(string $section): void
    {
        $this->note('SL-ZERO-'.strtoupper(str_replace(' ', '-', $section)), $section, 'Vero rows with no amounts are left out.', 'No effect.');
    }

    private function note(string $code, string $section, string $message, string $effect): void
    {
        $this->approximations[$code] = compact('code', 'section', 'message', 'effect');
    }
}
