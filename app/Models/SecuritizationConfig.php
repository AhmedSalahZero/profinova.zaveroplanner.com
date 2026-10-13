<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecuritizationConfig extends Model
{
    protected $table = 'securitization_configs';

    protected $fillable = [
        'study_id',
        'revenue_stream',
        'disbursement_date',
        'securitization_date',
        'annual_discount_rate',
        'collection_revenue_rate',
        'mtl_early_settlement_rate',
        'securitization_expense',
        'row_order',
    ];

    protected $casts = [
        'securitization_date'       => 'date',
        'annual_discount_rate'      => 'float',
        'collection_revenue_rate'   => 'float',
        'mtl_early_settlement_rate' => 'float',
        'securitization_expense'    => 'float',
        'row_order'                 => 'integer',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class);
    }

    public function result()
    {
        return $this->hasOne(SecuritizationResult::class, 'config_id');
    }
}