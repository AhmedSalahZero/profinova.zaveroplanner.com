<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerCreditCriterionScore extends Model
{
    protected $fillable = [
        'session_id',
        'criterion_key',
        'layer',
        'score',
        'notes',
    ];

    public function session(): BelongsTo
    {
        return $this->belongsTo(CustomerCreditSession::class, 'session_id');
    }
}