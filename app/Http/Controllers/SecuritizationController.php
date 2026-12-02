<?php

namespace App\Http\Controllers;

use App\Support\StudyPeriod;
use App\Support\OperationStart;
use App\Services\StudySectionStatus;
use App\Services\SecuritizationCalculator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;

/**
 * FinVero NBFS — Securitization Controller
 *
 * Architecture:
 *  - securitization_configs  : one row per entry the user creates
 *  - securitization_results  : calculated summary per config row
 *
 * The "tagging" is VIRTUAL — we never touch source stream tables.
 * Deleting a config row is all that's needed to fully revert.
 *
 * Eligible streams: leasing, ijara_mortgage, micro_finance, consumer_finance
 * (Direct Factoring removed — short-term product, not eligible for securitization; Portfolio Mortgage removed on
 * 2026-12-02, the user's decision, as Vero: its sale left the cheques, the unearned discount and the bank loan on the
 * balance sheet)
 *
 * All calculation is done by App\Services\SecuritizationCalculator (shared with the
 * stream controllers). This controller only shows the page, saves the entries and
 * asks the service to calculate.
 *
 * Calculation flow per config row (performed by the service):
 *  1. Regenerate loan schedules for the disbursement cohort (same as Loan Report)
 *  2. Filter rows from securitization_date onward
 *  3. NPV = Σ [ installment / (1 + monthly_rate)^t ]
 *  4. Schedule Amounts = Σ remaining installments
 *  5. Interest in schedule = Σ interest column from sec. date onward
 *  6. Profit/Loss = npv − (schedule_amounts − interest_in_schedule)
 *                 = npv − principal_amounts_in_schedule
 *  7. Settlement Expense = bank_facility_balance_at_sec_date × mtl_early_settlement_rate
 *  8. Collection Revenue (monthly) = each period's installment × collection_revenue_rate
 *  9. Securitization Expense = fixed amount, expensed in securitization month
 */
class SecuritizationController extends Controller
{
    // ── Streams that can be securitized ──────────────────────────────────────
    const ELIGIBLE_STREAMS = [
        'leasing',
        'ijara_mortgage',
        'micro_finance',
        'consumer_finance',
    ];

    // ─────────────────────────────────────────────────────────────────────────
    //  HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    private function resolveStudy($companyId, $studyId): array
    {
        $company = DB::table('companies')->where('id', $companyId)->first();
        $study   = DB::table('financial_studies')->where('id', $studyId)->where('company_id', $companyId)->firstOrFail();
        return [$company, $study];
    }

    /**
     * A securitization month as the page posts it: the first of the month, 'YYYY-MM-01' (e.g. '2026-04-01'). The page
     * offers no other day: a row saved with another one showed no month and sent it back with every Save.
     */
    private static function isDate(mixed $date): bool
    {
        return is_string($date) && preg_match('/^\d{4}-(0[1-9]|1[0-2])-01$/', $date) === 1;
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  INDEX (GET)
    // ─────────────────────────────────────────────────────────────────────────

    public function index($companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $revenueStreams = json_decode($study->products ?? '[]', true) ?? [];

        // Active streams that are also securitization-eligible
        $eligibleStreams = array_values(array_intersect($revenueStreams, self::ELIGIBLE_STREAMS));

        // Load saved configs
        $configs = DB::table('securitization_configs')
            ->where('study_id', $studyId)
            ->orderBy('row_order')
            ->get()
            ->map(fn($c) => [
                'id'                      => $c->id,
                'revenue_stream'          => $c->revenue_stream,
                'disbursement_date'       => $c->disbursement_date,
                'securitization_date'     => $c->securitization_date,
                'annual_discount_rate'    => (float)$c->annual_discount_rate,
                'collection_revenue_rate' => (float)$c->collection_revenue_rate,
                'mtl_early_settlement_rate' => (float)$c->mtl_early_settlement_rate,
                'securitization_expense'  => (float)$c->securitization_expense,
                'row_order'               => $c->row_order,
            ])
            ->toArray();

        // Load calculated results
        $results = DB::table('securitization_results')
            ->where('study_id', $studyId)
            ->get()
            ->keyBy('config_id')
            ->map(fn($r) => [
                'config_id'                    => $r->config_id,
                'revenue_stream'               => $r->revenue_stream,
                'disbursement_date'            => $r->disbursement_date,
                'securitization_date'          => $r->securitization_date,
                'disbursement_amount'          => (float)$r->disbursement_amount,
                'schedule_amounts'             => (float)$r->schedule_amounts,
                'net_present_value'            => (float)$r->net_present_value,
                'interest_in_schedule'         => (float)$r->interest_in_schedule,
                'profit_or_loss'               => (float)$r->profit_or_loss,
                'collection_revenue_total'     => (float)$r->collection_revenue_total,
                'collection_revenue_monthly'   => json_decode($r->collection_revenue_monthly ?? '{}', true) ?? [],
                'settlement_expense'           => (float)$r->settlement_expense,
                'securitization_expense'       => (float)$r->securitization_expense,
                'bank_facility_balance_at_sec' => (float)$r->bank_facility_balance_at_sec,
            ])
            ->toArray();

        $sectionStatus = StudySectionStatus::forStudy((int)$studyId);

        return Inertia::render('FinancialStudies/Sales/SecuritizationProjection', [
            'company'         => ['id' => $company->id, 'name' => $company->name],
            'study'           => [
                'id'               => $study->id,
                'operation_start_index' => OperationStart::index($study),   // the page locks the months before it (round 2)
                'total_months' => StudyPeriod::months($study),   // to December of the last year (round 3, as Vero)
                'name'             => $study->name,
                'study_start_date' => $study->study_start_date,
                'duration_years'   => (int)($study->duration_years ?? 1),
            ],
            'revenueStreams'   => $revenueStreams,
            'eligibleStreams'  => $eligibleStreams,
            'configs'         => array_values($configs),
            'results'         => $results,
            'sectionStatuses' => $sectionStatus,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  SAVE (POST)
    // ─────────────────────────────────────────────────────────────────────────

    public function save(Request $request, $companyId, $studyId)
    {
        [$company, $study] = $this->resolveStudy($companyId, $studyId);

        $rows = $request->input('rows', []);

        // A row of a stream that cannot be securitized is dropped below, as before: the checks read the rows kept, each
        // with its number on the page (its months stopped the save with an error page, or refused a row never kept).
        // A row left on "— Select month —" was saved with an empty disbursement month, and the calculation stopped on it
        // (with it the Calculate of the stream sold); an empty securitization month was saved as the day of the save. Both
        // are refused, and what was saved before stays. Checked before the operation start, which reads the months
        // ('2026-13' stopped the save with an error page there).
        $kept = array_filter($rows, fn ($row) => in_array($row['revenue_stream'] ?? '', self::ELIGIBLE_STREAMS));
        foreach ($kept as $i => $row) {
            if (!SecuritizationCalculator::isDisbursementMonth($row['disbursement_date'] ?? null)) {
                throw ValidationException::withMessages([
                    "rows.{$i}.disbursement_date" => 'Row ' . ($i + 1) . ': choose the disbursement month.',
                ]);
            }
            if (!self::isDate($row['securitization_date'] ?? null)) {
                throw ValidationException::withMessages([
                    "rows.{$i}.securitization_date" => 'Row ' . ($i + 1) . ': choose the securitization month.',
                ]);
            }
            // loans are sold once they are lent (2026-12-02): the sale month may be the disbursement month, not before it
            if (SecuritizationCalculator::soldBeforeLent($row['disbursement_date'], $row['securitization_date'])) {
                throw ValidationException::withMessages([
                    "rows.{$i}.securitization_date" => 'Row ' . ($i + 1) . ': the securitization month cannot be before the disbursement month ('
                        . Carbon::parse($row['disbursement_date'] . '-01')->format('M Y') . ').',
                ]);
            }
        }

        // No portfolio is securitized before the operation start (round 2, as Vero's page, which shows the operation months
        // only): nothing is lent before it, so a disbursement or securitization month before it is refused
        OperationStart::rejectDateBefore($study, $kept, 'disbursement_date', 'disbursement month');
        OperationStart::rejectDateBefore($study, $kept, 'securitization_date', 'securitization');

        // Wipe and rewrite all configs for this study
        DB::table('securitization_configs')->where('study_id', $studyId)->delete();

        foreach ($rows as $order => $row) {
            $stream = $row['revenue_stream'] ?? '';
            if (!in_array($stream, self::ELIGIBLE_STREAMS)) continue;

            DB::table('securitization_configs')->insert([
                'study_id'                  => $studyId,
                'revenue_stream'            => $stream,
                'disbursement_date'         => $row['disbursement_date'],     // both checked above
                'securitization_date'       => $row['securitization_date'],
                'annual_discount_rate'      => (float)($row['annual_discount_rate'] ?? 10),
                'collection_revenue_rate'   => (float)($row['collection_revenue_rate'] ?? 0),
                'mtl_early_settlement_rate' => (float)($row['mtl_early_settlement_rate'] ?? 0),
                'securitization_expense'    => (float)($row['securitization_expense'] ?? 0),
                'row_order'                 => $order,
                'created_at'               => now(),
                'updated_at'               => now(),
            ]);
        }

        StudySectionStatus::markSaved($studyId, 'securitization');

        return back()->with('success', 'Securitization configuration saved.');
    }

    // ─────────────────────────────────────────────────────────────────────────
    //  CALCULATE (POST)
    // ─────────────────────────────────────────────────────────────────────────

    public function calculate(Request $request, $companyId, $studyId)
    {
        // Validate configs exist before delegating
        $exists = DB::table('securitization_configs')->where('study_id', $studyId)->exists();
        if (!$exists) {
            return back()->withErrors(['error' => 'No securitization rows to calculate. Please save first.']);
        }

        // Delegate all calculation logic to the shared service
        SecuritizationCalculator::recalculateForStudy((int)$studyId);

        return back()->with('success', 'Securitization calculated successfully.');
    }
}
