<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreditRatingStreamResult extends Model
{
    protected $fillable = [
        'session_id',
        'stream_key',
        'stream_label',
        'inputs',
        'portfolio_balance',
        'weighted_ecl',
        'rating',
        'suggested_ecl_min',
        'suggested_ecl_max',
    ];

    protected $casts = [
        'inputs'            => 'array',
        'portfolio_balance' => 'float',
        'weighted_ecl'      => 'float',
        'suggested_ecl_min' => 'float',
        'suggested_ecl_max' => 'float',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(CreditRatingSession::class, 'session_id');
    }
}