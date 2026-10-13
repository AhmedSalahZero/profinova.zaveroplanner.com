<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class MicrofinanceBranchExpense extends Model
{
    protected $table = 'microfinance_branch_expenses';

    protected $fillable = [
        'study_id', 'scope_type', 'row_order',
        'expense_category', 'expense_name',
        'start_date', 'end_date',
        'monthly_amount', 'payment_terms',
        'vat_rate', 'withhold_rate',
    ];

    protected $casts = [
        'monthly_amount' => 'float',
        'vat_rate'       => 'float',
        'withhold_rate'  => 'float',
        'row_order'      => 'integer',
    ];

    public function study() { return $this->belongsTo(FinancialStudy::class); }
}