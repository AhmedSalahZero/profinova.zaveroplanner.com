<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Phase 7: the rows of studies that no longer exist. Deleting a study left the rows of the tables with no foreign key
 * to financial_studies (fix O, phase 2 — microfinance_branch_expense_results, among others); the tables with a
 * cascading foreign key cannot keep any. The command lists every such row by table and, with --force, deletes them in
 * one transaction. It finds the tables itself: every table with a study_id / financial_study_id column and no
 * foreign key on it.
 *
 *   php artisan finvero:prune-orphan-study-rows           (list only)
 *   php artisan finvero:prune-orphan-study-rows --force   (delete)
 */
class PruneOrphanStudyRowsCommand extends Command
{
    protected $signature = 'finvero:prune-orphan-study-rows {--force : delete the rows listed (without it nothing is deleted)}';

    protected $description = 'List (and with --force delete) the rows of financial studies that no longer exist';

    public function handle(): int
    {
        $orphans = [];
        foreach ($this->studyTables() as $table => $column) {
            $count = DB::table($table)->whereNotIn($column, DB::table('financial_studies')->select('id'))->count();
            if ($count > 0) {
                $orphans[$table] = [$column, $count];
            }
        }

        $this->table(['table', 'column', 'rows of deleted studies'], array_map(fn ($t, $o) => [$t, $o[0], $o[1]], array_keys($orphans), $orphans));
        $total = array_sum(array_column($orphans, 1));
        if (! $this->option('force')) {
            $this->line("{$total} rows of deleted studies. Nothing deleted: add --force to delete them.");

            return self::SUCCESS;
        }
        DB::transaction(function () use ($orphans) {
            foreach ($orphans as $table => [$column]) {
                DB::table($table)->whereNotIn($column, DB::table('financial_studies')->select('id'))->delete();
            }
        });
        $this->line("{$total} rows of deleted studies deleted.");

        return self::SUCCESS;
    }

    /** @return array<string, string> table => its study column, for the tables with no foreign key on that column */
    private function studyTables(): array
    {
        $tables = [];
        foreach (Schema::getTables(DB::getDatabaseName()) as $table) {   // this database only (not every one the user sees)
            $name = $table['name'];
            if ($name === 'financial_studies') {
                continue;
            }
            $columns = Schema::getColumnListing($name);
            $column = in_array('study_id', $columns, true) ? 'study_id' : (in_array('financial_study_id', $columns, true) ? 'financial_study_id' : null);
            if ($column === null) {
                continue;
            }
            $guarded = collect(Schema::getForeignKeys($name))->contains(fn (array $fk) => $fk['columns'] === [$column] && $fk['foreign_table'] === 'financial_studies');
            if (! $guarded) {
                $tables[$name] = $column;
            }
        }
        ksort($tables);

        return $tables;
    }
}
