<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class FinancialStudy extends Model
{
    use HasFactory;

    protected $fillable = [
        'company_id',
        'name',
        'study_currency',
        'study_start_date',
        'duration_years',
        'study_end_date',
        'operation_start_date',
        'corporate_tax_rate',
        'required_investment_return_pct',
        'perpetual_growth_rate_pct',
        'general_assumptions',
        'projections',
        'extra_equity_injections',
        'products',
        'comments',
        'is_dashboard_study',
    ];

    protected $casts = [
        'study_start_date'               => 'date',
        'study_end_date'                 => 'date',
        'general_assumptions'            => 'array',
        'projections'                    => 'array',
        'products'                       => 'array',
        'corporate_tax_rate'             => 'decimal:4',
        'required_investment_return_pct' => 'decimal:4',
        'perpetual_growth_rate_pct'      => 'decimal:4',
        'extra_equity_injections'        => 'array',
        'is_dashboard_study'             => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    // ── Sukuk Issuance relationships ──────────────────────────────────────────

    public function sukukIssuanceRows()
    {
        return $this->hasMany(SukukIssuanceProjectionRow::class, 'study_id')
                    ->orderBy('row_order');
    }

    public function sukukIssuanceResults()
    {
        return $this->hasMany(SukukIssuanceProjectionResult::class, 'study_id')
                    ->orderBy('month');
    }
}