<?php

namespace Tests\Feature\Console;

use Illuminate\Support\Facades\DB;
use Tests\Concerns\ActsOnStudies;
use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — the rows left by studies that were deleted (phase 7)
//  Location: tests/Feature/Console/PruneOrphanStudyRowsCommandTest.php
//
//  Deleting a study used to leave the rows of the tables with no foreign key to it (fix O). The command lists them
//  and deletes them only with --force; the rows of the studies that exist stay.
// ══════════════════════════════════════════════════════════════════
class PruneOrphanStudyRowsCommandTest extends TestCase
{
    use ActsOnStudies;
    use BuildsCompany;

    private function ijaraRow(int $studyId): array
    {
        return ['study_id' => $studyId, 'property_type' => 'Residential', 'tenor_months' => 12, 'grace_months' => 0,
            'portfolio_by_year' => json_encode([1000000]), 'created_at' => now(), 'updated_at' => now()];
    }

    public function test_the_rows_of_a_deleted_study_are_listed_and_deleted_only_with_force(): void
    {
        $study = $this->makeStudy($this->makeCompany());
        $gone = (int) DB::table('financial_studies')->max('id') + 1000;
        DB::table('ijara_projection_rows')->insert([$this->ijaraRow($study->id), $this->ijaraRow($gone), $this->ijaraRow($gone)]);
        DB::table('microfinance_branch_expense_results')->insert(['study_id' => $gone, 'month_index' => 0, 'expense_key' => 'rent', 'label' => 'Rent',
            'pl_amount' => 1000, 'cf_amount' => 1000, 'bs_debtor_delta' => 0, 'bs_creditor_delta' => 0, 'created_at' => now(), 'updated_at' => now()]);

        $this->artisan('finvero:prune-orphan-study-rows')
            ->expectsOutputToContain('ijara_projection_rows')
            ->expectsOutputToContain('Nothing deleted')
            ->assertSuccessful();
        $this->assertSame(2, DB::table('ijara_projection_rows')->where('study_id', $gone)->count(), 'a listing deletes nothing');

        $this->artisan('finvero:prune-orphan-study-rows', ['--force' => true])->assertSuccessful();

        $this->assertSame(0, DB::table('ijara_projection_rows')->where('study_id', $gone)->count());
        $this->assertSame(0, DB::table('microfinance_branch_expense_results')->where('study_id', $gone)->count());
        $this->assertSame(1, DB::table('ijara_projection_rows')->where('study_id', $study->id)->count(), 'the rows of a study that exists stay');
    }
}
