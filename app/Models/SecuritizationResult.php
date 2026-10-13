<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SecuritizationResult extends Model
{
    protected $table = 'securitization_results';

    protected $fillable = [
        'study_id',
        'config_id',
        'revenue_stream',
        'disbursement_date',
        'securitization_date',
        'disbursement_amount',
        'schedule_amounts',
        'net_present_value',
        'interest_in_schedule',
        'profit_or_loss',
        'collection_revenue_total',
        'collection_revenue_monthly',
        'settlement_expense',
        'securitization_expense',
        'bank_facility_balance_at_sec',
    ];

    protected $casts = [
        'securitization_date'          => 'date',
        'disbursement_amount'          => 'float',
        'schedule_amounts'             => 'float',
        'net_present_value'            => 'float',
        'interest_in_schedule'         => 'float',
        'profit_or_loss'               => 'float',
        'collection_revenue_total'     => 'float',
        'collection_revenue_monthly'   => 'array',
        'settlement_expense'           => 'float',
        'securitization_expense'       => 'float',
        'bank_facility_balance_at_sec' => 'float',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class);
    }

    public function config()
    {
        return $this->belongsTo(SecuritizationConfig::class, 'config_id');
    }
}