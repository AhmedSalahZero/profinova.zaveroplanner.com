<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManpowerProjectionResult extends Model
{
    protected $fillable = [
        'study_id',
        'month',
        'month_index',
        'gross_salary_cost',
        'net_salary_cost',
        'salary_taxes_expense',
        'social_ins_expense',
        'salary_taxes_payable',
        'social_ins_payable',
        'department_breakdown',
    ];

    protected $casts = [
        'month'                  => 'date',
        'gross_salary_cost'      => 'float',
        'net_salary_cost'        => 'float',
        'salary_taxes_expense'   => 'float',
        'social_ins_expense'     => 'float',
        'salary_taxes_payable'   => 'float',
        'social_ins_payable'     => 'float',
        'department_breakdown'   => 'array',
    ];

    public function study(): BelongsTo
    {
        return $this->belongsTo(FinancialStudy::class);
    }
}