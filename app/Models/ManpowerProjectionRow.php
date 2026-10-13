<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ManpowerProjectionRow extends Model
{
    protected $fillable = [
        'study_id',
        'company_id',
        'manpower_title_id',
        'title_name',
        'department_name',
        'manpower_department_id',
        'net_salary',
        'salary_taxes_pct',
        'social_insurance_pct',
        'annual_increase_pct',
        'y1_count',
        'y2_count',
        'annual_count',
        'row_order',
    ];

    protected $casts = [
        'net_salary'           => 'float',
        'salary_taxes_pct'     => 'float',
        'social_insurance_pct' => 'float',
        'annual_increase_pct'  => 'float',
        'y1_count'             => 'array',
        'y2_count'             => 'array',
        'annual_count'         => 'array',
    ];

    public function study(): BelongsTo
    {
        return $this->belongsTo(FinancialStudy::class);
    }
}