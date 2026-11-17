<?php

namespace Tests\Feature\FinancialResults;

use Tests\Concerns\BuildsFinancialResults;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — VAT and withholding tax on expenses (3.3, round 2)
//  Location: tests/Feature/FinancialResults/ExpenseVatAndWithholdingTest.php
//
//  The user's decision: Vero's fields (VAT rate, deductible, withholding rate) with Vero's deductible-VAT bugs fixed,
//  the same rule in both systems. For an expense of B before VAT:
//   • expense: B when the VAT is deductible, B × (1 + VAT) when it is not
//   • invoice (what the payment policy pays): B × (1 + VAT); a deductible VAT is an asset (Recoverable VAT)
//   • withholding B × rate: kept from the supplier's payment, paid to the tax authority in January, April, July and
//     October (the balance at the end of the month before, as Vero)
//  Example: rent 1,000 a month from February, VAT 14 % deductible, withholding 1 %, cash → each month an expense of
//  1,000, 1,130 paid to the landlord, +140 recoverable VAT and +10 withholding payable; the 20 of February–March is
//  paid in April. Vero had: the 140 recorded nowhere (balance sheet off by 140 a month), a "% of" expense vanishing
//  (VAT = −expense), and a per-employee expense charged with its deductible VAT.
// ══════════════════════════════════════════════════════════════════
class ExpenseVatAndWithholdingTest extends TestCase
{
    // the cash flow keeps payments as outflows (negative): CashFlowBuilder B1
    use BuildsFinancialResults;

    private function study(array $expenses, array $results = [], array $streams = [], float $openingCash = 1000000): array
    {
        return $this->scenario([
            'tax'      => 0,
            'streams'  => $streams,
            'results'  => $results,
            'opening'  => ['cash' => $openingCash, 'equity' => ['paid_up_capital' => $openingCash]],
            'expenses' => $expenses,
        ]);
    }

    private function rent(array $o = []): array
    {
        return array_merge(['tab_type' => 'fixed_recurring', 'amount' => 1000, 'frequency' => 'monthly', 'start_date' => '2026-02',
            'vat_rate' => 14, 'is_deductible' => true, 'withhold_tax_rate' => 1], $o);
    }

    public function test_a_deductible_vat_is_recoverable_and_the_withholding_is_paid_quarterly(): void
    {
        $m = $this->study([$this->rent()]);

        $this->assertMoney(1000, $this->at($m, '2026-02', 'expense_0'), 'the expense is before VAT');
        $this->assertMoney(-1130, $this->at($m, '2026-02', 'cf_expense_0'), '1,140 invoiced − 10 withheld (a cash outflow)');
        $this->assertMoney(280, $this->at($m, '2026-03', 'bs_vat_recoverable'), '2 × 140');
        $this->assertMoney(20, $this->at($m, '2026-03', 'bs_withhold_tax_payable'), '2 × 10');
        $this->assertMoney(0, $this->at($m, '2026-03', 'cf_withhold_tax_paid'));
        $this->assertMoney(-20, $this->at($m, '2026-04', 'cf_withhold_tax_paid'), 'February and March, paid in April');
        $this->assertMoney(10, $this->at($m, '2026-04', 'bs_withhold_tax_payable'), "April's own");
        $this->assertMoney(1000000 - 2 * 1130, $this->at($m, '2026-03', 'bs_cash'));
        $this->assertBalanced($m);
    }

    public function test_a_vat_that_is_not_deductible_is_part_of_the_expense(): void
    {
        $m = $this->study([$this->rent(['is_deductible' => false])]);

        $this->assertMoney(1140, $this->at($m, '2026-02', 'expense_0'));
        $this->assertMoney(-1130, $this->at($m, '2026-02', 'cf_expense_0'));
        $this->assertMoney(0, $this->at($m, '2026-12', 'bs_vat_recoverable'));
        $this->assertBalanced($m);
    }

    public function test_an_expense_without_vat_or_withholding_is_unchanged(): void
    {
        $m = $this->study([$this->rent(['vat_rate' => 0, 'withhold_tax_rate' => 0])]);

        $this->assertMoney(1000, $this->at($m, '2026-02', 'expense_0'));
        $this->assertMoney(-1000, $this->at($m, '2026-02', 'cf_expense_0'));
        $this->assertMoney(0, $this->at($m, '2026-12', 'bs_withhold_tax_payable'));
        $this->assertBalanced($m);
    }

    public function test_a_percentage_expense_with_a_deductible_vat_does_not_vanish(): void
    {
        // a 1 % commission on 100,000 of leasing interest in January = 1,000; Vero worked the VAT out as −1,000, so the
        // expense and its payment were 0
        $results = ['leasing_projection_results' => array_merge(
            [['month' => '2026-01-01', 'interest_income' => 100000, 'new_disbursements' => 1000000, 'outstanding_portfolio' => 1000000]],
            array_map(fn ($i) => ['month' => sprintf('2026-%02d-01', $i), 'outstanding_portfolio' => 1000000], range(2, 12)),
        )];
        $m = $this->study([['tab_type' => 'percentage', 'rate' => 1, 'pct_basis' => 'pct_revenue', 'applied_streams' => ['leasing'],
            'start_date' => '2026-01', 'vat_rate' => 14, 'is_deductible' => true]], $results, ['leasing'], 2000000);

        $this->assertMoney(1000, $this->at($m, '2026-01', 'expense_0'));
        $this->assertMoney(-1140, $this->at($m, '2026-01', 'cf_expense_0'));
        $this->assertMoney(140, $this->at($m, '2026-01', 'bs_vat_recoverable'));
        $this->assertBalanced($m);
    }

    public function test_a_one_time_expense_is_invoiced_once_with_its_vat(): void
    {
        // 12,000 + 14 % VAT (deductible) in January, spread over 12 months: 13,680 paid in January, 1,000 a month of
        // expense, 12,000 prepaid released month by month, 1,680 recoverable VAT
        $m = $this->study([['tab_type' => 'one_time', 'amount' => 12000, 'amortization_months' => 12, 'start_date' => '2026-01',
            'vat_rate' => 14, 'is_deductible' => true]]);

        $this->assertMoney(-13680, $this->at($m, '2026-01', 'cf_expense_0'));
        $this->assertMoney(1000, $this->at($m, '2026-01', 'expense_0'));
        $this->assertMoney(11000, $this->at($m, '2026-01', 'bs_other_debtors'));
        $this->assertMoney(1680, $this->at($m, '2026-01', 'bs_vat_recoverable'));
        $this->assertMoney(0, $this->at($m, '2026-12', 'bs_other_debtors'));
        $this->assertBalanced($m);
    }

    public function test_a_one_time_expense_paid_quarterly_is_paid_once(): void
    {
        // 12,000 over 12 months with the quarterly policy: it was paid again in every quarter (48,000, with 36,000 left
        // as a prepaid expense in December); it is one invoice, paid once (as Vero)
        $m = $this->study([['tab_type' => 'one_time', 'amount' => 12000, 'amortization_months' => 12, 'start_date' => '2026-01',
            'payment_policy' => ['preset' => 'quarterly']]]);

        $paid = array_sum(array_map(fn ($ym) => $this->at($m, $ym, 'cf_expense_0'), array_map(fn ($i) => sprintf('2026-%02d', $i), range(1, 12))));
        $this->assertMoney(-12000, $paid);
        $this->assertMoney(-12000, $this->at($m, '2026-01', 'cf_expense_0'));
        $this->assertMoney(0, $this->at($m, '2026-12', 'bs_other_debtors'));
        $this->assertBalanced($m);
    }

    public function test_a_quarterly_policy_pays_the_invoice_with_its_vat_in_advance(): void
    {
        // rent 1,000 + 14 % VAT (not deductible) from February, paid quarterly in advance: February pays February–April
        // (3 × 1,140 = 3,420), and 2,280 is prepaid at the end of February
        $m = $this->study([$this->rent(['is_deductible' => false, 'withhold_tax_rate' => 0, 'payment_policy' => ['preset' => 'quarterly']])]);

        $this->assertMoney(-3420, $this->at($m, '2026-02', 'cf_expense_0'));
        $this->assertMoney(0, $this->at($m, '2026-03', 'cf_expense_0'));
        $this->assertMoney(2280, $this->at($m, '2026-02', 'bs_other_debtors'));
        $this->assertBalanced($m);
    }

    public function test_a_share_due_after_the_study_is_not_paid_in_it(): void
    {
        // Round 2 (synthetic scenario "expense-terms-and-taxes", as Vero): rent 1,000 a month from February, no tax, 40 %
        // paid 30 days after the invoice and 60 % after 360 days. In a 2026 study every 60 % share falls in 2027: it is
        // not paid, so December pays 40 % of November's invoice only and the year ends owing 11 × 600 + 400 (December's
        // own 40 %, due in January) = 7,000. It paid all of them in December, before they were due: 400 + 400 + 6,600.
        $m = $this->study([$this->rent(['vat_rate' => 0, 'withhold_tax_rate' => 0, 'payment_policy' => ['preset' => 'custom',
            'tranches' => [['pct' => 40, 'days' => 30], ['pct' => 60, 'days' => 360]]]])]);

        $this->assertMoney(-400, $this->at($m, '2026-12', 'cf_expense_0'), 'it was −7,400');
        $this->assertMoney(7000, $this->at($m, '2026-12', 'bs_other_creditors'));
        $this->assertBalanced($m);
    }
}
