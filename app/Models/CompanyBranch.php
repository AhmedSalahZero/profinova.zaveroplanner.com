<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class CompanyBranch extends Model {
    protected $fillable = ['company_id','branch_name','location','category','start_date','is_active','sort_order'];
    protected $casts = ['is_active'=>'boolean','start_date'=>'date'];
    public function company() { return $this->belongsTo(Company::class); }
    public function categoryHistory() { return $this->hasMany(BranchCategoryHistory::class); }
}