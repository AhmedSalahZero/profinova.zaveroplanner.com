<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Company extends Model
{
    use SoftDeletes;

    protected $fillable = [
        'name',
        'trade_name',
        'legal_structure',
        'product_types',
        'enabled_features',
        'fiscal_year_start',
        'currency',
        'country',
        'city',
        'phone',
        'email',
        'website',
        'established_year',
        'parent_id',
        'notes',
        'is_active',
        'subscription_start_date',
        'subscription_duration_months',
        'subscription_end_date',
    ];

    protected $casts = [
        'product_types'     => 'array',
        'enabled_features'  => 'array',
        'is_active'         => 'boolean',
        'fiscal_year_start' => 'integer',
        'established_year'  => 'integer',
        'subscription_start_date' => 'date',
        'subscription_duration_months' => 'integer',
        'subscription_end_date' => 'date',
    ];

    // ── Relationships ────────────────────────────────────────────────────────────

    public function parent(): BelongsTo
    {
        return $this->belongsTo(Company::class, 'parent_id');
    }

    public function subsidiaries(): HasMany
    {
        return $this->hasMany(Company::class, 'parent_id');
    }

    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }
}