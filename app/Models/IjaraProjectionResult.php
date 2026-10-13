<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IjaraProjectionResult extends Model
{
    protected $table = 'ijara_projection_results';

    protected $fillable = [
        'study_id', 'month',
        'interest_income',       // cash interest collected — payment rows only
        'accrued_revenue',       // interest earned not yet cash-received (accrual rows) — BS asset
        'admin_fee_income',
        'principal_collected',
        'outstanding_portfolio',
        'new_disbursements',
        'ecl_provision',
        'active_contracts',
        'equity_funding_cost',
        'debt_funding_cost',     // bank interest cash paid — payment rows only
        'accrued_expense',       // bank interest accrued not yet paid (accrual rows) — BS liability
        'bs_accrued_revenue',    // running BS balance: unearned client interest at month-end
        'bs_accrued_expense',    // running BS balance: unpaid bank interest at month-end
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
        'active_contracts'      => 'integer',
        'equity_funding_cost'   => 'float',
        'debt_funding_cost'     => 'float',
        'accrued_expense'       => 'float',
        'bs_accrued_revenue'    => 'float',
        'bs_accrued_expense'    => 'float',
    ];
}