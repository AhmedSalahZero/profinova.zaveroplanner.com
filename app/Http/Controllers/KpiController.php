<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use App\Models\KpiDefinition;
use App\Models\KpiTracking;
use App\Models\KpiCompanyPreference;
use App\Models\Company;
use Inertia\Inertia;

class KpiController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────────
    // HELPER — Verify user can access this company
    // ─────────────────────────────────────────────────────────────────────────
    private function getCompany($companyId): Company
    {
        $user    = auth()->user();
        $company = Company::findOrFail($companyId);

        if ($user->is_super_admin) return $company;
        if ((int)$user->company_id !== (int)$companyId) abort(403);

        return $company;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // HELPER — Get KPI definitions for a company, respecting per-company prefs.
    //
    // Logic:
    //   • Global KPIs (company_id IS NULL) are included unless the company has
    //     explicitly hidden them via kpi_company_preferences.is_hidden = true
    //   • Company-owned custom KPIs (company_id = this company) are always shown
    //   • The is_active flag on the returned collection reflects the per-company
    //     preference so Vue can render the toggle correctly WITHOUT mutating the
    //     shared global row.
    // ─────────────────────────────────────────────────────────────────────────
    private function getDefinitions($companyId)
    {
        // Load all relevant definitions
        $definitions = KpiDefinition::where(function ($q) use ($companyId) {
            $q->whereNull('company_id')
              ->orWhere('company_id', $companyId);
        })
        ->orderBy('sort_order')
        ->orderBy('name')
        ->get();

        // Load this company's hidden-KPI preferences (keyed by kpi_definition_id)
        $hiddenIds = KpiCompanyPreference::where('company_id', $companyId)
            ->where('is_hidden', true)
            ->pluck('is_hidden', 'kpi_definition_id');

        // Overlay: for global KPIs, override is_active with the company preference.
        // For company-owned custom KPIs, keep is_active as stored on the definition.
        return $definitions->map(function ($def) use ($hiddenIds) {
            if (is_null($def->company_id)) {
                // Global KPI — reflect per-company hidden state
                $def->is_active = !($hiddenIds->has($def->id) && $hiddenIds[$def->id]);
            }
            return $def;
        });
    }

    // ─────────────────────────────────────────────────────────────────────────
    // HELPER — a period type + label from the address, falling back to this month when they make no sense
    // ─────────────────────────────────────────────────────────────────────────
    private function periodFromRequest(): array
    {
        $type  = request('period_type', 'monthly');
        $label = (string) request('period_label', '');

        if (!in_array($type, ['monthly', 'quarterly', 'annual'], true)) {
            $type  = 'monthly';
            $label = '';
        }

        if (!self::validLabel($type, $label)) {
            $label = match ($type) {
                'quarterly' => now()->format('Y') . '-Q' . (int) ceil(now()->month / 3),
                'annual'    => now()->format('Y'),
                default     => now()->format('Y-m'),
            };
        }

        return [$type, $label];
    }

    private static function validLabel(string $type, string $label): bool
    {
        return match ($type) {
            'monthly'   => (bool) preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $label),
            'quarterly' => (bool) preg_match('/^\d{4}-Q[1-4]$/', $label),
            'annual'    => (bool) preg_match('/^\d{4}$/', $label),
            default     => false,
        };
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DASHBOARD  GET /companies/{company}/kpis
    // ─────────────────────────────────────────────────────────────────────────
    public function dashboard(Company $company)
    {
        $this->getCompany($company->id);

        [$periodType, $periodLabel] = $this->periodFromRequest();

        $definitions = $this->getDefinitions($company->id);

        // Only show active KPIs on the dashboard
        $activeDefinitions = $definitions->filter(fn($d) => $d->is_active);

        $trackings = KpiTracking::where('company_id', $company->id)
            ->where('period_type',  $periodType)
            ->where('period_label', $periodLabel)
            ->get()
            ->keyBy('kpi_definition_id');

        $trendPeriods = $this->getLastPeriods($periodType, $periodLabel, 6);

        $trendData = KpiTracking::where('company_id', $company->id)
            ->where('period_type', $periodType)
            ->whereIn('period_label', $trendPeriods)
            ->get()
            ->groupBy('kpi_definition_id');

        $cards = $activeDefinitions->values()->map(function ($def) use ($trackings, $trendData, $trendPeriods) {
            $tracking = $trackings->get($def->id);
            $trend    = collect($trendPeriods)->map(function ($p) use ($trendData, $def) {
                $t = $trendData->get($def->id)?->firstWhere('period_label', $p);
                return ['period' => $p, 'actual' => $t?->actual, 'target' => $t?->target];
            });

            return [
                'id'               => $def->id,
                'name'             => $def->name,
                'category'         => $def->category,
                'unit'             => $def->unit,
                'source'           => $def->source,
                'higher_is_better' => $def->higher_is_better,
                'target'           => $tracking?->target,
                'actual'           => $tracking?->actual,
                'variance'         => $tracking?->variance,
                'variance_pct'     => $tracking?->variance_percent,
                'status'           => $tracking?->status ?? 'no_data',
                'notes'            => $tracking?->notes,
                'trend'            => $trend,
            ];
        });

        return Inertia::render('Kpi/Dashboard', [
            'company'     => ['id' => $company->id, 'name' => $company->name, 'currency' => $company->currency ?? 'EGP'],
            'cards'        => $cards,
            'periodType'   => $periodType,
            'periodLabel'  => $periodLabel,
            'trendPeriods' => $trendPeriods,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ENTRY PAGE  GET /companies/{company}/kpis/entry
    // ─────────────────────────────────────────────────────────────────────────
    public function entryPage(Company $company)
    {
        $this->getCompany($company->id);

        [$periodType, $periodLabel] = $this->periodFromRequest();

        $definitions = $this->getDefinitions($company->id);

        // Entry page: show all KPIs including hidden ones (so company can re-enable)
        // But filter to active only for the entry form
        $activeDefinitions = $definitions->filter(fn($d) => $d->is_active);

        $trackings = KpiTracking::where('company_id', $company->id)
            ->where('period_type',  $periodType)
            ->where('period_label', $periodLabel)
            ->get()
            ->keyBy('kpi_definition_id');

        $rows = $activeDefinitions->values()->map(function ($def) use ($trackings) {
            $tracking = $trackings->get($def->id);
            return [
                'kpi_definition_id' => $def->id,
                'name'              => $def->name,
                'category'          => $def->category,
                'unit'              => $def->unit,
                'source'            => $def->source,
                'higher_is_better'  => $def->higher_is_better,
                'target'            => $tracking?->target,
                'actual'            => $tracking?->actual,
                'notes'             => $tracking?->notes,
                'auto_synced'       => $tracking?->auto_synced ?? false,
            ];
        });

        return Inertia::render('Kpi/Entry', [
            'company'     => ['id' => $company->id, 'name' => $company->name, 'currency' => $company->currency ?? 'EGP'],
            'rows'        => $rows,
            'periodType'  => $periodType,
            'periodLabel' => $periodLabel,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SAVE ENTRY  POST /companies/{company}/kpis/entry
    // ─────────────────────────────────────────────────────────────────────────
    public function saveEntry(Request $request, Company $company)
    {
        $this->getCompany($company->id);

        $request->validate([
            'period_type'                  => 'required|in:monthly,quarterly,annual',
            'period_label'                 => 'required|string',
            'entries'                      => 'required|array',
            'entries.*.kpi_definition_id'  => 'required|integer',
            'entries.*.actual'             => 'nullable|numeric',
            'entries.*.target'             => 'nullable|numeric',
            'entries.*.notes'              => 'nullable|string|max:1000',
        ]);

        if (!self::validLabel($request->period_type, (string) $request->period_label)) {
            throw \Illuminate\Validation\ValidationException::withMessages(['period_label' => 'The period label does not match the period type.']);
        }

        // Only KPIs this company can see: the global ones and its own custom ones
        $visible = KpiDefinition::where(function ($q) use ($company) {
            $q->whereNull('company_id')->orWhere('company_id', $company->id);
        })->get()->keyBy('id');

        foreach ($request->entries as $entry) {
            $def = $visible->get((int) $entry['kpi_definition_id']);
            if (!$def) continue;

            $actual = isset($entry['actual']) && $entry['actual'] !== '' ? (float)$entry['actual'] : null;
            $target = isset($entry['target']) && $entry['target'] !== '' ? (float)$entry['target'] : null;

            KpiTracking::updateOrCreate(
                [
                    'company_id'        => $company->id,
                    'kpi_definition_id' => $def->id,
                    'period_type'       => $request->period_type,
                    'period_label'      => $request->period_label,
                ],
                [
                    'target'           => $target,
                    'actual'           => $actual,
                    'notes'            => $entry['notes'] ?? null,
                    'auto_synced'      => false,
                    'entered_by'       => auth()->id(),
                ]
            );
        }

        return redirect()->route('company.kpis.index', [
            'company'      => $company->id,
            'period_type'  => $request->period_type,
            'period_label' => $request->period_label,
        ])->with('flash', ['success' => 'KPI data saved successfully.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // LIBRARY  GET /companies/{company}/kpis/library
    // ─────────────────────────────────────────────────────────────────────────
    public function library(Company $company)
    {
        $this->getCompany($company->id);

        // Library shows ALL KPIs (including hidden ones) so the user can re-enable them.
        $definitions = KpiDefinition::where(function ($q) use ($company) {
            $q->whereNull('company_id')
              ->orWhere('company_id', $company->id);
        })
        ->orderBy('sort_order')
        ->orderBy('name')
        ->get();

        // Overlay per-company active state (same logic as getDefinitions)
        $hiddenIds = KpiCompanyPreference::where('company_id', $company->id)
            ->where('is_hidden', true)
            ->pluck('is_hidden', 'kpi_definition_id');

        $definitions = $definitions->map(function ($def) use ($hiddenIds) {
            if (is_null($def->company_id)) {
                $def->is_active = !($hiddenIds->has($def->id) && $hiddenIds[$def->id]);
            }
            return $def;
        });

        return Inertia::render('Kpi/Library', [
            'company'     => ['id' => $company->id, 'name' => $company->name],
            'definitions' => $definitions,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // ADD CUSTOM KPI  POST /companies/{company}/kpis/library
    // ─────────────────────────────────────────────────────────────────────────
    public function storeCustom(Request $request, Company $company)
    {
        $this->getCompany($company->id);

        $request->validate([
            'name'             => 'required|string|max:255',
            'category'         => 'required|in:financial,non_financial',
            'unit'             => 'required|in:currency,percentage,number,ratio',
            'higher_is_better' => 'required|boolean',
            'description'      => 'nullable|string|max:1000',
        ]);

        KpiDefinition::create([
            'company_id'       => $company->id,
            'name'             => $request->name,
            'category'         => $request->category,
            'unit'             => $request->unit,
            'source'           => 'manual',
            'fs_mapping'       => null,
            'higher_is_better' => $request->higher_is_better,
            'description'      => $request->description,
            'is_active'        => true,
            'sort_order'       => 99,
        ]);

        return redirect()->route('company.kpis.library', $company->id)
            ->with('flash', ['success' => 'Custom KPI added successfully.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // UPDATE CUSTOM KPI  PUT /companies/{company}/kpis/library/{definition}
    // ─────────────────────────────────────────────────────────────────────────
    public function updateCustom(Request $request, Company $company, $definitionId)
    {
        $this->getCompany($company->id);

        $definition = KpiDefinition::findOrFail($definitionId);

        if ((int)$definition->company_id !== (int)$company->id) {
            abort(403, 'You can only edit custom KPIs for this company.');
        }

        $request->validate([
            'name'             => 'required|string|max:255',
            'category'         => 'required|in:financial,non_financial',
            'unit'             => 'required|in:currency,number,percentage,ratio',
            'higher_is_better' => 'required|boolean',
            'description'      => 'nullable|string|max:1000',
        ]);

        $definition->update($request->only(['name', 'category', 'unit', 'higher_is_better', 'description']));

        return back()->with('flash', ['success' => 'Custom KPI updated successfully.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DELETE CUSTOM KPI  DELETE /companies/{company}/kpis/library/{definition}
    // ─────────────────────────────────────────────────────────────────────────
    public function deleteCustom(Company $company, $definitionId)
    {
        $this->getCompany($company->id);

        $definition = KpiDefinition::findOrFail($definitionId);

        if ((int)$definition->company_id !== (int)$company->id) {
            abort(403, 'You can only delete custom KPIs for this company.');
        }

        KpiTracking::where('kpi_definition_id', $definitionId)
            ->where('company_id', $company->id)
            ->delete();

        $definition->delete();

        return back()->with('flash', ['success' => 'Custom KPI deleted successfully.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // TOGGLE ACTIVE  PATCH /companies/{company}/kpis/library/{definition}/toggle
    //
    // FIX: Global KPIs are NEVER mutated. Instead we upsert into
    // kpi_company_preferences so the toggle is scoped to this company only.
    // Company A hiding "NIM" has zero effect on Company B.
    // ─────────────────────────────────────────────────────────────────────────
    public function toggleActive(Company $company, $definitionId)
    {
        $this->getCompany($company->id);

        $definition = KpiDefinition::findOrFail($definitionId);

        if (is_null($definition->company_id)) {
            // GLOBAL KPI — write/flip the per-company preference row
            $pref = KpiCompanyPreference::firstOrCreate(
                [
                    'company_id'        => $company->id,
                    'kpi_definition_id' => $definition->id,
                ],
                ['is_hidden' => false]
            );
            $pref->update(['is_hidden' => !$pref->is_hidden]);
        } else {
            // CUSTOM KPI owned by this company — safe to toggle the definition directly
            if ((int)$definition->company_id !== (int)$company->id) {
                abort(403);
            }
            $definition->update(['is_active' => !$definition->is_active]);
        }

        return back()->with('flash', ['success' => 'KPI updated.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // AUTO-SYNC — called internally from FinancialStatementController
    // ─────────────────────────────────────────────────────────────────────────
    public static function syncFromStatement($companyId, $periodType, $periodLabel, $data)
    {
        $definitions = KpiDefinition::where('source', 'auto_fs')
            ->where('is_active', true)
            ->where(function ($q) use ($companyId) {
                $q->whereNull('company_id')
                  ->orWhere('company_id', $companyId);
            })
            ->get();

        // Respect per-company hidden preferences — don't sync hidden KPIs
        $hiddenIds = KpiCompanyPreference::where('company_id', $companyId)
            ->where('is_hidden', true)
            ->pluck('kpi_definition_id')
            ->toArray();

        foreach ($definitions as $def) {
            if (in_array($def->id, $hiddenIds)) continue;
            if (!$def->fs_mapping || !array_key_exists($def->fs_mapping, $data)) continue;

            $value = $data[$def->fs_mapping];
            if (is_null($value)) continue;

            KpiTracking::updateOrCreate(
                [
                    'company_id'        => $companyId,
                    'kpi_definition_id' => $def->id,
                    'period_type'       => $periodType,
                    'period_label'      => $periodLabel,
                ],
                [
                    'actual'      => $value,
                    'auto_synced' => true,
                    'entered_by'  => auth()->id() ?? null,
                ]
            );
        }
    }

    // ─────────────────────────────────────────────────────────────────────────
    // HELPER — Generate last N period labels
    // ─────────────────────────────────────────────────────────────────────────
    private function getLastPeriods($type, $currentLabel, $count): array
    {
        $periods = [];

        if ($type === 'monthly') {
            $date = \Carbon\Carbon::createFromFormat('Y-m', $currentLabel);
            for ($i = $count - 1; $i >= 0; $i--) {
                $periods[] = $date->copy()->subMonths($i)->format('Y-m');
            }
        } elseif ($type === 'quarterly') {
            [$year, $q] = explode('-Q', $currentLabel);
            $qNum = (int)$q;
            for ($i = $count - 1; $i >= 0; $i--) {
                $qCurr = $qNum - $i;
                $yCurr = (int)$year;
                while ($qCurr < 1) { $qCurr += 4; $yCurr--; }
                $periods[] = "{$yCurr}-Q{$qCurr}";
            }
        } elseif ($type === 'annual') {
            $year = (int)$currentLabel;
            for ($i = $count - 1; $i >= 0; $i--) {
                $periods[] = (string)($year - $i);
            }
        }

        return $periods;
    }
}