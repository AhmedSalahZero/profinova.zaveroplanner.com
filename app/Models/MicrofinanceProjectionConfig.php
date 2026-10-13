<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class MicrofinanceProjectionConfig extends Model
{
    protected $table = 'microfinance_projection_configs';

    protected $fillable = [
        'study_id', 'planning_mode', 'existing_branches_count',
        'admin_fee_monthly', 'ecl_rate_monthly',
        'setup_fee_rate_monthly', 'setup_fee_duration_monthly',
        'funding_equity_pct', 'funding_loans_pct', 'funding_oda_pct',
        'funding_loans_rate', 'funding_oda_rate',
    ];

    protected $casts = [
        'existing_branches_count'     => 'integer',
        'admin_fee_monthly'           => 'array',
        'ecl_rate_monthly'            => 'array',
        'setup_fee_rate_monthly'      => 'array',
        'setup_fee_duration_monthly'  => 'array',
        'funding_equity_pct'          => 'array',
        'funding_loans_pct'           => 'array',
        'funding_oda_pct'             => 'array',
        'funding_loans_rate'          => 'array',
        'funding_oda_rate'            => 'array',
    ];

    public function study() { return $this->belongsTo(FinancialStudy::class); }
}