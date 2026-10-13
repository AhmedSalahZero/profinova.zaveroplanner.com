<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;

class MicrofinanceBranchPlanningStatus extends Model
{
    protected $table = 'microfinance_branch_planning_statuses';

    protected $fillable = [
        'study_id', 'branch_id',
        'is_saved', 'is_calculated', 'needs_recalculation',
        'last_saved_at', 'last_calculated_at',
    ];

    protected $casts = [
        'is_saved'              => 'boolean',
        'is_calculated'         => 'boolean',
        'needs_recalculation'   => 'boolean',
        'last_saved_at'         => 'datetime',
        'last_calculated_at'    => 'datetime',
    ];

    public function study()  { return $this->belongsTo(FinancialStudy::class); }
    public function branch() { return $this->belongsTo(Branch::class); }
}