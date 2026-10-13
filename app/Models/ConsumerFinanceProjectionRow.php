<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ConsumerFinanceProjectionRow extends Model
{
    protected $table = 'consumer_finance_projection_rows';

    protected $fillable = [
        'study_id',
        'product_id',
        'product_name',
        'flat_rate_monthly',   // ← was flat_interest_rate (scalar), now monthly array
        'tenor_months',
        'grace_months',
        'funded_by',
        'row_order',
        'portfolio_by_year',
        'admin_fee_monthly',
        'ecl_rate_monthly',
        'funding_equity_pct',
        'funding_loans_pct',
        'funding_loans_rate',
        'funding_oda_pct',
        'funding_oda_rate',
    ];

    protected $casts = [
        'flat_rate_monthly'  => 'array',   // ← monthly flat rate grid (one value per month)
        'tenor_months'       => 'integer',
        'grace_months'       => 'integer',
        'funded_by'          => 'string',
        'row_order'          => 'integer',
        'portfolio_by_year'  => 'array',
        'admin_fee_monthly'  => 'array',
        'ecl_rate_monthly'   => 'array',
        'funding_equity_pct' => 'array',
        'funding_loans_pct'  => 'array',
        'funding_loans_rate' => 'array',
        'funding_oda_pct'    => 'array',
        'funding_oda_rate'   => 'array',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }
}