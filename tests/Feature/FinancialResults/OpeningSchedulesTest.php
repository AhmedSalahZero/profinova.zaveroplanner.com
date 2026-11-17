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
}
