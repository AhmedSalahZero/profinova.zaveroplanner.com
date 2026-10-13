<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerCreditSession extends Model
{
    protected $fillable = [
        'company_id',
        'user_id',
        'session_name',
        'product_type',
        'overall_score',
        'overall_grade',
        'recommendation',
        'red_flags_count',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function criterionScores(): HasMany
    {
        return $this->hasMany(CustomerCreditCriterionScore::class, 'session_id');
    }

    public function kpiChecks(): HasMany
    {
        return $this->hasMany(CustomerCreditKpiCheck::class, 'session_id');
    }
}