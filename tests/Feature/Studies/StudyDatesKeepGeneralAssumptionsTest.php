<?php

namespace Tests\Feature\Studies;

use App\Services\StudySectionStatus;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the General Assumptions keep their values when the
//  study's dates change
//  Location: tests/Feature/Studies/StudyDatesKeepGeneralAssumptionsTest.php
//
//  Client complaint: "editing the CBE corridor does not keep the old data".
//  Rule: editing the study's start date or duration keeps every saved
//  rate; the CBE corridor, bank margins, surplus credit rate and minimum
//  cash stay on their calendar months; new months take the nearest saved
//  value; the calculated sections are flagged for a new calculation; and
//  the engine reads a month with nothing saved like the page does (the
//  month before it).
// ══════════════════════════════════════════════════════════════════
class StudyDatesKeepGeneralAssumptionsTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    /** A two-year study whose corridor falls from 27.25 % to 26.25 % in its last six months. */
    private function savedStudy(): array
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('manager', $company);
        $corridor = array_merge(array_fill(0, 18, 27.25), array_fill(0, 6, 26.25));
        $study = $this->makeStudy($company, [
            'duration_years' => 2,
            'general_assumptions' => [
                'salary_tax_rate' => 10, 'social_insurance_rate' => 11,
                'cbe_corridor' => $corridor,
                'margin_leasing' => array_fill(0, 24, 3),
                'credit_interest' => array_fill(0, 24, 0),
                'profit_employee_share' => [10, 12],
                'profit_dividend_type' => ['cash', 'shares'],
            ],
        ]);

        return [$company, $user, $study, $corridor];
    }

    private function threeYearForm(array $override = []): array
    {
        return $this->studyForm(array_merge([
            'duration_years' => 3,
            'revenues_multiplier' => 1, 'revenues_multiplier_weight' => 34,
            'ebitda_multiplier' => 1, 'ebitda_multiplier_weight' => 33,
            'equity_multiplier' => 1, 'equity_multiplier_weight' => 33,
            'cost_of_equity_pct' => 20, 'perpetual_growth_rate_pct' => 2,
        ], $override));
    }

    private function saved(int $studyId): array
    {
        return json_decode(DB::table('financial_studies')->where('id', $studyId)->value('general_assumptions'), true);
    }

    public function test_making_the_study_longer_keeps_the_saved_corridor_and_fills_the_new_months_with_the_last_rate(): void
    {
        [$company, $user, $study, $corridor] = $this->savedStudy();

        $this->actingAs($user)->put($this->studyUrl($company, $study->id), $this->threeYearForm())->assertRedirect();

        $ga = $this->saved($study->id);
        $this->assertCount(36, $ga['cbe_corridor']);
        $this->assertSame($corridor, array_slice($ga['cbe_corridor'], 0, 24));
        $this->assertSame(26.25, $ga['cbe_corridor'][24]);
        $this->assertSame(26.25, $ga['cbe_corridor'][35]);
        $this->assertSame(3, $ga['margin_leasing'][35]);
        $this->assertSame([10, 12, 12], $ga['profit_employee_share']);          // yearly plan inputs keep their order
        $this->assertSame(['cash', 'shares', 'shares'], $ga['profit_dividend_type']);
    }

    public function test_starting_the_study_a_year_earlier_keeps_each_rate_on_its_calendar_month(): void
    {
        [$company, $user, $study, $corridor] = $this->savedStudy();

        // January 2026 → January 2025, three years: the old months are 2026–2027, now months 12–35
        $this->actingAs($user)->put($this->studyUrl($company, $study->id), $this->threeYearForm(['start_date' => '2025-01']))->assertRedirect();

        $ga = $this->saved($study->id);
        $this->assertCount(36, $ga['cbe_corridor']);
        $this->assertSame(27.25, $ga['cbe_corridor'][12]);   // January 2026
        $this->assertSame(26.25, $ga['cbe_corridor'][30]);   // July 2027 (old index 18)
        $this->assertSame(26.25, $ga['cbe_corridor'][35]);   // December 2027
        $this->assertSame(27.25, $ga['cbe_corridor'][0]);    // the new year 2025 takes the first known rate
        $this->assertSame([10, 12, 12], $ga['profit_employee_share']);
    }

    public function test_changing_the_dates_flags_the_calculated_sections_for_a_new_calculation(): void
    {
        [$company, $user, $study] = $this->savedStudy();
        StudySectionStatus::markCalculated($study->id, 'leasing');
        $this->assertFalse((bool) DB::table('study_section_statuses')->where('study_id', $study->id)->where('section', 'leasing')->value('needs_recalculation'));

        $this->actingAs($user)->put($this->studyUrl($company, $study->id), $this->threeYearForm())->assertRedirect();

        $this->assertTrue((bool) DB::table('study_section_statuses')->where('study_id', $study->id)->where('section', 'leasing')->value('needs_recalculation'));
    }

    public function test_an_edit_that_keeps_the_dates_changes_no_rate_and_flags_nothing(): void
    {
        [$company, $user, $study, $corridor] = $this->savedStudy();
        StudySectionStatus::markCalculated($study->id, 'leasing');

        $this->actingAs($user)->put($this->studyUrl($company, $study->id), $this->studyForm(['name' => 'Renamed']))->assertRedirect();

        $this->assertSame($corridor, $this->saved($study->id)['cbe_corridor']);
        $this->assertFalse((bool) DB::table('study_section_statuses')->where('study_id', $study->id)->where('section', 'leasing')->value('needs_recalculation'));
    }

    public function test_the_page_refuses_rates_that_are_not_numbers(): void
    {
        [$company, $user, $study, $corridor] = $this->savedStudy();
        $url = $this->studyUrl($company, $study->id, 'general-assumptions');

        $this->actingAs($user)->post($url, ['assumptions' => ['cbe_corridor' => array_merge(array_fill(0, 23, 25), ['abc'])]])->assertSessionHasErrors('assumptions.cbe_corridor.23');
        $this->actingAs($user)->post($url, ['assumptions' => ['margin_leasing' => ['abc']]])->assertSessionHasErrors('assumptions.margin_leasing.0');
        $this->actingAs($user)->post($url, ['assumptions' => ['profit_dividend_type' => ['gold', 'cash']]])->assertSessionHasErrors('assumptions.profit_dividend_type.0');

        $this->assertSame($corridor, $this->saved($study->id)['cbe_corridor']);
    }

    public function test_a_month_with_no_saved_corridor_is_priced_at_the_month_before_not_at_22_percent(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('manager', $company);
        // a two-year study whose corridor was saved for its first year only (25 %)
        $study = $this->makeStudy($company, ['duration_years' => 2, 'products' => ['leasing'],
            'general_assumptions' => ['cbe_corridor' => array_fill(0, 12, 25), 'margin_leasing' => array_fill(0, 24, 2)]]);
        $url = $this->studyUrl($company, $study->id, 'sales/leasing');

        // 1,000,000 lent in January 2027 (month 12)
        $this->actingAs($user)->post($url, ['rows' => [$this->leasingRow(['monthly_amounts' => array_merge(array_fill(0, 12, 0), [1000000])])]]);
        $this->actingAs($user)->post($url . '/calculate');

        $february = DB::table('leasing_projection_results')->where('study_id', $study->id)->where('month', '2027-02-01')->first();
        // 25 % (the month before) + 2 % spread, on January's 31 days (the February row carries January's interest,
        // as in LeasingPageTest) = 23,250 — it used to be 22 % + 2 % = 20,666.67
        $this->assertEqualsWithDelta(1000000 * 0.27 * 31 / 360, (float) $february->interest_income, 0.01);
    }
}
