<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class FsLineItem extends Model
{
    protected $fillable = [
        'fs_section_id',
        'label',
        'amount',
        'sort_order',
        'schedule_data',   // JSON — stores per-row schedule arrays (settlement, principal, interest, etc.)
    ];

    protected $casts = [
        'amount'        => 'decimal:2',
        'schedule_data' => 'array',    // auto encode/decode JSON
    ];

    public function section()
    {
        return $this->belongsTo(FsSection::class, 'fs_section_id');
    }

    public function settlementSchedules()
    {
        return $this->hasMany(FsSettlementSchedule::class, 'fs_line_item_id');
    }
}