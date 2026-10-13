<?php
// FILE: app/Models/SukukProjectionRow.php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use App\Models\FinancialStudy;

class SukukProjectionRow extends Model
{
    protected $table = 'sukuk_projection_rows';

    protected $fillable = [
        'study_id',
        'row_order',
        'issuer_name',
        'sukuk_structure',
        'distribution_rate',
        'tenor_months',
        'distribution_frequency',
        'purchase_price_pct',
        'issuer_rating',
        'currency',
        'monthly_amounts',
        'ecl_rate_monthly',
        'custody_fee_monthly',
        'funding_equity_pct',
        'funding_bank_pct',
        'funding_oda_pct',
        'funding_bank_rate',
        'funding_oda_rate',
        'is_calculated',
    ];

    protected $casts = [
        'distribution_rate'   => 'float',
        'tenor_months'        => 'integer',
        'purchase_price_pct'  => 'float',
        'monthly_amounts'     => 'array',
        'ecl_rate_monthly'    => 'array',
        'custody_fee_monthly' => 'array',
        'funding_equity_pct'  => 'array',
        'funding_bank_pct'    => 'array',
        'funding_oda_pct'     => 'array',
        'funding_bank_rate'   => 'array',
        'funding_oda_rate'    => 'array',
        'is_calculated'       => 'boolean',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }
}