<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsumerFinanceProjectionResult extends Model
{
    protected $table = 'consumer_finance_projection_results';

    protected $fillable = [
        'study_id',
        'month',
        'date',
        'new_disbursements',
        'new_disbursements_oda',     // ← ADDED
        'outstanding_portfolio',
        'principal_collected',
        'interest_income',
        'admin_fee_income',
        'ecl_provision',
        'bank_funding_cost',
        'oda_funding_cost',
        'equity_funding_cost',
        'active_contracts',
    ];

    protected $casts = [
        'month'                 => 'integer',
        'date'                  => 'date',
        'new_disbursements'     => 'float',
        'new_disbursements_oda' => 'float',  // ← ADDED
        'outstanding_portfolio' => 'float',
        'principal_collected'   => 'float',
        'interest_income'       => 'float',
        'admin_fee_income'      => 'float',
        'ecl_provision'         => 'float',
        'bank_funding_cost'     => 'float',
        'oda_funding_cost'      => 'float',
        'equity_funding_cost'   => 'float',
        'active_contracts'      => 'integer',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }
}