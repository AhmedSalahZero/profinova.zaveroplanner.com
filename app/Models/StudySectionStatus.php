<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * App\Models\StudySectionStatus
 *
 * Tracks the save/calculate/stale state of every section
 * within a financial study.
 *
 * @property int         $id
 * @property int         $study_id
 * @property string      $section               e.g. 'leasing', 'manpower'
 * @property bool        $is_saved
 * @property bool        $is_calculated
 * @property bool        $needs_recalculation
 * @property string|null $saved_at
 * @property string|null $calculated_at
 * @property array|null  $calculated_summary    decoded JSON
 * @property string      $created_at
 * @property string      $updated_at
 */
class StudySectionStatus extends Model
{
    protected $table = 'study_section_statuses';

    protected $fillable = [
        'study_id',
        'section',
        'is_saved',
        'is_calculated',
        'needs_recalculation',
        'saved_at',
        'calculated_at',
        'calculated_summary',
    ];

    protected $casts = [
        'is_saved'             => 'boolean',
        'is_calculated'        => 'boolean',
        'needs_recalculation'  => 'boolean',
        'saved_at'             => 'datetime',
        'calculated_at'        => 'datetime',
        'calculated_summary'   => 'array',   // auto JSON encode/decode
    ];

    // ── Relationships ─────────────────────────────────────────────────────────

    public function study(): BelongsTo
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    /** Get the status row for a specific section */
    public function scopeForSection($query, string $section)
    {
        return $query->where('section', $section);
    }

    /** Get all stale sections */
    public function scopeStale($query)
    {
        return $query->where('needs_recalculation', true);
    }

    /** Get all fully calculated and up-to-date sections */
    public function scopeCalculated($query)
    {
        return $query->where('is_calculated', true)->where('needs_recalculation', false);
    }

    // ── Helpers ───────────────────────────────────────────────────────────────

    /** True if this section is ready to contribute to Financial Results */
    public function isReady(): bool
    {
        return $this->is_calculated && ! $this->needs_recalculation;
    }

    /** Human-readable status label */
    public function statusLabel(): string
    {
        if ($this->is_calculated && ! $this->needs_recalculation) return 'Up to date';
        if ($this->needs_recalculation) return 'Needs recalculation';
        if ($this->is_saved) return 'Saved';
        return 'Not started';
    }
}