<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudyActualResult extends Model
{
    protected $table = 'study_actual_results';

    protected $fillable = [
        'study_id',
        'month',
        'line_key',
        'actual_value',
        'notes',
        'entered_by',
    ];

    protected $casts = [
        'actual_value' => 'float',
    ];

    // ── Relationships ─────────────────────────────────────────────────
    public function study()
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }

    public function enteredBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'entered_by');
    }
}