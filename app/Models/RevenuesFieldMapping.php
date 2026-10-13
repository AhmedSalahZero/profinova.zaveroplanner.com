<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RevenuesFieldMapping extends Model
{
    protected $table = 'revenues_field_mappings';

    protected $fillable = [
        'company_id',
        'field_key',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];
}