<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RevenuesData extends Model
{
    protected $table = 'revenues_data';

    protected $fillable = [
        'company_id',
        'upload_id',
        'date',
        'revenue_stream',
        'product_category',
        'product_sub_category',
        'product',
        'lending_tenor',
        'installment_interval',
        'customer_name',
        'business_sector',
        'interest_revenues_amount',
        'admin_fees_revenues_amount',
        'corridor_change_amount',
        'other_revenues_amount',
    ];

    protected $casts = [
        'date'                        => 'date',
        'interest_revenues_amount'    => 'float',
        'admin_fees_revenues_amount'  => 'float',
        'corridor_change_amount'      => 'float',
        'other_revenues_amount'       => 'float',
    ];
}