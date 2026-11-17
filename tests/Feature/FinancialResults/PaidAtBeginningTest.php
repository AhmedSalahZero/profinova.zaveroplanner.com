<?php

namespace Tests\Feature\FinancialResults;

use App\Services\LoanEngine;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Leasing loans paid at the BEGINNING of each period ("Fixed Annuity (Begin)") (round 2)
//  Location: tests/Feature/FinancialResults/PaidAtBeginningTest.php
//
//  The user's decision (as Vero): a quarterly or semi-annual loan paid at the beginning pays in the FIRST month of each
//  period — a quarterly loan of January pays in January, April, July… — and that installment holds the period's interest
//  in advance, earned over the period's months. Until the period ends the interest collected in advance is a negative
//  accrued revenue (Vero's "Accrued Interest Revenues" shows it so), and the bank side the same (prepaid bank interest).
//  It used to pay in the third month (March, June…), a month before the loan paid at the end.
//  Found with the synthetic scenario "leasing-loan-types" (study 85 with every loan type × both natures): the January
//  disbursement month also counted such a loan twice in the portfolio (LeasingPageTest covers that fix).
//  Example (LoanEngine): 1,000,000 at 24 % (CBE 22 % + 2 %), quarterly over 12 months, paid at the beginning:
//  272,414.93 in January = 228,759.83 principal + 43,655.10 interest for January–March (on the 771,240.17 left after
//  the payment), earned 14,551.70 a month (a third each month, as Vero).
// ══════════════════════════════════════════════════════════════════
class PaidAtBeginningTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    public static function loansPaidAtTheBeginning(): array
    {
        $sets = [];
        foreach (['normal', 'step_up', 'grace_no_cap', 'grace_cap', 'step_up_grace', 'step_down_grace_no_cap'] as $type) {
            foreach (['monthly', 'quarterly', 'semi_annual'] as $interval) {
                $sets["{$type}/{$interval}"] = [$type, $interval];
            }
        }

        return $sets;
    }

    /** Calculates the Leasing page (1,000,000 in January 2026, 80 % bank funded) and returns the monthly Financial Results. */
    private function results(string $type, string $interval, int $tenor = 24): array
    {
        $company = $this->makeCompany();
        $user    = $this->makeUser('manager', $company);
        $study   = $this->makeStudy($company, ['products' => ['leasing'], 'duration_years' => 3, 'study_end_date' => '2028-12-31']);
        $url     = $this->studyUrl($company, $study->id, 'sales/leasing');
        $grace   = LoanEngine::takesGrace($type) ? 6 : 0;
        $step    = str_contains($type, 'step') ? ['step_pct' => 5, 'installment_interval_step' => 'annual'] : [];

        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(array_merge([
            'loan_nature' => 'fixed_at_beginning', 'loan_type' => $type, 'grace_months' => $grace, 'installment_interval' => $interval, 'tenor_months' => $tenor,
        ], $step))]])->assertSessionHasNoErrors();
        $this->actingAs($user)->post($url . '/calculate');

        return $this->props($this->actingAs($user)->get($this->studyUrl($company, $study->id, 'results')))['monthly'];
    }

    #[DataProvider('loansPaidAtTheBeginning')]
    public function test_the_balance_sheet_balances_every_month(string $type, string $interval): void
    {
        foreach ($this->results($type, $interval) as $month => $figures) {
            $this->assertEqualsWithDelta(0.0, $figures['bs_check'], 0.05, "{$type}/{$interval} {$month}");
        }
    }

    public function test_an_ijara_loan_paid_at_the_beginning_keeps_the_balance_sheet_balanced(): void
    {
        // Ijara adds up its schedules with its own code (IjaraProjectionController), changed the same way
        foreach (['normal', 'grace_cap', 'grace_no_cap'] as $type) {
            foreach (['quarterly', 'semi_annual'] as $interval) {
                $company = $this->makeCompany();
                $user    = $this->makeUser('manager', $company);
                $study   = $this->makeStudy($company, ['products' => ['ijara_mortgage'], 'duration_years' => 3, 'study_end_date' => '2028-12-31']);
                $url     = $this->studyUrl($company, $study->id, 'sales/ijara-mortgage');
                $this->actingAs($user)->post($url, ['rows' => [[
                    'property_type' => 'Residential', 'loan_nature' => 'fixed_at_beginning', 'loan_type' => $type, 'installment_interval' => $interval,
                    'tenor_months' => 24, 'grace_months' => LoanEngine::takesGrace($type) ? 6 : 0, 'spread_rate' => 2, 'monthly_amounts' => [1000000],
                ]]])->assertSessionHasNoErrors();
                $this->actingAs($user)->post($url . '/calculate');
                $monthly = $this->props($this->actingAs($user)->get($this->studyUrl($company, $study->id, 'results')))['monthly'];

                if ($type !== 'grace_cap') {   // a capitalised grace collects nothing: its interest is added to the loan
                    $this->assertGreaterThan(0, $monthly['2026-01']['ijara_mortgage_interest_income'] ?? $monthly['2026-01']['ijara_interest_income'] ?? 0, "{$type}/{$interval}: the first period is paid in January");
                }
                foreach ($monthly as $month => $figures) {
                    $this->assertEqualsWithDelta(0.0, $figures['bs_check'], 0.05, "ijara {$type}/{$interval} {$month}");
                }
            }
        }
    }

    public function test_a_quarterly_loan_pays_in_the_first_month_of_each_quarter_and_earns_the_interest_over_it(): void
    {
        $m = $this->results('normal', 'quarterly', 12);

        $this->assertEqualsWithDelta(43655.10, $m['2026-01']['leasing_interest_income'], 0.01, 'the quarter\'s interest, collected in January');
        $this->assertEqualsWithDelta(0, $m['2026-03']['leasing_interest_income'], 0.01, 'nothing in March (it was paid then)');
        $this->assertEqualsWithDelta(30262.06, $m['2026-04']['leasing_interest_income'], 0.01, 'April–June\'s, in April');
        $earned = array_sum(array_map(fn ($ym) => $m[$ym]['leasing_accrued_revenue'], ['2026-01', '2026-02', '2026-03']));
        $this->assertEqualsWithDelta(43655.10, $earned, 0.01, 'earned over January–March');
        $this->assertEqualsWithDelta(771240.17, $m['2026-01']['leasing_outstanding_portfolio'], 0.01, '1,000,000 − 228,759.83');
    }
}
