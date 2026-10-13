<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class BranchCategoryHistory extends Model {
    protected $fillable = ['company_branch_id','category','effective_from','changed_by'];
    protected $casts = ['effective_from'=>'date'];
    public function branch() { return $this->belongsTo(CompanyBranch::class, 'company_branch_id'); }
}