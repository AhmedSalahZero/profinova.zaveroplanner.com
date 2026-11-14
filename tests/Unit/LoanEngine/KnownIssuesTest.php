<?php

namespace Tests\Unit\LoanEngine;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Tests\Concerns\BuildsLoans;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — LoanEngine: capitalised grace on quarterly / semi-annual loans
//  Location: tests/Unit/LoanEngine/KnownIssuesTest.php
//
//  When a grace period capitalises the interest (grace_cap, step_up_grace, step_down_grace)
//  on a quarterly or semi-annual loan:
//    · the closing balance on the payment row of a grace period is the balance the NEXT
//      period opens with (it includes the WHOLE period's interest, not only the last month's);
//    · the summary total interest counts all the interest earned, including the interest
//      added to the balance, exactly like monthly loans do.
// ══════════════════════════════════════════════════════════════════
class KnownIssuesTest extends TestCase   // (kept under this name so test history stays comparable)
{
    use BuildsLoans;

    public static function capitalisingLoans(): array
    {
        $sets = [];
        foreach (['grace_cap', 'step_up_grace', 'step_down_grace'] as $type) {
            foreach (['quarterly', 'semi_annual'] as $interval) {
                $sets["{$type}/{$interval}"] = [$type, $interval];
            }
        }

        return $sets;
    }

    #[DataProvider('capitalisingLoans')]
    public function test_the_closing_balance_of_a_grace_payment_row_includes_all_the_interest_of_that_period(string $type, string $interval): void
    {
        $result  = $this->loan(array_merge($this->optionsFor($type), ['installment_interval' => $interval, 'term_months' => 24]));
        $rows    = $this->rows($result);
        $graceRows = array_values(array_filter($rows, fn ($r) => $r['row_type'] === 'payment' && $r['is_grace']));

        foreach ($graceRows as $payment) {
            $next = $rows[array_search($payment, $rows, true) + 1];
            $this->assertMoney($payment['closing_balance'], $next['opening_balance'], "{$type} {$interval} {$payment['date']}");
        }
    }

    #[DataProvider('capitalisingLoans')]
    public function test_total_interest_includes_the_interest_added_to_the_balance(string $type, string $interval): void
    {
        $result = $this->loan(array_merge($this->optionsFor($type), ['installment_interval' => $interval, 'term_months' => 24]));
        $earned = $this->sum(array_slice($this->rows($result), 1), 'monthly_interest');

        $this->assertMoney($earned, $result['summary']['total_interest'], "{$type} {$interval}", 0.05);
    }

    #[DataProvider('capitalisingLoans')]
    public function test_a_grace_period_adds_exactly_the_interest_of_its_months_to_the_balance(string $type, string $interval): void
    {
        $result = $this->loan(array_merge($this->optionsFor($type), ['installment_interval' => $interval, 'term_months' => 24]));
        $rows   = array_slice($this->rows($result), 1);                                   // without the disbursement row

        foreach (array_values(array_unique(array_column($rows, 'period'))) as $period) {
            $inPeriod = array_values(array_filter($rows, fn ($r) => $r['period'] === $period));
            if (! $inPeriod[0]['is_grace']) {
                continue;
            }
            $opening  = $inPeriod[0]['opening_balance'];
            $interest = $this->sum($inPeriod, 'monthly_interest');
            $closing  = end($inPeriod)['closing_balance'];

            $this->assertMoney($opening + $interest, $closing, "{$type} {$interval} period {$period}", 0.011);
        }
    }
}
