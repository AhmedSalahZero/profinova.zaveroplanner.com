<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * ReverseFactoringProjectionResult
 *
 * Stores the monthly aggregated output of the Reverse Factoring calculation
 * engine. One row per study per calendar month.
 *
 * Table: reverse_factoring_projection_results
 *
 * Column added via migration 2026_03_14_211514:
 *   - bank_funding_cost (decimal 18,2) — monthly bank MTL interest expense
 *     for the reverse factoring portfolio. Read by FinancialResultsAggregator
 *     under streamColumnMap['reverse_factoring']['bank_cost_col'].
 */
class ReverseFactoringProjectionResult extends Model
{
    protected $table = 'reverse_factoring_projection_results';

    protected $fillable = [
        'study_id',
        'month',                 // date: YYYY-MM-01

        // Revenue (P&L)
        'interest_income',       // reverse factoring income recognised this month
        'admin_fee_income',      // admin / arrangement fee income
        'accrued_revenue',       // income accrued but not yet cash-received

        // ECL (IFRS 9)
        'ecl_provision',         // monthly ECL cost = ECL balance change

        // Funding cost (P&L) — NEW column from migration
        'bank_funding_cost',     // bank MTL interest expense for this month

        // Portfolio
        'new_disbursements',     // new reverse factoring disbursements this month
        'outstanding_portfolio', // outstanding portfolio at month-end
        'principal_collected',   // principal repaid / collected this month

        // Accruals
        'accrued_expense',       // accrued interest expense not yet paid

        // BS running balances — pre-computed by ReverseFactoringProjectionController
        // at calculate time. Read directly by FinancialResultsAggregator.
        'bs_accrued_revenue',    // running BS balance: unearned client interest (asset)
        'bs_accrued_expense',    // running BS balance: unpaid bank interest (liability)
    ];

    protected $casts = [
        'study_id'             => 'integer',
        'month'                => 'date',
        'interest_income'      => 'float',
        'admin_fee_income'     => 'float',
        'accrued_revenue'      => 'float',
        'ecl_provision'        => 'float',
        'bank_funding_cost'    => 'float',
        'new_disbursements'    => 'float',
        'outstanding_portfolio'=> 'float',
        'principal_collected'  => 'float',
        'accrued_expense'      => 'float',
        'bs_accrued_revenue'   => 'float',
        'bs_accrued_expense'   => 'float',
    ];

    // ── Relationships ─────────────────────────────────────────────────────────

    public function study(): BelongsTo
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    /**
     * Order by month date ascending (natural chronological order).
     */
    public function scopeChronological($query)
    {
        return $query->orderBy('month');
    }

    // ── Accessors ─────────────────────────────────────────────────────────────

    /**
     * Net revenue after funding cost and ECL.
     */
    public function getNetRevenueAttribute(): float
    {
        return ($this->interest_income   ?? 0.0)
             + ($this->admin_fee_income  ?? 0.0)
             + ($this->accrued_revenue   ?? 0.0)
             - ($this->bank_funding_cost ?? 0.0)
             - ($this->ecl_provision     ?? 0.0);
    }

    /**
     * Formatted month label e.g. "Jan 2026".
     */
    public function getMonthLabelAttribute(): string
    {
        return $this->month
            ? $this->month->format('M Y')
            : '—';
    }
}