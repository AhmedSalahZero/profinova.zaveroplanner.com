<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * App\Models\LeasingProjectionRow
 *
 * One row = one lease contract configuration entered by the user
 * in the Leasing Sales Projection form.
 *
 * The LoanEngine service reads these rows to generate amortisation
 * schedules, which are aggregated into LeasingProjectionResult.
 *
 * @property int         $id
 * @property int         $study_id
 * @property int         $row_order
 * @property string|null $investing_category
 * @property string      $loan_nature           'fixed_at_end' | 'fixed_at_beginning'
 * @property string      $loan_type             'normal' | 'step_up' | etc.
 * @property string      $installment_interval  'monthly' | 'quarterly' | 'semi_annual'
 * @property int         $tenor_months
 * @property int         $grace_months
 * @property float       $spread_rate           lending margin %
 * @property string|null $disbursement_month    'YYYY-MM'
 * @property string      $installment_interval_step  'semi_annual' | 'annual'
 * @property float       $step_pct
 * @property array|null  $portfolio_by_year     JSON array of floats per study year
 * @property array|null  $admin_fee_monthly     JSON array of monthly admin fee rates
 * @property array|null  $ecl_rate_monthly      JSON array of monthly ECL rates
 * @property bool        $is_calculated
 */
class LeasingProjectionRow extends Model
{
    protected $table = 'leasing_projection_rows';

    protected $fillable = [
        'study_id',
        'row_order',
        'investing_category',
        'loan_nature',
        'loan_type',
        'installment_interval',
        'tenor_months',
        'grace_months',
        'spread_rate',
        'disbursement_month',
        'installment_interval_step',
        'step_pct',
        'portfolio_by_year',
        'admin_fee_monthly',
        'ecl_rate_monthly',
        'is_calculated',
    ];

    protected $casts = [
        'tenor_months'    => 'integer',
        'grace_months'    => 'integer',
        'row_order'       => 'integer',
        'spread_rate'     => 'float',
        'step_pct'        => 'float',
        'is_calculated'   => 'boolean',
        'portfolio_by_year'  => 'array',   // auto JSON encode/decode
        'admin_fee_monthly'  => 'array',
        'ecl_rate_monthly'   => 'array',
    ];

    // ── Relationships ─────────────────────────────────────────────────────────

    public function study(): BelongsTo
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /**
     * Convert loan_nature to the timing string the LoanEngine expects.
     * 'fixed_at_end'       → 'end'
     * 'fixed_at_beginning' → 'begin'
     */
    public function paymentTiming(): string
    {
        return $this->loan_nature === 'fixed_at_beginning' ? 'begin' : 'end';
    }

    /**
     * Build the params array ready to pass directly into LoanEngine::generate().
     * The controller passes in the annual_rate (CBE corridor + spread).
     */
    public function toLoanEngineParams(float $annualRate, string $disbursementDate): array
    {
        return [
            'principal'            => 0,   // set per-disbursement in the calculation loop
            'annual_rate'          => $annualRate,
            'term_months'          => $this->tenor_months,
            'disbursement_date'    => $disbursementDate,
            'payment_timing'       => $this->paymentTiming(),
            'installment_interval' => $this->installment_interval,
            'schedule_type'        => $this->loan_type,
            'grace_months'         => $this->grace_months,
            'step_pct'             => $this->step_pct / 100,   // stored as % e.g. 5.00, engine wants 0.05
            'step_interval'        => $this->installment_interval_step,
        ];
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    public function scopeForStudy($query, int $studyId)
    {
        return $query->where('study_id', $studyId)->orderBy('row_order');
    }
}