<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * DirectFactoringProjectionRow
 *
 * Represents one client / invoice category row in a Direct Factoring
 * sales projection. Each row carries its own funding mode (bridge or oda),
 * tenor, spread rate, and monthly face-value amounts.
 *
 * Table: direct_factoring_projection_rows
 *
 * New columns added via migrations:
 *   - funding_oda_pct  (json) — monthly ODA funding % (complement of equity for ODA rows)
 *   - funding_oda_rate (json) — monthly ODA lending rate % (added to Net CBE for interest)
 */
class DirectFactoringProjectionRow extends Model
{
    protected $table = 'direct_factoring_projection_rows';

    protected $fillable = [
        'study_id',
        'row_order',
        'investing_category',
        'funding_mode',           // 'bridge' | 'oda'
        'invoice_tenor_days',
        'spread_rate',
        'face_value_monthly',     // json: array[totalMonths] of face values
        'admin_fee_monthly',      // json: array[totalMonths] of admin fee %
        'ecl_rate_monthly',       // json: array[totalMonths] of ECL rate %
        'funding_equity_pct',     // json: array[totalMonths] of equity %
        'funding_loans_pct',      // json: array[totalMonths] of bank debt % (bridge rows)
        'funding_loans_rate',     // json: array[totalMonths] of bank MTL rate % (bridge rows)
        'funding_oda_pct',        // json: array[totalMonths] of ODA % (oda rows) — NEW
        'funding_oda_rate',       // json: array[totalMonths] of ODA lending rate % (oda rows) — NEW
        'is_calculated',
    ];

    protected $casts = [
        'study_id'           => 'integer',
        'row_order'          => 'integer',
        'invoice_tenor_days' => 'integer',
        'spread_rate'        => 'float',
        'face_value_monthly' => 'array',
        'admin_fee_monthly'  => 'array',
        'ecl_rate_monthly'   => 'array',
        'funding_equity_pct' => 'array',
        'funding_loans_pct'  => 'array',
        'funding_loans_rate' => 'array',
        'funding_oda_pct'    => 'array',
        'funding_oda_rate'   => 'array',
        'is_calculated'      => 'boolean',
    ];

    // ── Relationships ─────────────────────────────────────────────────────────

    public function study(): BelongsTo
    {
        return $this->belongsTo(FinancialStudy::class, 'study_id');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    /**
     * Only bridge-funded rows.
     */
    public function scopeBridge($query)
    {
        return $query->where('funding_mode', 'bridge');
    }

    /**
     * Only ODA-funded rows.
     */
    public function scopeOda($query)
    {
        return $query->where('funding_mode', 'oda');
    }

    /**
     * Ordered by row_order (natural insertion order).
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('row_order');
    }

    // ── Accessors ─────────────────────────────────────────────────────────────

    /**
     * Whether this row uses an ODA facility for funding.
     */
    public function getIsOdaAttribute(): bool
    {
        return $this->funding_mode === 'oda';
    }

    /**
     * Whether this row uses a Bank Bridge (MTL) for funding.
     */
    public function getIsBridgeAttribute(): bool
    {
        return $this->funding_mode === 'bridge';
    }

    /**
     * Total face value across all months.
     */
    public function getTotalFaceValueAttribute(): float
    {
        return array_sum($this->face_value_monthly ?? []);
    }

    /**
     * Term in months derived from tenor days (ceil to nearest month).
     */
    public function getTermMonthsAttribute(): int
    {
        return max(1, (int) ceil($this->invoice_tenor_days / 30));
    }
}