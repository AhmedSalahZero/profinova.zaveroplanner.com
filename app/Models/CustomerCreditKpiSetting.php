<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerCreditKpiSetting extends Model
{
    protected $fillable = [
        'company_id',
        'kpi_key',
        'kpi_label',
        'threshold_operator',
        'threshold_value',
        'unit',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active'       => 'boolean',
        'threshold_value' => 'float',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}