<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class IjaraProjectionRow extends Model
{
    protected $table = 'ijara_projection_rows';

    protected $fillable = [
        'study_id', 'row_order',
        'property_type', 'loan_nature', 'loan_type',
        'installment_interval', 'tenor_months', 'grace_months',
        'spread_rate', 'installment_interval_step', 'step_pct',
        'portfolio_by_year',
        'admin_fee_monthly', 'ecl_rate_monthly',
        'funding_equity_pct', 'funding_equity_rate',
        'funding_loans_pct',  'funding_loans_rate',
        'is_calculated',
    ];

    protected $casts = [
        'portfolio_by_year'   => 'array',
        'admin_fee_monthly'   => 'array',
        'ecl_rate_monthly'    => 'array',
        'funding_equity_pct'  => 'array',
        'funding_equity_rate' => 'array',
        'funding_loans_pct'   => 'array',
        'funding_loans_rate'  => 'array',
        'is_calculated'       => 'boolean',
    ];
}