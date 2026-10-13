<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerCreditSetting extends Model
{
    protected $fillable = [
        'company_id',
        'product_type',
        'criterion_key',
        'layer',
        'weight',
    ];

    public function company(): BelongsTo
    {
        return $this->belongsTo(Company::class);
    }
}