<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MicrofinanceNewBranchConfig extends Model
{
    protected $table = 'microfinance_new_branch_configs';

    protected $fillable = [
        'study_id',
        'scope_type',

        // Section 1 — New branch opening batches
        // Stored as a JSON array of objects:
        // [ { count, start_date, operation_date, rou_amount,
        //     rou_duration_months, rou_annual_increase_pct, rou_discount_rate_pct }, ... ]
        'branch_openings',

        // Section 2 — Product mix & flat rates for new branches
        // Stored as a JSON array of objects:
        // [ { product_name, tenor_months, grace_months,
        //     early_payment_installments_count, avg_loan_amount, funded_by,
        //     product_mix_monthly[24], flat_rate_monthly[24] }, ... ]
        'product_mix_config',

        // Section 3 — General branch staff hiring (per new branch, relative months 0-23)
        // [ { position, initial_count, hiring_by_month[24] }, ... ]
        'manpower_hiring',

        // Section 4 — Loan officers hiring & cases (per new branch, relative months 0-23)
        // [ { position, initial_count, hiring_by_month[24] }, ... ]
        'new_loan_officers_hiring',
        // [ { position, cases_by_month[24] }, ... ]
        'new_loan_officers_cases',

        // Section 5 — Per-branch recurring expenses
        // [ { expense_category, expense_name, monthly_amount,
        //     payment_terms, vat_rate, withhold_rate }, ... ]
        'branch_expenses',
    ];

    protected $casts = [
        'branch_openings'          => 'array',
        'product_mix_config'       => 'array',
        'manpower_hiring'          => 'array',
        'new_loan_officers_hiring' => 'array',
        'new_loan_officers_cases'  => 'array',
        'branch_expenses'          => 'array',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class);
    }
}