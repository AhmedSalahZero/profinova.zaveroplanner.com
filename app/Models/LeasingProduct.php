<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class LeasingProduct extends Model
{
    protected $fillable = ['company_id', 'name', 'is_default', 'is_active', 'sort_order'];

    protected $casts = [
        'is_default' => 'boolean',
        'is_active'  => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}