<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MicrofinanceProjectionResult extends Model
{
    protected $table = 'microfinance_projection_results';

    protected $fillable = [
        'study_id',
        'source',
        'month_index',
        'new_disbursements',
        'new_disbursements_oda',
        'outstanding_portfolio',
        'interest_income',
        'setup_fee_income',
        'admin_fee_income',
        'ecl_provision',
        'bank_funding_cost',
        'oda_funding_cost',
        'equity_funding_cost',
        'principal_collected',
        'active_contracts',
        'new_contracts',
        'manpower_cost',
        'manpower_cc_breakdown',
    ];

    protected $casts = [
        'month_index'           => 'integer',
        'new_disbursements'     => 'float',
        'new_disbursements_oda' => 'float',
        'outstanding_portfolio' => 'float',
        'interest_income'       => 'float',
        'setup_fee_income'      => 'float',
        'admin_fee_income'      => 'float',
        'ecl_provision'         => 'float',
        'bank_funding_cost'     => 'float',
        'oda_funding_cost'      => 'float',
        'equity_funding_cost'   => 'float',
        'principal_collected'   => 'float',
        'active_contracts'      => 'integer',
        'new_contracts'         => 'integer',
        'manpower_cost'         => 'float',
        'manpower_cc_breakdown' => 'array',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class);
    }
}