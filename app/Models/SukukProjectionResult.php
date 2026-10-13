<?php
// FILE: app/Models/SukukProjectionResult.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\FinancialStudy;

class SukukProjectionResult extends Model
{
    protected $table = 'sukuk_projection_results';

    protected $fillable = [
        'study_id',
        'month',
        'new_investments',
        'outstanding_portfolio',
        'distribution_income',
        'accrued_distribution',
        'cash_received',
        'premium_amortisation',
        'ecl_provision',
        'custody_fee_cost',
        'bank_funding_cost',
        'oda_funding_cost',
        'net_investment_income',
        'principal_matured',
        'active_tranches',
    ];

    protected $casts = [
        'month'                  => 'date',
        'new_investments'        => 'float',
        'outstanding_portfolio'  => 'float',
        'distribution_income'    => 'float',
        'accrued_distribution'   => 'float',
        'cash_received'          => 'float',
        'premium_amortisation'   => 'float',
        'ecl_provision'          => 'float',
        'custody_fee_cost'       => 'float',
        'bank_funding_cost'      => 'float',
        'oda_funding_cost'       => 'float',
        'net_investment_income'  => 'float',
        'principal_matured'      => 'float',
        'active_tranches'        => 'integer',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }
}