<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MicrofinanceBranchExpenseResult extends Model
{
    protected $table = 'microfinance_branch_expense_results';

    protected $fillable = [
        'study_id',
        'month_index',
        'expense_key',       // e.g. "mf_expense_0" — unique per item, stable across recalculation
        'label',             // display name shown in Income Statement / Cash Flow rows
        'pl_amount',         // P&L charge this month
        'cf_amount',         // cash paid this month (positive = outflow, negated by CashFlowBuilder)
        'bs_debtor_delta',   // Other Debtors delta this month (advance payment creates asset)
        'bs_creditor_delta', // Other Creditors delta this month (arrears payment creates liability)
    ];

    protected $casts = [
        'month_index'       => 'integer',
        'pl_amount'         => 'float',
        'cf_amount'         => 'float',
        'bs_debtor_delta'   => 'float',
        'bs_creditor_delta' => 'float',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class);
    }
}