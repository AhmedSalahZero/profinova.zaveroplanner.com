<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortfolioMortgageProjectionResult extends Model
{
    protected $table = 'portfolio_mortgage_projection_results';

    protected $fillable = [
        'study_id',
        'month',
        'new_face_value',
        'new_disbursements',
        'outstanding_portfolio',
        'discount_fee_recognised',
        'admin_fee_income',
        'ecl_provision',
        'accrued_revenue',
        'accrued_expense',
        'deferred_revenue',
        'bank_interest_expense',
        'bank_installment',
        'bank_loan_closing',
        'active_contracts',
        'principal_collected',
        'bank_principal_repaid',
    ];

    protected $casts = [
        'month'                    => 'date:Y-m-d',
        'new_face_value'           => 'float',
        'new_disbursements'        => 'float',
        'outstanding_portfolio'    => 'float',
        'discount_fee_recognised'  => 'float',
        'admin_fee_income'         => 'float',
        'ecl_provision'            => 'float',
        'accrued_revenue'          => 'float',
        'accrued_expense'          => 'float',
        'deferred_revenue'         => 'float',
        'bank_interest_expense'    => 'float',
        'bank_installment'         => 'float',
        'bank_loan_closing'        => 'float',
        'active_contracts'         => 'integer',
        'principal_collected'      => 'float',
        'bank_principal_repaid'    => 'float',
    ];

    // ── Relationships ──────────────────────────────────────────────────────────

    public function study(): BelongsTo
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }
}