<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StudyVarianceNote extends Model
{
    protected $table = 'study_variance_notes';

    protected $fillable = [
        'study_id',
        'month',
        'line_key',
        'variance_comment',
        'action_to_take',
        'priority',
        'created_by',
    ];

    protected $casts = [
        'priority' => 'string',
    ];

    public function study()
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }

    public function createdBy()
    {
        return $this->belongsTo(\App\Models\User::class, 'created_by');
    }
}