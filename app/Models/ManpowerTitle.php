<?php
namespace App\Models;
use Illuminate\Database\Eloquent\Model;
class ManpowerTitle extends Model {
    protected $fillable = ['company_id','manpower_department_id','title_name','cost_center','is_branch_title','sort_order'];
    protected $casts = ['is_branch_title'=>'boolean'];
    public function department() { return $this->belongsTo(ManpowerDepartment::class, 'manpower_department_id'); }
}