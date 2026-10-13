<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesData extends Model
{
    protected $fillable = [
        'company_id',
        'upload_id',

        // Loan & Portfolio Identifiers
        'nbfs_revenue_stream',
        'branch',
        'zone',
        'governorate',
        'city',
        'product_category',
        'product_sub_category',
        'product',
        'ab_segment',               // A/B classification

        // Loan Details
        'loan_disbursement_date',
        'sales_rep',
        'approver',
        'customer_name',
        'gender',
        'age',
        'age_range',
        'business_sector',
        'business_sub_sector',
        'activity',

        // Loan Structure
        'loan_duration',            // in months
        'grace_period',             // in months
        'installment_count',
        'installment_interval',     // monthly / quarterly / semi-annual
        'early_installment_count',

        // Financials
        'flat_interest_rate',       // % per annum
        'loan_and_interest',        // total of loan + interest
        'loan_amount',
        'interest_amount',
        'installment_amount',
        'delay_type',               // Performing / Non-Performing
        'admin_fees',
    ];

    protected $casts = [
        'loan_disbursement_date'  => 'date',
        'age'                     => 'integer',
        'loan_duration'           => 'integer',
        'grace_period'            => 'integer',
        'installment_count'       => 'integer',
        'early_installment_count' => 'integer',
        'flat_interest_rate'      => 'decimal:4',
        'loan_and_interest'       => 'decimal:2',
        'loan_amount'             => 'decimal:2',
        'interest_amount'         => 'decimal:2',
        'installment_amount'      => 'decimal:2',
        'admin_fees'              => 'decimal:2',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }

    public function upload()
    {
        return $this->belongsTo(SalesUpload::class, 'upload_id');
    }
}