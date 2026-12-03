<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Company subscription settings
    |--------------------------------------------------------------------------
    | Used when the super admin creates or edits a company (Subscription Start Date
    | and Subscription Duration), on the Companies list, and when a company user signs in.
    */

    // Shortest and longest subscription duration the super admin may enter, in months.
    'min_duration_months' => 1,
    'max_duration_months' => 120,   // 120 months = 10 years

    // From this many days before the end date, the Companies list shows the remaining time in red as days.
    'warning_days' => 30,

    // Used only to show the remaining time as "N months" on the Companies list.
    'display_days_per_month' => 30,

    // Shown on the sign-in page when a company user signs in after the subscription has ended.
    'expired_message' => 'Your company subscription has expired. Please contact your administrator to renew it.',

];
