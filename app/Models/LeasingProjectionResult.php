<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * App\Models\LeasingProjectionResult
 *
 * Monthly aggregated output of the Leasing calculation engine.
 * One row per calendar month of the study.
 *
 * Financial Results reads this table directly —
 * no re-running of the heavy LoanEngine at results time.
 *
 * @property int    $id
 * @property int    $study_id
 * @property string $month                 DATE stored as YYYY-MM-01
 * @property float  $interest_income       Cash interest collected this month (payment rows only)
 * @property float  $accrued_revenue       Interest earned but not yet cash-received (accrual rows) — BS asset
 * @property float  $admin_fee_income      Administration fees this month
 * @property float  $principal_collected   Principal repaid this month
 * @property float  $outstanding_portfolio Closing balance of all active leases
 * @property float  $new_disbursements     New portfolio added this month
 * @property float  $ecl_provision         ECL provision charge this month
 * @property float  $bank_funding_cost     Bank interest cash paid this month (payment rows only)
 * @property float  $accrued_expense       Bank interest accrued but not yet paid (accrual rows) — BS liability
 * @property float  $bs_accrued_revenue    Running BS balance: cumulative unearned client interest at month-end
 * @property float  $bs_accrued_expense    Running BS balance: cumulative unpaid bank interest at month-end
 * @property int    $active_contracts      Count of loan rows active this month
 */
class LeasingProjectionResult extends Model
{
    protected $table = 'leasing_projection_results';

    protected $fillable = [
        'study_id',
        'month',
        'interest_income',
        'accrued_revenue',
        'admin_fee_income',
        'principal_collected',
        'outstanding_portfolio',
        'new_disbursements',
        'ecl_provision',
        'bank_funding_cost',
        'accrued_expense',
        'bs_accrued_revenue',
        'bs_accrued_expense',
        'active_contracts',
    ];

    protected $casts = [
        'month'                 => 'date',
        'interest_income'       => 'float',
        'accrued_revenue'       => 'float',
        'admin_fee_income'      => 'float',
        'principal_collected'   => 'float',
        'outstanding_portfolio' => 'float',
        'new_disbursements'     => 'float',
        'ecl_provision'         => 'float',
        'bank_funding_cost'     => 'float',
        'accrued_expense'       => 'float',
        'bs_accrued_revenue'    => 'float',
        'bs_accrued_expense'    => 'float',
        'active_contracts'      => 'integer',
    ];

    // ── Relationships ─────────────────────────────────────────────────────────

    public function study(): BelongsTo
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    /** Get all monthly results for a study ordered chronologically */
    public function scopeForStudy($query, int $studyId)
    {
        return $query->where('study_id', $studyId)->orderBy('month');
    }

    /** Get results for a specific year (e.g. 2026) */
    public function scopeForYear($query, int $year)
    {
        return $query->whereYear('month', $year);
    }

    // ── Aggregation helpers ───────────────────────────────────────────────────

    /**
     * Total interest revenue for this month.
     * Includes both cash interest (payment rows) and accrued interest (accrual rows).
     * Both are recognised in P&L — they just differ in cash vs BS treatment.
     */
    public function totalInterestRevenue(): float
    {
        return $this->interest_income + $this->accrued_revenue;
    }

    /**
     * Total revenue for this month (interest + admin fees).
     */
    public function totalRevenue(): float
    {
        return $this->totalInterestRevenue() + $this->admin_fee_income;
    }

    /**
     * Net income contribution (revenue minus ECL provision).
     */
    public function netContribution(): float
    {
        return $this->totalRevenue() - $this->ecl_provision;
    }

    /**
     * Get annualised summary for a study — keyed by year.
     * Returns: [ 2026 => ['interest'=>..., 'admin_fee'=>..., 'ecl'=>..., 'portfolio'=>...], ... ]
     */
    public static function annualSummary(int $studyId): array
    {
        $rows = static::forStudy($studyId)->get();
        $summary = [];

        foreach ($rows as $row) {
            $year = $row->month->year;
            if (!isset($summary[$year])) {
                $summary[$year] = [
                    'interest_income'       => 0,
                    'admin_fee_income'      => 0,
                    'principal_collected'   => 0,
                    'ecl_provision'         => 0,
                    'new_disbursements'     => 0,
                    'closing_portfolio'     => 0,   // last month of year
                ];
            }
            $summary[$year]['interest_income']     += $row->interest_income;
            $summary[$year]['admin_fee_income']    += $row->admin_fee_income;
            $summary[$year]['principal_collected'] += $row->principal_collected;
            $summary[$year]['ecl_provision']       += $row->ecl_provision;
            $summary[$year]['new_disbursements']   += $row->new_disbursements;
            $summary[$year]['closing_portfolio']    = $row->outstanding_portfolio; // overwrite → ends up as Dec value
        }

        return $summary;
    }
}