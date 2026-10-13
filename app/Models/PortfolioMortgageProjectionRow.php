<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PortfolioMortgageProjectionRow extends Model
{
    protected $table = 'portfolio_mortgage_projection_rows';

    protected $fillable = [
        'study_id',
        'portfolio_name',
        'total_face_value',
        'tenor_months',
        'spread_rate',
        'purchase_month',
        'admin_fee_monthly',
        'ecl_rate_monthly',
        'funding_equity_pct',
        'funding_loans_pct',
        'funding_loans_rate',
        'is_calculated',
        'row_order',
    ];

    protected $casts = [
        'total_face_value'   => 'float',
        'spread_rate'        => 'float',
        'tenor_months'       => 'integer',
        'purchase_month'     => 'integer',
        'row_order'          => 'integer',
        'is_calculated'      => 'boolean',
        'admin_fee_monthly'  => 'array',
        'ecl_rate_monthly'   => 'array',
        'funding_equity_pct' => 'array',
        'funding_loans_pct'  => 'array',
        'funding_loans_rate' => 'array',
    ];

    // ── Relationships ──────────────────────────────────────────────────────────

    public function study(): BelongsTo
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }
}