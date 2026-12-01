<?php

namespace Tests\Feature\FinancialResults;

use App\Services\FinancialResults\OpeningSchedules;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsStreamPages;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — an opening balance cannot pay out more than its amount
//  Location: tests/Feature/FinancialResults/OpeningSchedulesTest.php
//
//  The balance sheet stopped an opening balance at 0 while the cash flow kept collecting (paying) its schedule, so a
//  schedule larger than the balance put the balance sheet out by the difference (a July study seeded from Vero: an
//  opening portfolio of 610,340,357.67 with collections of 620,573,969 → out by 10,233,611 in its last two months).
//  The save refuses it, as Vero refuses it; a balance saved before is read with each month paying what is left.
// ══════════════════════════════════════════════════════════════════
class OpeningSchedulesTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;
    use BuildsFinancialResults;
    use BuildsStreamPages;

    private function statements(array $opening): array
    {
        return $this->scenario([
            'tax'     => 0,
            'streams' => ['leasing'],
            'results' => ['leasing_projection_results' => array_map(fn ($i) => ['month' => sprintf('2026-%02d-01', $i)], range(1, 12))],
            'opening' => $opening,
        ]);
    }

    // a portfolio of 1,000,000 collected 600,000 in January and 600,000 in February: January 600,000, February the
    // 400,000 left (it collected 600,000 and the balance sheet was out by 200,000 from February)
    public function test_a_portfolio_collects_no_more_than_its_balance(): void
    {
        $m = $this->statements([
            'cash'      => 0,
            'portfolio' => ['performing' => ['amount' => 1000000, 'interest_schedule' => [], 'principal_schedule' => [
                ['month' => '2026-01', 'amount' => 600000], ['month' => '2026-02', 'amount' => 600000],
            ]]],
            'equity'    => ['paid_up_capital' => 1000000],
        ]);

        $this->assertMoney(600000, $this->at($m, '2026-01', 'cf_ob_portfolio_principal_collected'));
        $this->assertMoney(400000, $this->at($m, '2026-02', 'cf_ob_portfolio_principal_collected'));
        $this->assertMoney(0, $this->at($m, '2026-02', 'bs_ob_portfolio'));
        $this->assertBalanced($m, 'it was out by 200,000 from February');
    }

    // the bank loans that fund it the same way: 500,000 repaid 300,000 + 300,000 → 300,000 then 200,000
    public function test_the_opening_bank_loans_are_repaid_no_more_than_their_balance(): void
    {
        $m = $this->statements([
            'cash'        => 1000000,
            'liabilities' => ['portfolio_loans_amount' => 500000, 'portfolio_loans_interest_schedule' => [], 'portfolio_loans_principal_schedule' => [
                ['month' => '2026-01', 'amount' => 300000], ['month' => '2026-02', 'amount' => 300000],
            ]],
            'equity'      => ['paid_up_capital' => 500000],
        ]);

        $this->assertMoney(0, $this->at($m, '2026-02', 'bs_ob_portfolio_loans'));
        $this->assertBalanced($m, 'it was out by 100,000 from February');
    }

    public function test_each_month_pays_what_is_left_in_month_order(): void
    {
        $capped = OpeningSchedules::cap([['month' => '2026-02', 'amount' => 30], ['month' => 'Jan 2026', 'amount' => 60], ['month' => '2026-03', 'amount' => 30]], 100);

        $this->assertSame([60.0, 30.0, 10.0], array_column($capped, 'amount'));
    }

    // the save refuses it, as Vero's opening balances page (nothing is saved, the page shows the message)
    public function test_saving_a_schedule_larger_than_its_balance_is_refused(): void
    {
        [, $user, $study, $url] = $this->streamSetup('leasing', 'opening-balance');

        $this->actingAs($user)->postJson($url, ['portfolio' => ['performing' => ['amount' => 1000000, 'principal_schedule' => [
            ['month' => '2026-01', 'amount' => 600000], ['month' => '2026-02', 'amount' => 600000],
        ]]]])->assertStatus(422)->assertJsonPath('message', 'Performing portfolio: the payments (1,200,000) are more than the amount (1,000,000).');
        $this->actingAs($user)->postJson($url, ['other_debtors' => [['amount' => 100, 'settlement_schedule' => [['month' => '2026-01', 'amount' => 150]]]]])
            ->assertStatus(422)->assertJsonValidationErrors('other_debtors');

        $this->assertSame(0, DB::table('study_opening_balances')->where('financial_study_id', $study->id)->count());
        $this->actingAs($user)->postJson($url, ['portfolio' => ['performing' => ['amount' => 1000000, 'principal_schedule' => [
            ['month' => '2026-01', 'amount' => 600000], ['month' => '2026-02', 'amount' => 400000],
        ]]]])->assertOk();
    }

    /** The opening balance saved through the Opening Balance page, read back through the results page (2 years, 2026–2027). */
    private function resultsWithOpening(float $cash, array $equity, array $ga = []): array
    {
        [$company, $user, $study, $url] = $this->streamSetup('leasing', 'opening-balance', ['general_assumptions' => $ga]);
        $this->actingAs($user)->postJson($url, ['cash_bank' => $cash, 'equity' => $equity])->assertOk();

        return $this->props($this->actingAs($user)->get($this->studyUrl($company, $study->id, 'results'))->assertOk())['monthly'];
    }

    /** The reserves and distributions of the General Assumptions page: employees 10 %, first dividend 5 %, dividend 20 % in cash. */
    private function distributionInputs(): array
    {
        return [
            'credit_interest'         => array_fill(0, 24, 12),   // 12 % a year on the cash: the profit of the study
            'reserve'                 => ['legal_reserve_rate' => 0, 'max_legal_reserve' => 0, 'fra_reserve_rate' => 0, 'max_fra_reserve' => 0],
            'profit_employee_share'   => [10, 10],
            'profit_first_dividend'   => [5, 5],
            'profit_bod_share'        => [0, 0],
            'profit_dividend_payout'  => [20, 20],
            'profit_dividend_type'    => ['cash', 'cash'],
        ];
    }

    // Retained earnings of 2,000,000 with distributions of 1,000,000 in March 2026 and 500,000 in July 2026 (the Opening
    // Balance page's schedule, as Vero, where each distribution leaves the retained earnings in its month): 2,000,000,
    // then 1,000,000 from March, then 500,000 from July. The cash flow paid them while the retained earnings stayed at
    // 2,000,000, so the balance sheet was out by 1,000,000 from March and 1,500,000 from July (study 154).
    public function test_a_distribution_of_the_opening_retained_earnings_leaves_them_in_its_month(): void
    {
        $monthly = $this->resultsWithOpening(2000000, ['paid_up_capital' => 0, 'retained_earnings' => 2000000, 'retained_earnings_dividend_schedule' => [
            ['month' => '2026-03', 'amount' => 1000000], ['month' => '2026-07', 'amount' => 500000],
        ]], ['credit_interest' => array_fill(0, 24, 0)]);

        foreach ($monthly as $month => $row) {
            $expected = $month < '2026-03' ? 2000000 : ($month < '2026-07' ? 1000000 : 500000);
            $this->assertEqualsWithDelta($expected, $row['bs_retained_earnings'], 0.01, "retained earnings of {$month}");
            $this->assertEqualsWithDelta(0, $row['bs_check'], 0.05, "balance sheet of {$month}");
        }
        $this->assertEqualsWithDelta(1000000, $monthly['2026-03']['cf_ob_dividends_paid'], 0.01, 'the cash flow pays them as before');
        $this->assertEqualsWithDelta(500000, $monthly['2026-07']['cf_ob_dividends_paid'], 0.01);
    }

    public function test_retained_earnings_with_no_distribution_stay_as_they_are(): void
    {
        $monthly = $this->resultsWithOpening(2000000, ['paid_up_capital' => 0, 'retained_earnings' => 2000000], ['credit_interest' => array_fill(0, 24, 0)]);

        foreach ($monthly as $month => $row) {
            $this->assertEqualsWithDelta(2000000, $row['bs_retained_earnings'], 0.01, "retained earnings of {$month}");
            $this->assertEqualsWithDelta(0, $row['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }

    // The year's profit is distributed only while the retained earnings brought forward + the profit are positive, and the
    // retained earnings are the ones the balance sheet keeps. 1,000,000 with 1,500,000 distributed in March 2026 leaves
    // −500,000; the 2026 profit (the interest on the cash, below 500,000) does not cover it, so nothing is distributed in
    // January 2027. It used to read 1,000,000 + the profit and distributed it. With no distribution it is distributed.
    public function test_the_years_profit_is_not_distributed_when_the_opening_distribution_left_the_retained_earnings_below_zero(): void
    {
        $equity  = ['paid_up_capital' => 1000000, 'retained_earnings' => 1000000];
        $paidOut = $this->resultsWithOpening(2000000, $equity + ['retained_earnings_dividend_schedule' => [['month' => '2026-03', 'amount' => 1500000]]], $this->distributionInputs());
        $kept    = $this->resultsWithOpening(2000000, $equity, $this->distributionInputs());

        $profit2026 = array_sum(array_map(fn ($m) => $paidOut[$m]['net_profit'], $this->months(12)));
        $this->assertGreaterThan(0, $profit2026);
        $this->assertLessThan(500000, $profit2026, 'the profit does not cover the −500,000');
        $this->assertGreaterThan(0, $kept['2027-01']['employee_profit_share'], 'with no distribution the profit is distributed');
        $this->assertGreaterThan(0, $kept['2027-01']['shareholders_dividend_cash']);

        foreach (['employee_profit_share', 'shareholders_first_dividend', 'board_profit_share', 'shareholders_dividend_cash'] as $item) {
            $this->assertEqualsWithDelta(0, $paidOut['2027-01'][$item], 0.001, $item);
        }
        foreach ($paidOut as $month => $row) {
            $this->assertEqualsWithDelta(0, $row['bs_check'], 0.05, "balance sheet of {$month}");
        }
    }
}
