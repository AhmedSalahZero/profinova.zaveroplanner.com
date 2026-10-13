<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class SukukIssuanceProjectionResult extends Model
{
    use HasFactory;

    protected $table = 'sukuk_issuance_projection_results';

    protected $fillable = [
        'study_id',
        'month',

        // Cash Flow — Financing
        'proceeds_received',
        'distribution_paid',
        'principal_repaid',
        'issuance_cost_cash',

        // Balance Sheet — Liabilities
        'new_issuances',
        'outstanding_liability',
        'accrued_distribution',

        // Income Statement
        'distribution_cost',
        'prem_disc_amortisation',
        'issuance_cost_expense',
        'net_financing_cost',

        // Metadata
        'active_tranches',
    ];

    protected $casts = [
        'month'                  => 'date',
        'proceeds_received'      => 'decimal:2',
        'distribution_paid'      => 'decimal:2',
        'principal_repaid'       => 'decimal:2',
        'issuance_cost_cash'     => 'decimal:2',
        'new_issuances'          => 'decimal:2',
        'outstanding_liability'  => 'decimal:2',
        'accrued_distribution'   => 'decimal:2',
        'distribution_cost'      => 'decimal:2',
        'prem_disc_amortisation' => 'decimal:2',
        'issuance_cost_expense'  => 'decimal:2',
        'net_financing_cost'     => 'decimal:2',
        'active_tranches'        => 'integer',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }
}