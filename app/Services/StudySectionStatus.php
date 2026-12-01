<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * FinVero NBFS — StudySectionStatus
 *
 * A lightweight service class for managing the study_section_statuses table.
 *
 * Usage examples:
 *
 *   // Mark a section as saved (not yet calculated):
 *   StudySectionStatus::markSaved($studyId, 'leasing');
 *
 *   // Mark a section as calculated and store a summary:
 *   StudySectionStatus::markCalculated($studyId, 'leasing', $summaryArray);
 *
 *   // When General Assumptions are saved — cascade stale flag to all sections:
 *   StudySectionStatus::invalidateAllExcept($studyId, 'general_assumptions');
 *
 *   // Read all statuses for a study (for passing to StudyBar Vue component):
 *   $statuses = StudySectionStatus::forStudy($studyId);
 *
 * All sections that can be tracked:
 */
class StudySectionStatus
{
    /**
     * All trackable section keys.
     * Used to initialise rows and to drive the cascade logic.
     */
    public const ALL_SECTIONS = [
        'setup',
        'opening_balance',
        'general_assumptions',
        // Sales projections
        'leasing',
        'direct_factoring',
        'reverse_factoring',
        'ijara_mortgage',
        'portfolio_mortgage',
        'consumer_finance',
        'sukuk',
        'sukuk_issuance',
        'micro_finance',
        'securitization',
        // Other projections
        'manpower',
        'expenses',
        'fixed_assets_general',
        'fixed_assets_per_employee',
        'fixed_assets_new_branches',
        // Output
        'financial_results',
    ];

    /**
     * Sections that depend on General Assumptions and must be
     * flagged stale when GA changes.
     */
    public const GA_DEPENDENTS = [
        'leasing',
        'direct_factoring',
        'reverse_factoring',
        'ijara_mortgage',
        'portfolio_mortgage',
        'consumer_finance',
        'sukuk',
        'sukuk_issuance',
        'micro_finance',
        'securitization',
        'expenses',          // expenses as % of revenues
        'financial_results',
    ];

    // ─────────────────────────────────────────────────────────────────
    // READ
    // ─────────────────────────────────────────────────────────────────

    /**
     * Return all statuses for a study as an associative array:
     * [ 'leasing' => ['is_saved'=>true, 'is_calculated'=>false, 'needs_recalculation'=>false], ... ]
     *
     * Missing sections default to all-false.
     */
    public static function forStudy(int $studyId): array
    {
        $rows = DB::table('study_section_statuses')
            ->where('study_id', $studyId)
            ->get(['section', 'is_saved', 'is_calculated', 'needs_recalculation',
                   'saved_at', 'calculated_at'])
            ->keyBy('section')
            ->toArray();

        $result = [];
        foreach (self::ALL_SECTIONS as $key) {
            if (isset($rows[$key])) {
                $row = $rows[$key];
                $result[$key] = [
                    'is_saved'            => (bool) $row->is_saved,
                    'is_calculated'       => (bool) $row->is_calculated,
                    'needs_recalculation' => (bool) $row->needs_recalculation,
                    'saved_at'            => $row->saved_at,
                    'calculated_at'       => $row->calculated_at,
                ];
            } else {
                $result[$key] = [
                    'is_saved'            => false,
                    'is_calculated'       => false,
                    'needs_recalculation' => false,
                    'saved_at'            => null,
                    'calculated_at'       => null,
                ];
            }
        }

        return $result;
    }

    /**
     * Get the pre-calculated summary for a section.
     * Used by Financial Results to read without re-calculating.
     */
    public static function getSummary(int $studyId, string $section): ?array
    {
        $row = DB::table('study_section_statuses')
            ->where('study_id', $studyId)
            ->where('section', $section)
            ->value('calculated_summary');

        return $row ? json_decode($row, true) : null;
    }

    // ─────────────────────────────────────────────────────────────────
    // WRITE
    // ─────────────────────────────────────────────────────────────────

    /**
     * Mark a section as saved (data persisted, not yet calculated).
     * Called at the end of every "Save" button handler.
     */
    public static function markSaved(int $studyId, string $section): void
    {
        // If this section was calculated before, its results no longer match the inputs that were just saved:
        // it becomes STALE (yellow, "Recalculate") instead of staying green. A section that was never
        // calculated simply becomes "saved, not calculated" (blue).
        $wasCalculated = (bool) DB::table('study_section_statuses')
            ->where('study_id', $studyId)
            ->where('section', $section)
            ->value('is_calculated');

        self::upsert($studyId, $section, [
            'is_saved'            => true,
            'needs_recalculation' => $wasCalculated,
            'saved_at'            => now(),
        ]);
    }

    /**
     * Mark a section as calculated and store an optional summary.
     * Called after the calculation engine runs successfully.
     *
     * @param array|null $summary  Any serialisable data for Financial Results to read
     */
    public static function markCalculated(int $studyId, string $section, ?array $summary = null): void
    {
        self::upsert($studyId, $section, [
            'is_saved'             => true,
            'is_calculated'        => true,
            'needs_recalculation'  => false,
            'calculated_at'        => now(),
            'calculated_summary'   => $summary ? json_encode($summary) : null,
        ]);
    }

    /**
     * Flag a section as needing recalculation (data changed beneath it).
     * Does NOT clear is_calculated — the old numbers remain visible until recalculated.
     */
    public static function flagStale(int $studyId, string $section): void
    {
        DB::table('study_section_statuses')
            ->where('study_id', $studyId)
            ->where('section', $section)
            ->update([
                'needs_recalculation' => true,
                'updated_at'          => now(),
            ]);
    }

    /**
     * When General Assumptions are saved, cascade the stale flag to all
     * sections that depend on GA values.
     *
     * Call this at the END of saveGeneralAssumptionsStep() in the controller,
     * AFTER saving GA data.
     */
    public static function invalidateDependentsOfGA(int $studyId): void
    {
        // Mark GA itself as saved
        self::markSaved($studyId, 'general_assumptions');

        self::flagDependentsOfGA($studyId);
    }

    /**
     * Flags every section that depends on GA values as needing a recalculation, without touching the GA status
     * itself (e.g. the study's dates changed, so the saved results no longer match).
     */
    public static function flagDependentsOfGA(int $studyId): void
    {
        DB::table('study_section_statuses')
            ->where('study_id', $studyId)
            ->whereIn('section', self::GA_DEPENDENTS)
            ->update([
                'needs_recalculation' => true,
                'updated_at'          => now(),
            ]);
    }

    // ─────────────────────────────────────────────────────────────────
    // INTERNAL
    // ─────────────────────────────────────────────────────────────────

    private static function upsert(int $studyId, string $section, array $data): void
    {
        $exists = DB::table('study_section_statuses')
            ->where('study_id', $studyId)
            ->where('section', $section)
            ->exists();

        if ($exists) {
            DB::table('study_section_statuses')
                ->where('study_id', $studyId)
                ->where('section', $section)
                ->update(array_merge($data, ['updated_at' => now()]));
        } else {
            DB::table('study_section_statuses')->insert(array_merge([
                'study_id'   => $studyId,
                'section'    => $section,
                'created_at' => now(),
                'updated_at' => now(),
            ], $data));
        }
    }
}