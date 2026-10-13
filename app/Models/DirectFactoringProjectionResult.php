<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * DirectFactoringProjectionResult
 *
 * Stores the monthly aggregated output of the Direct Factoring calculation
 * engine. One row per study per calendar month.
 *
 * Table: direct_factoring_projection_results
 *
 * New columns added via migrations:
 *   - oda_interest_expense     (decimal 18,4) — ODA facility interest only
 *                                               bank_interest_expense = bridge interest only
 *   - new_disbursements_bridge (decimal 18,4) — net disbursements from bridge rows only
 *   - new_disbursements_oda    (decimal 18,4) — net disbursements from ODA rows only
 *   - face_value_collected     (decimal 18,2) — face value of invoices that matured this month;
 *                                               used as principal_collected equivalent in CF builder
 *
 * These splits allow the Financial Results aggregator to:
 *   1. Show ODA interest separately in the Income Statement.
 *   2. Track the revolving ODA facility balance in the Balance Sheet (bs_oda).
 */
class DirectFactoringProjectionResult extends Model
{
    protected $table = 'direct_factoring_projection_results';

    protected $fillable = [
        'study_id',
        'month',                    // date: YYYY-MM-01

        // Portfolio
        'new_face_value',
        'new_disbursements',        // total net disbursements (bridge + ODA)
        'new_disbursements_bridge', // bridge rows net disbursements only — NEW
        'new_disbursements_oda',    // ODA rows net disbursements only — NEW
        'outstanding_portfolio',    // outstanding face-value at month-end
        'face_value_collected',     // face value of invoices that matured this month (cash inflow)

        // Revenue (P&L)
        'discount_fee_recognised',  // deferred revenue amortised to P&L this month
        'corridor_adjustment',      // CBE rate change adjustment (straight to P&L)
        'admin_fee_income',         // origination admin fee (one-time at disbursement)

        // ECL (IFRS 9)
        'ecl_provision',            // monthly ECL cost = ECL balance change

        // Liability
        'deferred_revenue',         // closing deferred revenue balance (B/S liability)

        // Funding cost (P&L) — now split by funding type
        'bank_interest_expense',    // bridge MTL interest only — was combined, now split
        'oda_interest_expense',     // ODA facility interest only — NEW

        // Bridge repayment tracking (B/S)
        'bank_principal_repaid',    // bridge principal repaid at maturity (reduces bs_portfolio_loans)

        // BS running balances — pre-computed by DirectFactoringController at calculate time.
        // Read directly by FinancialResultsAggregator.
        // bs_accrued_revenue: always 0 for DF — discount fee is deferred revenue (liability),
        //                     not accrued revenue (asset). Kept for schema consistency.
        // bs_accrued_expense: bridge bank interest accrued not yet paid (resets at maturity).
        //                     Overdraft rows = 0 (interest paid monthly, no accrual builds up).
        'bs_accrued_revenue',
        'bs_accrued_expense',

        // Metadata
        'active_contracts',
        'is_calculated',
    ];

    protected $casts = [
        'study_id'                 => 'integer',
        'month'                    => 'date',
        'new_face_value'           => 'float',
        'new_disbursements'        => 'float',
        'new_disbursements_bridge' => 'float',
        'new_disbursements_oda'    => 'float',
        'outstanding_portfolio'    => 'float',
        'face_value_collected'     => 'float',
        'discount_fee_recognised'  => 'float',
        'corridor_adjustment'      => 'float',
        'admin_fee_income'         => 'float',
        'ecl_provision'            => 'float',
        'deferred_revenue'         => 'float',
        'bank_interest_expense'    => 'float',
        'oda_interest_expense'     => 'float',
        'bank_principal_repaid'    => 'float',
        'bs_accrued_revenue'       => 'float',
        'bs_accrued_expense'       => 'float',
        'active_contracts'         => 'integer',
        'is_calculated'            => 'boolean',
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
     * Total funding cost = bridge interest + ODA interest.
     * Matches what the aggregator adds to total_funding_cost in FinancialResults.
     */
    public function getTotalFundingCostAttribute(): float
    {
        return ($this->bank_interest_expense ?? 0.0)
             + ($this->oda_interest_expense  ?? 0.0);
    }

    /**
     * Net revenue contribution = discount_fee_recognised
     *   + corridor_adjustment + admin_fee_income.
     */
    public function getNetRevenueAttribute(): float
    {
        return ($this->discount_fee_recognised ?? 0.0)
             + ($this->corridor_adjustment     ?? 0.0)
             + ($this->admin_fee_income        ?? 0.0);
    }

    /**
     * Gross spread = net_revenue − total_funding_cost − ecl_provision.
     */
    public function getGrossSpreadAttribute(): float
    {
        return $this->net_revenue
             - $this->total_funding_cost
             - ($this->ecl_provision ?? 0.0);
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