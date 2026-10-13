<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class MicrofinanceProjectionRow extends Model
{
    protected $table = 'microfinance_projection_rows';

    protected $fillable = [
        'study_id', 'scope_type', 'scope_id', 'scope_label', 'row_order',
        'product_name', 'tenor_months', 'grace_months',
        'early_payment_installments_count', 'funded_by',
        'flat_rate_monthly', 'portfolio_by_year', 'avg_amount_monthly',
        'product_mix_monthly', 'setup_fee_rate_monthly', 'setup_fee_duration_monthly',
    ];

    protected $casts = [
        'tenor_months'                     => 'integer',
        'grace_months'                     => 'integer',
        'early_payment_installments_count' => 'integer',
        'flat_rate_monthly'                => 'array',
        'portfolio_by_year'                => 'array',
        'avg_amount_monthly'               => 'array',
        'product_mix_monthly'              => 'array',
        'setup_fee_rate_monthly'           => 'array',
        'setup_fee_duration_monthly'       => 'array',
    ];

    public function study() { return $this->belongsTo(FinancialStudy::class); }
}