<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SalesFieldMapping extends Model
{
    /**
     * Valid field_key values (match sales_data columns exactly):
     *
     * nbfs_revenue_stream, branch, zone, governorate, city,
     * product_category, product_sub_category, product, ab_segment,
     * loan_disbursement_date, sales_rep, approver, customer_name,
     * gender, age, age_range, business_sector, business_sub_sector, activity,
     * loan_duration, grace_period, installment_count, installment_interval,
     * early_installment_count, flat_interest_rate, loan_and_interest,
     * loan_amount, interest_amount, installment_amount, delay_type, admin_fees
     */
    protected $fillable = [
        'company_id',
        'field_key',
        'is_active',
        'sort_order',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function company()
    {
        return $this->belongsTo(Company::class);
    }
}