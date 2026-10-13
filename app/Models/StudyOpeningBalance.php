<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudyOpeningBalance extends Model
{
    protected $table = 'study_opening_balances';

    protected $fillable = [
        'financial_study_id',
        'as_of_date',
        'notes',
        'is_balanced',

        // Scalar
        'cash_bank',

        // Asset JSON columns
        'fixed_assets',
        'lt_investments',
        'other_lt_assets',
        'rou_assets',
        'portfolio',
        'other_debtors',

        // Liability JSON columns
        'liabilities_data',
        'lease_rent_liabilities',
        'other_creditors',
        'lt_bank_loans',
        'other_lt_liabilities',

        // Equity JSON column
        'equity_data',

        // Computed decimal totals
        'total_assets',
        'total_liabilities',
        'total_equity',
        'total_net_fa',
    ];

    protected $casts = [
        'as_of_date'  => 'date',
        'is_balanced' => 'boolean',

        // Scalar
        'cash_bank' => 'float',

        // Asset JSON — auto-encode on write, auto-decode on read
        'fixed_assets'           => 'array',
        'lt_investments'         => 'array',
        'other_lt_assets'        => 'array',
        'rou_assets'             => 'array',
        'portfolio'              => 'array',
        'other_debtors'          => 'array',

        // Liability JSON
        'liabilities_data'       => 'array',
        'lease_rent_liabilities' => 'array',
        'other_creditors'        => 'array',
        'lt_bank_loans'          => 'array',
        'other_lt_liabilities'   => 'array',

        // Equity JSON
        'equity_data'            => 'array',

        // Decimal totals
        'total_assets'      => 'float',
        'total_liabilities' => 'float',
        'total_equity'      => 'float',
        'total_net_fa'      => 'float',
    ];

    // ── Relationship ──────────────────────────────────────────────────────
    public function financialStudy(): BelongsTo
    {
        return $this->belongsTo(FinancialStudy::class, 'financial_study_id');
    }
}