<?php

namespace Tests\Feature\FinancialResults;

use App\Services\FinancialResults\FinancialResultsAggregator;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Profit distribution
//  Location: tests/Feature/FinancialResults/ProfitDistributionTest.php
//
//  Study used: 3 years, no tax, net profit 60,000 a month = 720,000 a year, paid-up capital 1,000,000.
//  The inputs are the ones the General Assumptions page saves: "reserve" (rates and caps) and one rate per
//  study year for each item (fix K — the engine used to read keys the page never writes, so every study had a
//  5 % legal reserve and no distribution; these tests used those keys).
//
//  Legal reserve        = legal reserve rate × the year's net profit, booked in DECEMBER, limited by the cap
//                         (max legal reserve % × the paid-up capital at the END of the year)
//  FRA reserve          = the same with the FRA rate and cap (fix K2: it used to be December's profit, no cap)
//  Employee share       = rate × net profit
//  Shareholders 1st div = rate × net profit
//  Board share          = rate × (net profit − legal reserve − employee share − 1st dividend)
//  Shareholders dividend= rate × the same reduced base — in CASH, in SHARES, or MIXED (its cash % / shares %)
//  All of them are recognised in JANUARY of the next year; cash ones are paid in APRIL;
//  shares dividend increases paid-up capital in January.
//  Nothing is distributed from a loss year; apart from the legal reserve, nothing is
//  distributed while retained earnings brought forward + this year's profit is not positive.
// ══════════════════════════════════════════════════════════════════
class ProfitDistributionTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsFinancialResults;

    /**
     * The reserve and profit-distribution inputs as the General Assumptions page saves them, the same every year:
     * legal reserve 5 % (cap 50 % of paid-up capital), no FRA reserve, employees 10 %, shareholders' first dividend
     * 5 %, board 3 %, shareholders' dividend 20 % in cash. Overrides use the short names below; a list gives one
     * value per study year.
     */
    private function distribution(array $override = []): array
    {
        $d = array_merge([
            'legal' => 5, 'max_legal' => 50, 'fra' => 0, 'max_fra' => 0,
            'employee' => 10, 'first_dividend' => 5, 'board' => 3, 'dividend' => 20,
            'type' => 'cash', 'mixed_cash' => 50, 'mixed_shares' => 50,
        ], $override);
        $years = fn ($v) => (array) $v;

        return [
            'reserve' => ['legal_reserve_rate' => $d['legal'], 'max_legal_reserve' => $d['max_legal'], 'fra_reserve_rate' => $d['fra'], 'max_fra_reserve' => $d['max_fra']],
            'profit_employee_share'   => $years($d['employee']),
            'profit_first_dividend'   => $years($d['first_dividend']),
            'profit_bod_share'        => $years($d['board']),
            'profit_dividend_payout'  => $years($d['dividend']),
            'profit_dividend_type'    => $years($d['type']),
            'profit_mixed_cash_pct'   => $years($d['mixed_cash']),
            'profit_mixed_shares_pct' => $years($d['mixed_shares']),
        ];
    }

    /** @param list<float|int>|float|int $interest per month, or one amount for all months */
    private function run3(array $distribution, array|float|int $interest = 100000, array $override = []): array
    {
        $rows = [];
        for ($i = 0; $i < 36; $i++) {
            $rows[] = ['month' => sprintf('%04d-%02d-01', 2026 + intdiv($i, 12), ($i % 12) + 1), 'interest_income' => is_array($interest) ? $interest[$i] : $interest];
        }

        return $this->scenario(array_merge([
            'years'    => 3,
            'tax'      => 0,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $rows],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 40000, 'frequency' => 'monthly']],
            'ga'       => $distribution,
        ], $override));
    }

    public function test_legal_reserve_is_booked_in_december_at_the_legal_reserve_percent_of_the_years_profit(): void
    {
        $m = $this->run3($this->distribution());

        $this->assertMoney(0, $this->at($m, '2026-11', 'legal_reserve_transfer'));
        $this->assertMoney(36000, $this->at($m, '2026-12', 'legal_reserve_transfer'));         // 5 % × 720,000
        $this->assertMoney(36000, $this->at($m, '2027-12', 'legal_reserve_transfer'));
        $this->assertMoney(36000, $this->at($m, '2026-12', 'bs_legal_reserve'));
        $this->assertMoney(72000, $this->at($m, '2027-12', 'bs_legal_reserve'));
        $this->assertMoney(108000, $this->at($m, '2028-12', 'bs_legal_reserve'));
    }

    public function test_the_legal_reserve_percent_is_the_one_in_the_assumptions(): void
    {
        $m = $this->run3($this->distribution(['legal' => 10]));

        $this->assertMoney(72000, $this->at($m, '2026-12', 'legal_reserve_transfer'));
    }

    public function test_the_legal_reserve_stops_at_the_cap(): void
    {
        $m = $this->run3($this->distribution(['max_legal' => 5]));                            // cap = 5 % × 1,000,000 = 50,000

        $this->assertMoney(36000, $this->at($m, '2026-12', 'legal_reserve_transfer'));
        $this->assertMoney(14000, $this->at($m, '2027-12', 'legal_reserve_transfer'));         // only the room left
        $this->assertMoney(0, $this->at($m, '2028-12', 'legal_reserve_transfer'));             // cap reached
        $this->assertMoney(50000, $this->at($m, '2028-12', 'bs_legal_reserve'));
    }

    public function test_an_opening_legal_reserve_counts_towards_the_cap(): void
    {
        $m = $this->run3($this->distribution(['max_legal' => 5]), 100000, [
            'opening' => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 960000, 'legal_reserve' => 40000]],
        ]);

        // the cap is 5 % of the paid-up capital at the end of 2026 (960,000, nothing added) = 48,000; 40,000 is already there
        $this->assertMoney(8000, $this->at($m, '2026-12', 'legal_reserve_transfer'));
        $this->assertMoney(48000, $this->at($m, '2026-12', 'bs_legal_reserve'));
    }

    public function test_the_other_items_are_calculated_in_january_of_the_next_year(): void
    {
        $m = $this->run3($this->distribution());

        foreach (['employee_profit_share', 'shareholders_first_dividend', 'board_profit_share', 'shareholders_dividend_cash'] as $key) {
            $this->assertMoney(0, $this->at($m, '2026-12', $key), "{$key} in 2026-12");
            $this->assertMoney(0, $this->at($m, '2027-02', $key), "{$key} in 2027-02");
        }
        $this->assertMoney(72000, $this->at($m, '2027-01', 'employee_profit_share'));          // 10 % × 720,000
        $this->assertMoney(36000, $this->at($m, '2027-01', 'shareholders_first_dividend'));    // 5 %
        $this->assertMoney(72000, $this->at($m, '2028-01', 'employee_profit_share'));
    }

    public function test_board_share_and_shareholders_dividend_use_the_reduced_base(): void
    {
        $m = $this->run3($this->distribution());
        $base = 720000 - 36000 - 72000 - 36000;                                                // profit − legal reserve − employee share − 1st dividend

        $this->assertMoney(576000, $base);
        $this->assertMoney($base * 0.03, $this->at($m, '2027-01', 'board_profit_share'));      // 17,280
        $this->assertMoney($base * 0.20, $this->at($m, '2027-01', 'shareholders_dividend_cash'));   // 115,200
    }

    public function test_cash_items_are_scheduled_for_payment_in_april(): void
    {
        $m = $this->run3($this->distribution());

        $this->assertMoney(72000, $this->at($m, '2027-04', 'cf_employee_profit_share_paid'));
        $this->assertMoney(36000, $this->at($m, '2027-04', 'cf_shareholders_first_div_paid'));
        $this->assertMoney(17280, $this->at($m, '2027-04', 'cf_board_profit_share_paid'));
        $this->assertMoney(115200, $this->at($m, '2027-04', 'cf_shareholders_div_paid'));
        foreach (['2027-01', '2027-03', '2027-05'] as $month) {
            $this->assertMoney(0, $this->at($m, $month, 'cf_employee_profit_share_paid'), $month);
        }
    }

    public function test_the_payables_exist_from_january_until_they_are_paid_in_april(): void
    {
        $m = $this->run3($this->distribution());

        foreach (['2027-01', '2027-02', '2027-03'] as $month) {
            $this->assertMoney(72000, $this->at($m, $month, 'bs_employee_profit_share_payable'), $month);
            $this->assertMoney(36000, $this->at($m, $month, 'bs_shareholders_first_div_payable'), $month);
            $this->assertMoney(17280, $this->at($m, $month, 'bs_board_profit_share_payable'), $month);
            $this->assertMoney(115200, $this->at($m, $month, 'bs_shareholders_div_payable'), $month);
        }
        foreach (['2026-12', '2027-04', '2027-12'] as $month) {
            $this->assertMoney(0, $this->at($m, $month, 'bs_employee_profit_share_payable'), $month);
            $this->assertMoney(0, $this->at($m, $month, 'bs_shareholders_div_payable'), $month);
        }
    }

    public function test_a_shares_dividend_increases_paid_up_capital_in_january_and_is_never_a_payable(): void
    {
        $m = $this->run3($this->distribution(['type' => 'shares']));

        $this->assertMoney(0, $this->at($m, '2027-01', 'shareholders_dividend_cash'));
        $this->assertMoney(115200, $this->at($m, '2027-01', 'shareholders_dividend_shares'));
        $this->assertMoney(1000000, $this->at($m, '2026-12', 'bs_paid_up_capital'));
        $this->assertMoney(1115200, $this->at($m, '2027-01', 'bs_paid_up_capital'));
        $this->assertMoney(1230400, $this->at($m, '2028-01', 'bs_paid_up_capital'));
        $this->assertMoney(0, $this->at($m, '2027-02', 'bs_shareholders_div_payable'));
        $this->assertMoney(0, $this->at($m, '2027-04', 'cf_shareholders_div_paid'));
    }

    public function test_nothing_is_distributed_from_a_loss_year(): void
    {
        // year 1 loses 10,000 a month; years 2 and 3 earn 60,000 a month
        $interest = array_merge(array_fill(0, 12, 30000), array_fill(0, 24, 100000));
        $m = $this->run3($this->distribution(), $interest);

        $this->assertMoney(0, $this->at($m, '2026-12', 'legal_reserve_transfer'));
        foreach (['employee_profit_share', 'shareholders_first_dividend', 'board_profit_share', 'shareholders_dividend_cash'] as $key) {
            $this->assertMoney(0, $this->at($m, '2027-01', $key), "{$key} after the loss year");
        }
        $this->assertMoney(36000, $this->at($m, '2027-12', 'legal_reserve_transfer'));          // year 2 is profitable
        $this->assertMoney(72000, $this->at($m, '2028-01', 'employee_profit_share'));
    }

    public function test_only_the_legal_reserve_is_taken_while_retained_earnings_are_deeply_negative(): void
    {
        $m = $this->run3($this->distribution(), 100000, [
            'opening' => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 3000000, 'retained_earnings' => -2000000]],
        ]);

        $this->assertMoney(36000, $this->at($m, '2026-12', 'legal_reserve_transfer'));
        foreach (['employee_profit_share', 'shareholders_first_dividend', 'board_profit_share', 'shareholders_dividend_cash'] as $key) {
            $this->assertMoney(0, $this->at($m, '2027-01', $key), $key);
        }
    }

    public function test_items_with_a_zero_rate_are_not_distributed(): void
    {
        $m = $this->run3($this->distribution(['employee' => 0, 'board' => 0, 'dividend' => 0]));

        $this->assertMoney(0, $this->at($m, '2027-01', 'employee_profit_share'));
        $this->assertMoney(0, $this->at($m, '2027-01', 'board_profit_share'));
        $this->assertMoney(0, $this->at($m, '2027-01', 'shareholders_dividend_cash'));
        $this->assertMoney(36000, $this->at($m, '2027-01', 'shareholders_first_dividend'));
    }

    public function test_the_last_years_distribution_falls_after_the_study_and_is_not_shown(): void
    {
        $m = $this->run3($this->distribution());

        $this->assertMoney(36000, $this->at($m, '2028-12', 'legal_reserve_transfer'));         // booked in December
        $this->assertCount(36, $this->series($m, 'net_profit'));                              // nothing beyond December 2028
    }

    // ── Fix K / K2: the inputs of the General Assumptions page, year by year ──────────────────

    public function test_the_legal_reserve_cap_follows_the_paid_up_capital_at_the_end_of_the_year(): void
    {
        // 2026: 36,000 (cap 5 % × 1,000,000 = 50,000); its dividend, 20 % × 576,000 = 115,200 in shares, joins the
        // capital in January 2027 → the 2027 cap is 5 % × 1,115,200 = 55,760, room 19,760 (it used to be 14,000,
        // the opening capital's room); 2028: capital + 20 % × 592,240 = 1,233,648 → cap 61,682.40, room 5,922.40
        $m = $this->run3($this->distribution(['max_legal' => 5, 'type' => 'shares']));

        $this->assertMoney(36000, $this->at($m, '2026-12', 'legal_reserve_transfer'));
        $this->assertMoney(19760, $this->at($m, '2027-12', 'legal_reserve_transfer'));
        $this->assertMoney(5922.40, $this->at($m, '2028-12', 'legal_reserve_transfer'));
        $this->assertMoney(61682.40, $this->at($m, '2028-12', 'bs_legal_reserve'));
        $this->assertBalanced($m);
    }

    public function test_the_fra_reserve_is_taken_from_the_years_profit_up_to_its_cap(): void
    {
        // 10 % × 720,000 = 72,000 in 2026, then the room left under 10 % × 1,000,000 = 100,000 (it used to be
        // 10 % of December's 60,000 = 6,000 a year, with no cap)
        $m = $this->run3($this->distribution(['fra' => 10, 'max_fra' => 10]));

        $this->assertMoney(72000, $this->at($m, '2026-12', 'fra_reserve_transfer'));
        $this->assertMoney(28000, $this->at($m, '2027-12', 'fra_reserve_transfer'));
        $this->assertMoney(0, $this->at($m, '2028-12', 'fra_reserve_transfer'));
        $this->assertMoney(72000, $this->at($m, '2026-12', 'bs_fra_reserve'));
        $this->assertMoney(100000, $this->at($m, '2028-12', 'bs_fra_reserve'));
        $this->assertBalanced($m);
    }

    public function test_a_mixed_dividend_is_paid_partly_in_cash_and_partly_in_shares(): void
    {
        // 115,200: 60 % in cash = 69,120 (a payable paid in April), 40 % in shares = 46,080 (capital in January)
        $m = $this->run3($this->distribution(['type' => 'mixed', 'mixed_cash' => 60, 'mixed_shares' => 40]));

        $this->assertMoney(69120, $this->at($m, '2027-01', 'shareholders_dividend_cash'));
        $this->assertMoney(46080, $this->at($m, '2027-01', 'shareholders_dividend_shares'));
        $this->assertMoney(1046080, $this->at($m, '2027-01', 'bs_paid_up_capital'));
        $this->assertMoney(69120, $this->at($m, '2027-04', 'cf_shareholders_div_paid'));
        $this->assertBalanced($m);
    }

    public function test_each_year_uses_its_own_rates(): void
    {
        // first dividend 5 % of 2026's profit, 10 % of 2027's
        $m = $this->run3($this->distribution(['first_dividend' => [5, 10]]));

        $this->assertMoney(36000, $this->at($m, '2027-01', 'shareholders_first_dividend'));
        $this->assertMoney(72000, $this->at($m, '2028-01', 'shareholders_first_dividend'));
    }

    public function test_with_no_reserve_entered_no_reserve_is_booked(): void
    {
        // the engine used to book 5 % whatever the page showed (its default for a key the page never writes)
        $m = $this->run3(['reserve' => []]);

        $this->assertMoney(0, $this->at($m, '2026-12', 'legal_reserve_transfer'));
        $this->assertMoney(0, $this->at($m, '2028-12', 'bs_legal_reserve'));
        $this->assertMoney(0, $this->at($m, '2027-01', 'employee_profit_share'));
    }

    // The retained earnings brought forward are what is left after the reserves and the distributions; they used to
    // add up the profits only, so a year after a loss could still distribute from profits already paid out.
    // Example (4 years, dividend 100 %): 2026 earns 1,200,000 — reserve 60,000, employees 120,000, first dividend
    // 60,000, board 3 % × 960,000 = 28,800, dividend 960,000 → 28,800 less than nothing is left; 2027 loses 480,000
    // (−508,800 brought forward); 2028 earns 120,000: −508,800 + 120,000 is not positive, so 2028 distributes
    // nothing (only its legal reserve, 6,000). The old sum (1,200,000 − 480,000 + 120,000) let it distribute.
    public function test_a_year_distributes_only_while_the_earnings_left_after_earlier_distributions_and_its_profit_are_positive(): void
    {
        $rows = [];
        foreach ([140000, 0, 50000, 0] as $y => $interest) {
            for ($i = 0; $i < 12; $i++) {
                $rows[] = ['month' => sprintf('%04d-%02d-01', 2026 + $y, $i + 1), 'interest_income' => $interest];
            }
        }
        $m = $this->scenario([
            'years' => 4, 'tax' => 0, 'streams' => ['leasing'],
            'results' => ['leasing_projection_results' => $rows],
            'opening' => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 40000, 'frequency' => 'monthly']],
            'ga' => $this->distribution(['dividend' => 100]),
        ]);

        $this->assertMoney(120000, $this->at($m, '2027-01', 'employee_profit_share'));
        $this->assertMoney(960000, $this->at($m, '2027-01', 'shareholders_dividend_cash'));
        $this->assertMoney(6000, $this->at($m, '2028-12', 'legal_reserve_transfer'));
        foreach (['employee_profit_share', 'shareholders_first_dividend', 'board_profit_share', 'shareholders_dividend_cash'] as $key) {
            $this->assertMoney(0, $this->at($m, '2029-01', $key), "{$key} from 2028");
        }
        $this->assertBalanced($m);
    }

    public function test_the_inputs_saved_by_the_general_assumptions_page_reach_the_statements(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('manager', $company);
        $study = $this->makeStudy($company, ['duration_years' => 3, 'study_end_date' => '2028-12-31', 'corporate_tax_rate' => 0, 'products' => ['leasing']]);
        // the page's reserve and profit rows, and no interest on surplus cash (so the profit is the 60,000 a month below)
        $assumptions = $this->distribution() + ['credit_interest' => array_fill(0, 36, 0)];
        $this->actingAs($user)->post($this->studyUrl($company, $study->id, 'general-assumptions'), ['assumptions' => $assumptions])->assertRedirect();

        $rows = [];
        for ($i = 0; $i < 36; $i++) {
            $rows[] = ['study_id' => $study->id, 'month' => sprintf('%04d-%02d-01', 2026 + intdiv($i, 12), ($i % 12) + 1), 'interest_income' => 60000];
        }
        DB::table('leasing_projection_results')->insert($rows);
        DB::table('study_opening_balances')->insert(['financial_study_id' => $study->id, 'cash_bank' => 1000000,
            'equity_data' => json_encode(['paid_up_capital' => 1000000]), 'fixed_assets' => json_encode([]), 'portfolio' => json_encode([]), 'liabilities_data' => json_encode([])]);

        $row = DB::table('financial_studies')->find($study->id);
        $m = FinancialResultsAggregator::build($study->id, $this->months(36), $row, json_decode($row->general_assumptions, true), ['leasing']);

        $this->assertMoney(36000, $this->at($m, '2026-12', 'legal_reserve_transfer'));       // 5 % × 720,000
        $this->assertMoney(72000, $this->at($m, '2027-01', 'employee_profit_share'));         // 10 % × 720,000
        $this->assertBalanced($m);
    }

    public function test_the_balance_sheet_balances_in_january_when_the_items_are_recognised(): void
    {
        $m = $this->run3($this->distribution());

        foreach (['2026-12', '2027-01', '2027-02', '2027-03'] as $month) {
            $this->assertEqualsWithDelta(0.0, $this->at($m, $month, 'bs_check'), 0.05, "balance sheet check in {$month}");
        }
    }
}
