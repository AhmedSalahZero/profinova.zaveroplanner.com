<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Corporate income tax
//  Location: tests/Feature/FinancialResults/CorporateTaxTest.php
//
//  · Each calendar year is taxed on its own EBT less the losses of the five years before it (phase 5, Income Tax
//    Law 91/2005 art. 29, the same in Vero — TaxLossCarryForward). It used to be one test on the TOTAL EBT of the
//    whole study, so a loss year was set against every other year, even an earlier one.
//  · A year whose EBT is zero or negative → tax is 0 in all its months.
//  · A month's tax = its EBT × the year's tax ÷ the year's EBT: with no loss brought forward that is EBT × rate,
//    and a loss month of a profitable year gives a negative tax (it reduces the year's tax).
//  · The year's tax builds up as a payable and is paid in APRIL of the next year.
//    Nothing is paid in April if nothing was accrued.
//  Study used: interest income 50,000 a month, rent 20,000 a month → EBT 30,000.
// ══════════════════════════════════════════════════════════════════
class CorporateTaxTest extends TestCase
{
    use BuildsFinancialResults;

    /** @param list<float|int>|float|int $interest one amount, or one amount per month */
    private function study(int $years, array|float|int $interest, array $override = []): array
    {
        $rows = [];
        for ($i = 0; $i < $years * 12; $i++) {
            $rows[] = [
                'month'           => sprintf('%04d-%02d-01', 2026 + intdiv($i, 12), ($i % 12) + 1),
                'interest_income' => is_array($interest) ? $interest[$i] : $interest,
            ];
        }

        return $this->scenario(array_merge([
            'years'    => $years,
            'tax'      => 22.5,
            'streams'  => ['leasing'],
            'results'  => ['leasing_projection_results' => $rows],
            'opening'  => ['cash' => 1000000, 'equity' => ['paid_up_capital' => 1000000]],
            'expenses' => [['tab_type' => 'fixed_recurring', 'amount' => 20000, 'frequency' => 'monthly']],
        ], $override));
    }

    public function test_tax_is_the_profit_before_tax_times_the_tax_rate_every_month(): void
    {
        $m = $this->study(1, 50000);

        foreach ($this->series($m, 'ebt') as $month => $ebt) {
            $this->assertMoney(30000, $ebt, $month);
            $this->assertMoney(6750, $this->at($m, $month, 'income_tax'), $month);        // 30,000 × 22.5 %
            $this->assertMoney(23250, $this->at($m, $month, 'net_profit'), $month);
        }
    }

    public function test_the_tax_rate_comes_from_the_study(): void
    {
        $this->assertMoney(9000, $this->at($this->study(1, 50000, ['tax' => 30]), '2026-01', 'income_tax'));
        $this->assertMoney(0, $this->at($this->study(1, 50000, ['tax' => 0]), '2026-01', 'income_tax'));
    }

    public function test_net_profit_is_profit_before_tax_minus_tax(): void
    {
        $m = $this->study(1, [50000, 0, 50000, 50000, 50000, 50000, 50000, 50000, 50000, 50000, 50000, 50000]);

        foreach ($this->series($m, 'ebt') as $month => $ebt) {
            $this->assertMoney($ebt - $this->at($m, $month, 'income_tax'), $this->at($m, $month, 'net_profit'), $month);
        }
    }

    public function test_a_year_that_loses_money_overall_pays_no_tax_in_any_month(): void
    {
        $m = $this->study(1, 10000);                                      // 10,000 income, 20,000 rent

        foreach ($this->series($m, 'income_tax') as $month => $tax) {
            $this->assertMoney(0, $tax, $month);
        }
    }

    public function test_when_the_year_loses_even_its_profitable_months_pay_no_tax(): void
    {
        // 2 profitable months (+30,000 each) and 10 loss months (−20,000 each): total −140,000
        $m = $this->study(1, [50000, 50000, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]);

        $this->assertMoney(30000, $this->at($m, '2026-01', 'ebt'));
        $this->assertMoney(0, $this->at($m, '2026-01', 'income_tax'));
        $this->assertMoney(30000, $this->at($m, '2026-01', 'net_profit'));
    }

    public function test_when_the_year_profits_its_loss_months_reduce_the_tax(): void
    {
        // 3 loss months (−20,000) then 9 profitable months (+30,000): total +210,000
        $m = $this->study(1, [0, 0, 0, 50000, 50000, 50000, 50000, 50000, 50000, 50000, 50000, 50000]);

        $this->assertMoney(-4500, $this->at($m, '2026-01', 'income_tax'));   // −20,000 × 22.5 %
        $this->assertMoney(6750, $this->at($m, '2026-04', 'income_tax'));
        $this->assertMoney(210000 * 0.225, array_sum($this->series($m, 'income_tax')), 'total tax', 0.05);
    }

    // 2026 loses 120,000 (10,000 income − 20,000 rent a month); 2027 earns 360,000 (30,000 a month). 2027 is taxed on
    // 360,000 − 120,000 = 240,000 → 54,000, i.e. 30,000 × 54,000 ÷ 360,000 = 4,500 a month, paid in April 2028.
    public function test_a_loss_year_is_deducted_from_the_next_years_profit(): void
    {
        $m = $this->study(3, array_merge(array_fill(0, 12, 10000), array_fill(0, 12, 50000), array_fill(0, 12, 50000)));

        $this->assertMoney(0, $this->at($m, '2026-06', 'income_tax'));
        $this->assertMoney(-10000, $this->at($m, '2026-06', 'net_profit'));
        $this->assertMoney(0, $this->at($m, '2026-12', 'bs_tax_payable'));
        $this->assertMoney(4500, $this->at($m, '2027-06', 'income_tax'));
        $this->assertMoney(54000, $this->at($m, '2027-12', 'bs_tax_payable'));
        $this->assertMoney(54000, $this->at($m, '2028-04', 'tax_paid'));
        $this->assertMoney(6750, $this->at($m, '2028-06', 'income_tax'));                     // the loss is used up
        $this->assertBalanced($m);
    }

    // 2026 earns 360,000 (tax 81,000); 2027 loses 120,000. A loss is carried forward, never back: 2027 has no tax and
    // a net loss of 120,000. (Before, the study's total was positive, so 2027 got a tax credit of 27,000 and a net
    // loss of 93,000.)
    public function test_a_loss_after_a_profitable_year_gives_no_tax_credit(): void
    {
        $m = $this->study(2, array_merge(array_fill(0, 12, 50000), array_fill(0, 12, 10000)));

        $this->assertMoney(81000, $this->at($m, '2027-04', 'tax_paid'));
        $this->assertMoney(0, $this->at($m, '2027-06', 'income_tax'));
        $this->assertMoney(-120000, array_sum(array_filter($this->series($m, 'net_profit'), fn ($k) => str_starts_with($k, '2027'), ARRAY_FILTER_USE_KEY)));
        $this->assertBalanced($m);
    }

    public function test_the_tax_builds_up_as_a_payable_during_the_year(): void
    {
        $m = $this->study(1, 50000);

        $this->assertMoney(6750, $this->at($m, '2026-01', 'bs_tax_payable'));
        $this->assertMoney(13500, $this->at($m, '2026-02', 'bs_tax_payable'));
        $this->assertMoney(81000, $this->at($m, '2026-12', 'bs_tax_payable'));
    }

    public function test_last_years_tax_is_paid_in_april_of_the_next_year_and_the_payable_falls(): void
    {
        $m = $this->study(2, 50000);

        foreach (['2026-04', '2026-12', '2027-01', '2027-03', '2027-05'] as $month) {
            $this->assertMoney(0, $this->at($m, $month, 'tax_paid'), "no payment in {$month}");
        }
        $this->assertMoney(81000, $this->at($m, '2027-04', 'tax_paid'));                    // 12 × 6,750

        $this->assertMoney(101250, $this->at($m, '2027-03', 'bs_tax_payable'));             // 81,000 + 3 × 6,750
        $this->assertMoney(27000, $this->at($m, '2027-04', 'bs_tax_payable'));              // year 1 paid; 4 months of year 2 owed
    }

    public function test_nothing_is_paid_in_april_when_nothing_was_accrued(): void
    {
        $m = $this->study(2, 10000);                                      // loss-making

        foreach ($this->series($m, 'tax_paid') as $month => $paid) {
            $this->assertMoney(0, $paid, $month);
        }
        $this->assertMoney(0, $this->at($m, '2027-04', 'bs_tax_payable'));
    }

    public function test_the_tax_payment_leaves_the_cash_flow_in_april(): void
    {
        $m = $this->study(2, 50000);

        $this->assertMoney(-81000, $this->at($m, '2027-04', 'cf_tax_paid'));
        $this->assertMoney(0, $this->at($m, '2027-03', 'cf_tax_paid'));
        $this->assertMoney(0, $this->at($m, '2027-05', 'cf_tax_paid'));
    }
}
