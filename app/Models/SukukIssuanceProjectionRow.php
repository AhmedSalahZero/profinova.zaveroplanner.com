<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SukukIssuanceProjectionRow extends Model
{
    use HasFactory;

    protected $table = 'sukuk_issuance_projection_rows';

    protected $fillable = [
        'study_id',
        'row_order',
        'tranche_name',
        'sukuk_structure',
        'rate_type',
        'distribution_rate',
        'margin_over_cbe',
        'repayment_type',
        'tenor_months',
        'distribution_frequency',
        'issue_price_pct',
        'issuance_cost',
        'investor_rating',
        'currency',
        'funding_use',
        'monthly_amounts',
        'is_calculated',
    ];

    protected $casts = [
        'monthly_amounts'   => 'array',
        'distribution_rate' => 'decimal:4',
        'margin_over_cbe'   => 'decimal:4',
        'issue_price_pct'   => 'decimal:4',
        'issuance_cost'     => 'decimal:2',
        'tenor_months'      => 'integer',
        'row_order'         => 'integer',
        'is_calculated'     => 'boolean',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }
}