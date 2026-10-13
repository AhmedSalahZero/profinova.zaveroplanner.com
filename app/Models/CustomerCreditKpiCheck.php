<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerCreditKpiCheck extends Model
{
    protected $fillable = [
        'session_id',
        'kpi_key',
        'threshold_value',
        'threshold_operator',
        'actual_value',
        'passed',
        'threshold_overridden',
    ];

    protected $casts = [
        'passed'               => 'boolean',
        'threshold_overridden' => 'boolean',
        'actual_value'         => 'float',
        'threshold_value'      => 'float',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(CustomerCreditSession::class, 'session_id');
    }
}