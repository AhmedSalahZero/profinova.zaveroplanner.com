<?php

namespace Tests\Feature\Securitization;

use Carbon\Carbon;
use Tests\Concerns\BuildsFinancialResults;
use Tests\Concerns\BuildsSecuritization;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Securitization of quarterly loans
//  Location: tests/Feature/Securitization/SecuritizationQuarterlyTest.php
//
//  Same sale as the other tests (January cohort sold on 1 April 2026) but the
//  Leasing loans are paid QUARTERLY. A quarterly loan pays one installment every
//  3 months, so interest builds up between payments (accrued interest) and the
//  cash interest is in the field interest_payment.
// ══════════════════════════════════════════════════════════════════
class SecuritizationQuarterlyTest extends TestCase
{
    use BuildsFinancialResults;
    use BuildsSecuritization;

    private function sale(): array
    {
        return [
            'disbursement_date' => '2026-01', 'securitization_date' => '2026-04-01', 'annual_discount_rate' => 10,
            'collection_revenue_rate' => 1, 'mtl_early_settlement_rate' => 1, 'securitization_expense' => 5000,
        ];
    }

    private function quarterly(array $override = []): array
    {
        return $this->securitized(array_merge(['interval' => 'quarterly', 'securitize' => [$this->sale()]], $override));
    }

    public function test_interest_in_the_schedule_is_the_cash_interest_of_the_quarterly_installments(): void
    {
        $r        = $this->quarterly()['results'][0];
        $expected = $this->expectedSale($this->clientLoan(1000000, '2026-01-01', 'quarterly'), '2026-04-01', 10, 1, 'quarterly');

        $this->assertGreaterThan(0, $r->interest_in_schedule);
        $this->assertMoney($expected['interest'], $r->interest_in_schedule, '', 0.05);
        $this->assertMoney($expected['amounts'], $r->schedule_amounts, '', 0.05);
    }

    public function test_the_gain_also_deducts_the_interest_accrued_but_not_yet_collected_at_the_end_of_march(): void
    {
        $r        = $this->quarterly()['results'][0];
        $schedule = $this->clientLoan(1000000, '2026-01-01', 'quarterly');

        $accrued = 0.0;                                                                         // February and March slices: earned, not yet received
        foreach ($schedule as $row) {
            if ($row['row_type'] === 'accrual' && substr($row['date'], 0, 7) < '2026-04') {
                $accrued += $row['monthly_interest'];
            }
        }
        $this->assertGreaterThan(0, $accrued);
        $this->assertMoney($r->net_present_value - ($r->schedule_amounts - $r->interest_in_schedule) - $accrued, $r->profit_or_loss, '', 0.05);
    }

    public function test_the_bank_balance_at_the_sale_is_the_principal_plus_the_bank_interest_accrued_by_then(): void
    {
        $r        = $this->quarterly()['results'][0];
        $schedule = $this->bankLoan(1000000, '2026-01-01', 'quarterly');

        $accrued = 0.0;
        foreach ($schedule as $row) {
            if ($row['row_type'] === 'accrual' && substr($row['date'], 0, 7) < '2026-04') {
                $accrued += $row['monthly_interest'];
            }
        }
        $principal = $this->balanceBefore($schedule, '2026-04');

        $this->assertMoney($principal + $accrued, $r->bank_facility_balance_at_sec, '', 0.05);
        $this->assertMoney($principal * 0.01, $r->settlement_expense, '', 0.05);                // the fee is on the principal only
    }

    public function test_the_balance_sheet_balances_every_month_without_credit_loss_provisions(): void
    {
        $this->assertBalanced($this->quarterly(['ecl_pct' => 0])['m']);
    }

    public function test_the_npv_discounts_each_installment_by_the_months_until_it_is_paid(): void
    {
        $r        = $this->quarterly()['results'][0];
        $schedule = $this->clientLoan(1000000, '2026-01-01', 'quarterly');
        $sec      = Carbon::parse('2026-04-01');

        $npv = 0.0;
        foreach ($schedule as $row) {
            if ($row['row_type'] === 'payment' && Carbon::parse($row['date'])->gte($sec)) {
                $months = $sec->diffInMonths(Carbon::parse($row['date'])) + 1;               // same convention as monthly loans: the sale month counts as month 1
                $npv   += $row['installment'] / pow(1 + 0.10 / 12, $months);
            }
        }

        $this->assertMoney($npv, $r->net_present_value, '', 0.05);                            // 1,164,405.31
        $this->assertMoney(1164405.31, $r->net_present_value, '', 0.05);
    }

    public function test_the_semi_annual_npv_also_discounts_by_months(): void
    {
        $r        = $this->securitized(['interval' => 'semi_annual', 'securitize' => [$this->sale()]])['results'][0];
        $schedule = $this->clientLoan(1000000, '2026-01-01', 'semi_annual');
        $sec      = Carbon::parse('2026-04-01');

        $npv = 0.0;
        foreach ($schedule as $row) {
            if ($row['row_type'] === 'payment' && Carbon::parse($row['date'])->gte($sec)) {
                $npv += $row['installment'] / pow(1 + 0.10 / 12, $sec->diffInMonths(Carbon::parse($row['date'])) + 1);
            }
        }

        $this->assertMoney($npv, $r->net_present_value, '', 0.05);
    }
}
