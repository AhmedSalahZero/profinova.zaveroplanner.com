<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CreditRatingSession extends Model
{
    protected $fillable = [
        'company_id',
        'created_by',
        'session_name',
        'model_type',
        'overall_rating',
        'overall_ecl',
        'total_portfolio',
    ];

    protected $casts = [
        'overall_ecl'     => 'float',
        'total_portfolio' => 'float',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function streamResults(): HasMany
    {
        return $this->hasMany(CreditRatingStreamResult::class, 'session_id');
    }
}