<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KpiCompanyPreference extends Model
{
    protected $fillable = [
        'company_id',
        'kpi_definition_id',
        'is_hidden',
    ];

    protected $casts = [
        'is_hidden' => 'boolean',
    ];
}