<?php

namespace Tests\Feature\Studies;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — saving an expense's VAT and withholding (round 2, 3.3)
//  Location: tests/Feature/Studies/ExpenseTaxesSaveTest.php
//
//  The expenses page posts each row's VAT %, whether it is deductible and its withholding % (as Vero); the server keeps
//  them with the row and refuses a rate outside 0–100 %, since the engine takes the rate as typed (a VAT of 140 % would
//  charge 2.4 times the expense). A row saved before, without them, is saved as it is.
// ══════════════════════════════════════════════════════════════════
class ExpenseTaxesSaveTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private function rent(array $taxes): array
    {
        return array_merge(['tab_type' => 'fixed_recurring', 'amount' => 1000, 'frequency' => 'monthly', 'start_date' => '2026-01',
            'payment_policy' => ['preset' => 'cash', 'tranches' => [['pct' => 100, 'days' => 0]]]], $taxes);
    }

    private function saved(int $studyId): array
    {
        return json_decode((string) DB::table('financial_studies')->where('id', $studyId)->value('expenses_data'), true) ?? [];
    }

    public function test_the_vat_and_the_withholding_are_saved_with_the_expense(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);
        $study = $this->makeStudy($company);

        $this->actingAs($user)->postJson($this->studyUrl($company, $study->id, 'expenses'), [
            'expenses_data' => [$this->rent(['vat_rate' => 14, 'is_deductible' => true, 'withhold_tax_rate' => 1]), $this->rent([])],
            'submit_button' => 'save',
        ])->assertOk()->assertJson(['success' => true]);

        $rows = $this->saved($study->id);
        $this->assertSame([14, true, 1], [$rows[0]['vat_rate'], $rows[0]['is_deductible'], $rows[0]['withhold_tax_rate']]);
        $this->assertArrayNotHasKey('vat_rate', $rows[1], 'a row without taxes is kept as it was posted');
    }

    public function test_the_increase_interval_and_its_yearly_rates_are_saved_and_an_unknown_interval_is_refused(): void
    {
        // round 2 (Vero's model): every 3 / 6 / 12 months from the expense start, a rate per study year from the second
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);
        $study = $this->makeStudy($company);
        $url = $this->studyUrl($company, $study->id, 'expenses');

        $this->actingAs($user)->postJson($url, ['expenses_data' => [$this->rent(['increase_interval' => 'monthly'])], 'submit_button' => 'save'])
            ->assertStatus(422)->assertJsonValidationErrors('expenses_data.0.increase_interval');
        $this->actingAs($user)->postJson($url, ['expenses_data' => [$this->rent(['increase_interval' => 'quarterly', 'increase_rates' => [45, 25]])], 'submit_button' => 'save'])
            ->assertOk();

        $row = $this->saved($study->id)[0];
        $this->assertSame(['quarterly', [45, 25]], [$row['increase_interval'], $row['increase_rates']]);
    }

    public function test_a_rate_outside_0_to_100_percent_is_refused_and_nothing_is_saved(): void
    {
        $company = $this->makeCompany();
        $user = $this->makeUser('analyst', $company);
        $study = $this->makeStudy($company);

        foreach ([['vat_rate' => 140], ['vat_rate' => -14], ['withhold_tax_rate' => 101]] as $taxes) {
            $this->actingAs($user)->postJson($this->studyUrl($company, $study->id, 'expenses'), [
                'expenses_data' => [$this->rent($taxes)], 'submit_button' => 'save',
            ])->assertStatus(422)->assertJsonValidationErrors('expenses_data.0.'.array_key_first($taxes));
        }
        $this->assertSame([], $this->saved($study->id), 'nothing saved');
    }
}
