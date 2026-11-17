<?php

namespace App\Http\Controllers;

use App\Support\StudyPeriod;
use App\Services\FinancialResults\OpeningSchedules;
use App\Models\StudyOpeningBalance;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use App\Services\StudySectionStatus;

class OpeningBalanceController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────
    //  GET  /companies/{companyId}/financial-studies/{studyId}/opening-balance
    // ─────────────────────────────────────────────────────────────────────
    public function show(int $companyId, int $studyId)
    {
         
        $company = DB::table('companies')->where('id', $companyId)->firstOrFail();
        $study   = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $revenueStreams  = json_decode($study->products ?? '[]', true) ?? [];
        $sectionStatuses = StudySectionStatus::forStudy((int) $study->id);   
        // ── Study months (for schedule modal) ────────────────────────────
        $studyMonths = $this->buildStudyMonths($study);

        // ── Fixed asset names from company settings ───────────────────────
        // Pulls the names of all fixed asset types configured in Company Settings
        // so the opening balance FA selector shows the same items.
        $fixedAssetOptions = DB::table('fixed_asset_settings')
            ->where('company_id', $companyId)
            ->orderBy('sort_order')
            ->orderBy('id')
            ->pluck('asset_name')
            ->toArray();

        // ── Previously saved opening balance ─────────────────────────────
        $saved = StudyOpeningBalance::where('financial_study_id', $studyId)->first();

        // Decode the rich JSON blob we store on the model
        $savedData = null;
        if ($saved) {
            $savedData = [
                'as_of_date'              => $saved->as_of_date?->format('Y-m-d'),
                'notes'                   => $saved->notes,
                'cash_bank'               => (float) ($saved->cash_bank ?? 0),
                // Assets
                'fixed_assets'            => $this->decodeJson($saved->fixed_assets,       []),
                'lt_investments'          => $this->decodeJson($saved->lt_investments,      []),
                'other_lt_assets'         => $this->decodeJson($saved->other_lt_assets,     []),
                'rou_assets'              => $this->decodeJson($saved->rou_assets,          []),
                'portfolio'               => $this->decodeJson($saved->portfolio,           [
                    'performing'     => ['amount' => 0, 'ecl_amount' => 0, 'ecl_rate' => 0,
                                        'principal_schedule' => [], 'interest_schedule' => []],
                    'non_performing' => ['amount' => 0, 'ecl_amount' => 0, 'ecl_rate' => 0,
                                        'principal_schedule' => [], 'interest_schedule' => []],
                ]),
                'other_debtors'           => $this->decodeJson($saved->other_debtors,      []),
                // Liabilities
                'liabilities'             => $this->decodeJson($saved->liabilities_data,   [
                    'oda_amount'                         => 0,
                    'portfolio_loans_amount'             => 0,
                    'portfolio_loans_principal_schedule' => [],
                    'portfolio_loans_interest_schedule'  => [],
                ]),
                'lease_rent_liabilities'  => $this->decodeJson($saved->lease_rent_liabilities, []),
                'other_creditors'         => $this->decodeJson($saved->other_creditors,    []),
                'lt_bank_loans'           => $this->decodeJson($saved->lt_bank_loans,      []),
                'other_lt_liabilities'    => $this->decodeJson($saved->other_lt_liabilities, []),
                // Equity
                'equity'                  => $this->decodeJson($saved->equity_data,        [
                    'paid_up_capital'                     => 0,
                    'legal_reserve'                       => 0,
                    'fra_reserve'                         => 0,
                    'general_reserve'                     => 0,
                    'retained_earnings'                   => 0,
                    'retained_earnings_dividend_schedule' => [],
                ]),
                'is_balanced'             => (bool) ($saved->is_balanced ?? false),
            ];
            // Normalize any schedule slots still stored in old "Jan 2025" format → "2025-01"
            $savedData = $this->normalizeSchedules($savedData);
        }

        return Inertia::render('FinancialStudies/OpeningBalanceStep', [
            'company' => [
                'id'   => $company->id,
                'name' => $company->name,
            ],
            'study' => [
                'id'             => $study->id,
                'name'           => $study->name,
                'start_date'     => $study->study_start_date,
                'duration_years' => $study->duration_years,
            ],
            'studyMonths'       => $studyMonths,
            'fixedAssetOptions' => $fixedAssetOptions,
            'savedData'         => $savedData,
            'revenueStreams'  => $revenueStreams,
            'sectionStatuses' => $sectionStatuses,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  POST  /companies/{companyId}/financial-studies/{studyId}/opening-balance
    // ─────────────────────────────────────────────────────────────────────
    public function store(Request $request, int $companyId, int $studyId)
    {
        $study = DB::table('financial_studies')
            ->where('id', $studyId)
            ->where('company_id', $companyId)
            ->firstOrFail();

        $request->validate([
            'as_of_date'            => 'nullable|date',
            'notes'                 => 'nullable|string|max:500',
            'cash_bank'             => 'nullable|numeric|min:0',
            // Arrays — all optional, validated as array
            'fixed_assets'          => 'nullable|array',
            'lt_investments'        => 'nullable|array',
            'other_lt_assets'       => 'nullable|array',
            'rou_assets'            => 'nullable|array',
            'portfolio'             => 'nullable|array',
            'other_debtors'         => 'nullable|array',
            'liabilities'           => 'nullable|array',
            'lease_rent_liabilities'=> 'nullable|array',
            'other_creditors'       => 'nullable|array',
            'lt_bank_loans'         => 'nullable|array',
            'other_lt_liabilities'  => 'nullable|array',
            'equity'                => 'nullable|array',
            'totals'                => 'nullable|array',
            'is_balanced'           => 'nullable|boolean',
        ]);
        // a schedule cannot pay out more than its balance, as Vero refuses it (round 3): the balance sheet went out by
        // the difference (OpeningSchedules)
        OpeningSchedules::rejectOverdrawn($request->all());

        // ── Upsert ────────────────────────────────────────────────────────
        $ob = StudyOpeningBalance::firstOrNew(['financial_study_id' => $studyId]);

        $ob->financial_study_id = $studyId;
        $ob->as_of_date         = $request->as_of_date ?: null;
        $ob->notes              = $request->notes ?: null;
        $ob->cash_bank          = (float) ($request->cash_bank ?? 0);

        // ── Assets ───────────────────────────────────────────────────────
        $ob->fixed_assets        = $request->fixed_assets       ?? [];
        $ob->lt_investments      = $request->lt_investments      ?? [];
        $ob->other_lt_assets     = $request->other_lt_assets     ?? [];
        $ob->rou_assets          = $request->rou_assets          ?? [];
        $ob->portfolio           = $request->portfolio           ?? [];
        $ob->other_debtors       = $request->other_debtors       ?? [];

        // ── Liabilities (stored in liabilities_data to avoid collision) ──
        $ob->liabilities_data       = $request->liabilities          ?? [];
        $ob->lease_rent_liabilities = $request->lease_rent_liabilities ?? [];
        $ob->other_creditors        = $request->other_creditors       ?? [];
        $ob->lt_bank_loans          = $request->lt_bank_loans         ?? [];
        $ob->other_lt_liabilities   = $request->other_lt_liabilities  ?? [];

        // ── Equity ───────────────────────────────────────────────────────
        $ob->equity_data   = $request->equity ?? [];

        // ── Computed summary totals ───────────────────────────────────────
        $totals = $request->totals ?? [];
        $ob->total_assets      = (float) ($totals['total_assets']      ?? 0);
        $ob->total_liabilities = (float) ($totals['total_liabilities'] ?? 0);
        $ob->total_equity      = (float) ($totals['total_equity']      ?? 0);
        $ob->total_net_fa      = (float) ($totals['total_net_fa']      ?? 0);
        $ob->is_balanced       = (bool)  ($request->is_balanced        ?? false);

        $ob->save();

        // ── Sync financial_studies.opening_balance for Results Engine ─────
        DB::table('financial_studies')
            ->where('id', $studyId)
            ->update([
                'opening_balance' => json_encode([
                    'source'                  => 'manual',
                    'as_of_date'              => $ob->as_of_date?->format('Y-m-d'),
                    'notes'                   => $ob->notes,
                    'cash_bank'               => (float) $ob->cash_bank,
                    'fixed_assets'            => $ob->fixed_assets,
                    'lt_investments'          => $ob->lt_investments,
                    'other_lt_assets'         => $ob->other_lt_assets,
                    'rou_assets'              => $ob->rou_assets,
                    'portfolio'               => $ob->portfolio,
                    'other_debtors'           => $ob->other_debtors,
                    'liabilities'             => $ob->liabilities_data,
                    'lease_rent_liabilities'  => $ob->lease_rent_liabilities,
                    'other_creditors'         => $ob->other_creditors,
                    'lt_bank_loans'           => $ob->lt_bank_loans,
                    'other_lt_liabilities'    => $ob->other_lt_liabilities,
                    'equity'                  => $ob->equity_data,
                    'totals'                  => [
                        'total_assets'      => $ob->total_assets,
                        'total_liabilities' => $ob->total_liabilities,
                        'total_equity'      => $ob->total_equity,
                        'total_net_fa'      => $ob->total_net_fa,
                    ],
                    'is_balanced' => $ob->is_balanced,
                ]),
                'updated_at' => now(),
            ]);

        return response()->json([
            'success'  => true,
            'redirect' => route('company.financial-studies.results', ['company' => $companyId, 'study' => $studyId]),
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────
    //  Private helpers
    // ─────────────────────────────────────────────────────────────────────

    private function buildStudyMonths(object $study): array
    {
        // 'YYYY-MM' from the start to December of the last year (round 3, as Vero; it was years × 12 months)
        return StudyPeriod::monthKeys($study);
    }

    /**
     * Decode a JSON column that may already be decoded (Eloquent cast) or raw string.
     */
    private function decodeJson($value, $default = [])
    {
        if (is_array($value)) return $value;
        if (is_string($value) && $value !== '') {
            $decoded = json_decode($value, true);
            return is_array($decoded) ? $decoded : $default;
        }
        return $default;
    }

    /**
     * Normalize schedule slot month keys from old "Jan 2025" format to "2025-01".
     * Recursively walks arrays looking for keys named *_schedule that contain
     * [{month: ..., amount: ...}] arrays and rewrites their month strings.
     * Safe to call on already-normalized data (Y-m strings pass through unchanged).
     */
    private function normalizeSchedules($data): array
    {
        if (!is_array($data)) return $data;

        $monthMap = [
            'Jan' => '01', 'Feb' => '02', 'Mar' => '03', 'Apr' => '04',
            'May' => '05', 'Jun' => '06', 'Jul' => '07', 'Aug' => '08',
            'Sep' => '09', 'Oct' => '10', 'Nov' => '11', 'Dec' => '12',
        ];

        $convertMonth = function(string $mo) use ($monthMap): string {
            // Already YYYY-MM?
            if (preg_match('/^\d{4}-\d{2}$/', $mo)) return $mo;
            // "Jan 2025" → "2025-01"
            if (preg_match('/^([A-Za-z]{3})\s+(\d{4})$/', $mo, $m)) {
                $num = $monthMap[ucfirst(strtolower($m[1]))] ?? '01';
                return $m[2] . '-' . $num;
            }
            return $mo;
        };

        array_walk_recursive($data, function(&$val, $key) use ($convertMonth) {
            if ($key === 'month' && is_string($val)) {
                $val = $convertMonth($val);
            }
        });

        return $data;
    }
}