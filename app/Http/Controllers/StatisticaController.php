<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Carbon\Carbon;
use App\Models\Company;

class StatisticaController extends Controller
{
    // ─────────────────────────────────────────────────────────────────────────
    // HELPERS
    // ─────────────────────────────────────────────────────────────────────────

    private function authorizeCompany(Company $company): void
    {
        $user = Auth::user();
        if ($user->is_super_admin) return;
        if ((int) $user->company_id !== (int) $company->id) abort(403);
    }

    private function authorizeWrite(Company $company): void
    {
        $user = Auth::user();
        if ($user->is_super_admin) return;
        if ((int) $user->company_id !== (int) $company->id) abort(403);
        // Only super_admin, company_admin, and manager can write
        if (!in_array($user->role, ['company_admin', 'manager'])) {
            abort(403, 'Only admins and managers can modify Statistica data.');
        }
    }

    private function authorizeSeries(Company $company, $seriesId): void
    {
        $series = DB::table('statistica_series')
            ->where('id', (int) $seriesId)
            ->where('company_id', (int) $company->id)
            ->first();
        if (!$series) abort(404, 'Series not found.');
    }

    // ─────────────────────────────────────────────────────────────────────────
    // INDEX — list all series for the company
    // GET /companies/{company}/statistica
    // ─────────────────────────────────────────────────────────────────────────
    public function index(Company $company)
    {
        $this->authorizeCompany($company);

        $series = DB::table('statistica_series')
            ->where('company_id', $company->id)
            ->orderBy('sort_order')
            ->orderBy('category')
            ->orderBy('name')
            ->get();

        $series = $series->map(function ($s) {
            $entries = DB::table('statistica_entries')
                ->where('series_id', $s->id)
                ->orderBy('entry_date')
                ->get(['entry_date', 'value']);

            $count  = $entries->count();
            $latest = $entries->last();
            $prev   = $count >= 2 ? $entries->get($count - 2) : null;

            $change    = null;
            $changePct = null;
            if ($latest && $prev && $prev->value != 0) {
                $change    = round((float)$latest->value - (float)$prev->value, 4);
                $changePct = round((($latest->value - $prev->value) / abs($prev->value)) * 100, 2);
            }

            $sparkline = $entries->slice(-20)->values()->map(fn($e) => [
                'date'  => $e->entry_date,
                'value' => (float) $e->value,
            ]);

            return [
                'id'           => $s->id,
                'name'         => $s->name,
                'category'     => $s->category,
                'unit'         => $s->unit,
                'frequency'    => $s->frequency,
                'color'        => $s->color,
                'description'  => $s->description,
                'source'       => $s->source,
                'is_active'    => (bool) $s->is_active,
                'sort_order'   => $s->sort_order,
                'entry_count'  => $count,
                'latest_value' => $latest ? (float) $latest->value : null,
                'latest_date'  => $latest ? $latest->entry_date : null,
                'change'       => $change,
                'change_pct'   => $changePct,
                'sparkline'    => $sparkline,
            ];
        });

        return Inertia::render('Statistica/Index', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'series'  => $series,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STORE — create new series
    // POST /companies/{company}/statistica
    // ─────────────────────────────────────────────────────────────────────────
    public function store(Request $request, Company $company)
    {
        $this->authorizeWrite($company);

        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:100'],
            'category'    => ['required', 'string', 'in:fx_rates,oil_energy,commodities,interest_rates,custom'],
            'unit'        => ['nullable', 'string', 'max:30'],
            'frequency'   => ['required', 'in:daily,weekly,monthly,quarterly'],
            'color'       => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:500'],
            'source'      => ['nullable', 'string', 'max:100'],
        ]);

        $maxOrder = DB::table('statistica_series')
            ->where('company_id', $company->id)
            ->max('sort_order') ?? 0;

        $id = DB::table('statistica_series')->insertGetId([
            'company_id'  => $company->id,
            'name'        => $validated['name'],
            'category'    => $validated['category'],
            'unit'        => $validated['unit'] ?? '',
            'frequency'   => $validated['frequency'],
            'color'       => $validated['color'] ?? '#3b82f6',
            'description' => $validated['description'] ?? null,
            'source'      => $validated['source'] ?? null,
            'is_active'   => true,
            'sort_order'  => $maxOrder + 1,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        return redirect()->route('company.statistica.show', ['company' => $company->id, 'seriesId' => $id])
            ->with('flash', ['success' => 'Series created successfully.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // SHOW — series detail page with chart + entries + forecast
    // GET /companies/{company}/statistica/{seriesId}
    // ─────────────────────────────────────────────────────────────────────────
    public function show(Company $company, $seriesId)
    {
        $this->authorizeCompany($company);
        $this->authorizeSeries($company, $seriesId);

        $series  = DB::table('statistica_series')->find($seriesId);

        // ── Date range filter — default to last 1 year ──────────────────────
        $startDate = request('start_date')
            ? Carbon::parse(request('start_date'))->format('Y-m-d')
            : Carbon::now()->subYear()->format('Y-m-d');

        $endDate = request('end_date')
            ? Carbon::parse(request('end_date'))->format('Y-m-d')
            : Carbon::now()->format('Y-m-d');

        // "All" mode: both params explicitly set to empty string
        $filterByDate = !(request()->has('start_date') && request('start_date') === '' && request('end_date') === '');

        $query = DB::table('statistica_entries as e')
            ->leftJoin('users as u', 'u.id', '=', 'e.created_by')
            ->where('e.series_id', $seriesId)
            ->orderBy('e.entry_date')
            ->select('e.id', 'e.entry_date', 'e.value', 'e.notes', 'e.created_at',
                     'u.name as created_by_name');

        if ($filterByDate) {
            $query->whereBetween('e.entry_date', [$startDate, $endDate]);
        }

        $entries = $query->get()->map(fn($e) => [
            'id'              => $e->id,
            'entry_date'      => $e->entry_date,
            'value'           => (float) $e->value,
            'notes'           => $e->notes,
            'created_at'      => $e->created_at,
            'created_by_name' => $e->created_by_name,
        ]);

        // Forecast & growth always use all data (unfiltered) for accuracy
        $allEntries = DB::table('statistica_entries')
            ->where('series_id', $seriesId)
            ->orderBy('entry_date')
            ->get(['entry_date', 'value'])
            ->map(fn($e) => ['entry_date' => $e->entry_date, 'value' => (float) $e->value])
            ->toArray();

        $forecast = $this->buildForecast($allEntries, $series->frequency);
        $growth   = $this->calcGrowthRates($allEntries, $series->frequency);

        return Inertia::render('Statistica/Show', [
            'company' => ['id' => $company->id, 'name' => $company->name],
            'series'  => [
                'id'          => $series->id,
                'name'        => $series->name,
                'category'    => $series->category,
                'unit'        => $series->unit,
                'frequency'   => $series->frequency,
                'color'       => $series->color,
                'description' => $series->description,
                'source'      => $series->source,
                'is_active'   => (bool) $series->is_active,
            ],
            'entries'    => $entries,
            'forecast'   => $forecast,
            'growth'     => $growth,
            'filters'    => [
                'start_date' => $filterByDate ? $startDate : '',
                'end_date'   => $filterByDate ? $endDate   : '',
                'mode'       => $filterByDate ? 'range' : 'all',
            ],
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // UPDATE — edit series metadata
    // PUT /companies/{company}/statistica/{seriesId}
    // ─────────────────────────────────────────────────────────────────────────
    public function update(Request $request, Company $company, $seriesId)
    {
        $this->authorizeWrite($company);
        $this->authorizeSeries($company, $seriesId);

        $validated = $request->validate([
            'name'        => ['required', 'string', 'max:100'],
            'category'    => ['required', 'string', 'in:fx_rates,oil_energy,commodities,interest_rates,custom'],
            'unit'        => ['nullable', 'string', 'max:30'],
            'frequency'   => ['required', 'in:daily,weekly,monthly,quarterly'],
            'color'       => ['nullable', 'string', 'max:20'],
            'description' => ['nullable', 'string', 'max:500'],
            'source'      => ['nullable', 'string', 'max:100'],
        ]);

        DB::table('statistica_series')->where('id', $seriesId)->update([
            'name'        => $validated['name'],
            'category'    => $validated['category'],
            'unit'        => $validated['unit'] ?? '',
            'frequency'   => $validated['frequency'],
            'color'       => $validated['color'] ?? '#3b82f6',
            'description' => $validated['description'] ?? null,
            'source'      => $validated['source'] ?? null,
            'updated_at'  => now(),
        ]);

        return back()->with('flash', ['success' => 'Series updated.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DESTROY — delete series + all entries
    // DELETE /companies/{company}/statistica/{seriesId}
    // ─────────────────────────────────────────────────────────────────────────
    public function destroy(Company $company, $seriesId)
    {
        $this->authorizeWrite($company);
        $this->authorizeSeries($company, $seriesId);

        DB::table('statistica_entries')->where('series_id', $seriesId)->delete();
        DB::table('statistica_series')->where('id', $seriesId)->delete();

        return redirect()->route('company.statistica.index', ['company' => $company->id])
            ->with('flash', ['success' => 'Series deleted.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // STORE ENTRY — add a single data point
    // POST /companies/{company}/statistica/{seriesId}/entries
    // ─────────────────────────────────────────────────────────────────────────
    public function storeEntry(Request $request, Company $company, $seriesId)
    {
        $this->authorizeWrite($company);
        $this->authorizeSeries($company, $seriesId);

        $validated = $request->validate([
            'entry_date' => ['required', 'date'],
            'value'      => ['required', 'numeric'],
            'notes'      => ['nullable', 'string', 'max:500'],
        ]);

        $exists = DB::table('statistica_entries')
            ->where('series_id', $seriesId)
            ->where('entry_date', $validated['entry_date'])
            ->first();

        if ($exists) {
            DB::table('statistica_entries')->where('id', $exists->id)->update([
                'value'      => $validated['value'],
                'notes'      => $validated['notes'] ?? null,
                'updated_at' => now(),
            ]);
        } else {
            DB::table('statistica_entries')->insert([
                'series_id'  => $seriesId,
                'entry_date' => $validated['entry_date'],
                'value'      => $validated['value'],
                'notes'      => $validated['notes'] ?? null,
                'created_by' => Auth::id(),
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        return back()->with('flash', ['success' => 'Entry saved.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // UPDATE ENTRY
    // PUT /companies/{company}/statistica/{seriesId}/entries/{entryId}
    // ─────────────────────────────────────────────────────────────────────────
    public function updateEntry(Request $request, Company $company, $seriesId, $entryId)
    {
        $this->authorizeWrite($company);
        $this->authorizeSeries($company, $seriesId);

        $validated = $request->validate([
            'entry_date' => ['required', 'date'],
            'value'      => ['required', 'numeric'],
            'notes'      => ['nullable', 'string', 'max:500'],
        ]);

        DB::table('statistica_entries')
            ->where('id', $entryId)
            ->where('series_id', $seriesId)
            ->update([
                'entry_date' => $validated['entry_date'],
                'value'      => $validated['value'],
                'notes'      => $validated['notes'] ?? null,
                'updated_at' => now(),
            ]);

        return back()->with('flash', ['success' => 'Entry updated.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DESTROY ENTRY
    // DELETE /companies/{company}/statistica/{seriesId}/entries/{entryId}
    // ─────────────────────────────────────────────────────────────────────────
    public function destroyEntry(Company $company, $seriesId, $entryId)
    {
        $this->authorizeWrite($company);
        $this->authorizeSeries($company, $seriesId);

        DB::table('statistica_entries')
            ->where('id', $entryId)
            ->where('series_id', $seriesId)
            ->delete();

        return back()->with('flash', ['success' => 'Entry deleted.']);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // BULK DELETE ENTRIES
    // DELETE /companies/{company}/statistica/{seriesId}/entries/bulk
    // ─────────────────────────────────────────────────────────────────────────
    public function bulkDeleteEntries(Request $request, Company $company, $seriesId)
    {
        $this->authorizeWrite($company);
        $this->authorizeSeries($company, $seriesId);

        $validated = $request->validate([
            'ids'   => ['required', 'array', 'min:1'],
            'ids.*' => ['required', 'integer'],
        ]);

        $deleted = DB::table('statistica_entries')
            ->where('series_id', $seriesId)
            ->whereIn('id', $validated['ids'])
            ->delete();

        return back()->with('flash', ['success' => "{$deleted} " . ($deleted === 1 ? 'entry' : 'entries') . " deleted."]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // IMPORT CSV — bulk upload entries from CSV file
    // POST /companies/{company}/statistica/{seriesId}/import
    // ─────────────────────────────────────────────────────────────────────────
    public function importCsv(Request $request, Company $company, $seriesId)
    {
        $this->authorizeWrite($company);
        $this->authorizeSeries($company, $seriesId);

        // Extension-only validation — MIME sniffing is unreliable for CSV on Windows
        $request->validate([
            'file' => ['required', 'file', 'max:5120'],
        ]);

        $file = $request->file('file');
        $ext  = strtolower($file->getClientOriginalExtension());

        if (!in_array($ext, ['csv', 'txt', 'xlsx', 'xls'])) {
            return back()->withErrors(['file' => 'Only CSV or Excel (.xlsx / .xls) files are accepted.']);
        }

        $imported = 0;
        $skipped  = 0;
        $rows     = [];

        if (in_array($ext, ['xlsx', 'xls'])) {
            // ── Excel path ──────────────────────────────────────────────────
            $reader      = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($file->getRealPath());
            $reader->setReadDataOnly(false); // must be false to read date formats
            $spreadsheet = $reader->load($file->getRealPath());
            $sheet       = $spreadsheet->getActiveSheet();

            $highestRow = $sheet->getHighestDataRow();
            $highestCol = $sheet->getHighestDataColumn();

            for ($rowIndex = 2; $rowIndex <= $highestRow; $rowIndex++) {
                // ── Date cell (column A) ──
                $dateCell = $sheet->getCell('A' . $rowIndex);
                $rawDate  = $dateCell->getValue();

                if (empty($rawDate) && $rawDate !== 0) continue;

                // Excel stores dates as numeric serials — convert properly
                if (is_numeric($rawDate) && \PhpOffice\PhpSpreadsheet\Shared\Date::isDateTime($dateCell)) {
                    $dateStr = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject($rawDate)->format('Y-m-d');
                } else {
                    $dateStr = trim((string) $rawDate);
                }

                // ── Value cell (column B) ──
                $valueCell = $sheet->getCell('B' . $rowIndex);
                $rawValue  = $valueCell->getValue();

                if ($rawValue === null || $rawValue === '') continue;

                $rows[] = ['date' => $dateStr, 'value' => (string) $rawValue];
            }
        } else {
            // ── CSV path — BOM-safe ──────────────────────────────────────────
            $handle = fopen($file->getRealPath(), 'r');
            $bom    = fread($handle, 3);
            if ($bom !== "\xEF\xBB\xBF") {
                rewind($handle); // no BOM — rewind to start
            }
            fgetcsv($handle); // skip header row
            while (($row = fgetcsv($handle)) !== false) {
                if (count($row) >= 2 && trim($row[0]) !== '') {
                    $rows[] = ['date' => trim($row[0]), 'value' => trim($row[1])];
                }
            }
            fclose($handle);
        }

        foreach ($rows as $row) {
            try {
                if (empty($row['date'])) { $skipped++; continue; }

                // Handle Excel date serials that slipped through as plain numbers
                if (is_numeric($row['date']) && (int)$row['date'] > 1000) {
                    $date = \PhpOffice\PhpSpreadsheet\Shared\Date::excelToDateTimeObject((float)$row['date'])->format('Y-m-d');
                } else {
                    $date = Carbon::parse($row['date'])->format('Y-m-d');
                }

                $value = is_numeric($row['value']) ? (float) $row['value'] : null;
                if ($value === null) { $skipped++; continue; }

                $exists = DB::table('statistica_entries')
                    ->where('series_id', $seriesId)
                    ->where('entry_date', $date)
                    ->first();

                if ($exists) {
                    DB::table('statistica_entries')->where('id', $exists->id)
                        ->update(['value' => $value, 'updated_at' => now()]);
                } else {
                    DB::table('statistica_entries')->insert([
                        'series_id'  => $seriesId,
                        'entry_date' => $date,
                        'value'      => $value,
                        'created_by' => Auth::id(),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);
                }
                $imported++;
            } catch (\Exception $e) {
                $skipped++;
            }
        }

        return back()->with('flash', ['success' => "{$imported} entries imported, {$skipped} skipped."]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // COMPARE PAGE
    // GET /companies/{company}/statistica/compare
    // ─────────────────────────────────────────────────────────────────────────
    public function compare(Company $company)
    {
        $this->authorizeCompany($company);

        $allSeries = DB::table('statistica_series')
            ->where('company_id', $company->id)
            ->where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get(['id', 'name', 'category', 'unit', 'color', 'frequency'])
            ->map(fn($s) => [
                'id'        => $s->id,
                'name'      => $s->name,
                'category'  => $s->category,
                'unit'      => $s->unit,
                'color'     => $s->color,
                'frequency' => $s->frequency,
            ]);

        $selectedIds = array_filter(array_map('intval', explode(',', request('series', ''))));
        $seriesData  = [];

        foreach ($selectedIds as $sid) {
            $s = DB::table('statistica_series')
                ->where('id', $sid)
                ->where('company_id', $company->id)
                ->first();
            if (!$s) continue;

            $entries = DB::table('statistica_entries')
                ->where('series_id', $sid)
                ->orderBy('entry_date')
                ->pluck('value', 'entry_date')
                ->map(fn($v) => (float) $v);

            $seriesData[] = [
                'id'      => $s->id,
                'name'    => $s->name,
                'unit'    => $s->unit,
                'color'   => $s->color,
                'entries' => $entries,
            ];
        }

        return Inertia::render('Statistica/Compare', [
            'company'    => ['id' => $company->id, 'name' => $company->name],
            'allSeries'  => $allSeries,
            'seriesData' => $seriesData,
            'selected'   => $selectedIds,
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // DOWNLOAD TEMPLATE
    // GET /companies/{company}/statistica/template
    // ─────────────────────────────────────────────────────────────────────────
    public function downloadTemplate(Company $company)
    {
        $this->authorizeCompany($company);

        $csv  = "Date,Value,Notes\n";
        $csv .= "2026-01-01,30.50,Optional note\n";
        $csv .= "2026-01-02,30.55,\n";
        $csv .= "2026-01-03,30.48,\n";

        return response($csv, 200, [
            'Content-Type'        => 'text/csv',
            'Content-Disposition' => 'attachment; filename="statistica_import_template.csv"',
        ]);
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PRIVATE — Holt-Winters Double Exponential Smoothing Forecast
    // ─────────────────────────────────────────────────────────────────────────
    private function buildForecast(array $entries, string $frequency): array
    {
        if (count($entries) < 4) return [];

        $values = array_column($entries, 'value');
        $dates  = array_column($entries, 'entry_date');
        $n      = count($values);

        $alpha = 0.3;
        $beta  = 0.1;
        $level = $values[0];
        $trend = ($values[min(3, $n-1)] - $values[0]) / min(3, $n-1);

        for ($i = 1; $i < $n; $i++) {
            $prevLevel = $level;
            $level     = $alpha * $values[$i] + (1 - $alpha) * ($prevLevel + $trend);
            $trend     = $beta * ($level - $prevLevel) + (1 - $beta) * $trend;
        }

        $steps = match($frequency) {
            'daily'     => 30,
            'weekly'    => 12,
            'monthly'   => 6,
            'quarterly' => 4,
            default     => 12,
        };

        $stepDays = match($frequency) {
            'daily'     => 1,
            'weekly'    => 7,
            'monthly'   => 30,
            'quarterly' => 91,
            default     => 1,
        };

        $lastDate = Carbon::parse(end($dates));
        $mean     = array_sum($values) / $n;
        $variance = array_sum(array_map(fn($v) => pow($v - $mean, 2), $values)) / $n;
        $stdDev   = sqrt($variance);
        $forecast = [];

        for ($h = 1; $h <= $steps; $h++) {
            $projDate  = $lastDate->copy()->addDays($stepDays * $h);
            $projValue = $level + ($h * $trend);
            $bandWidth = $stdDev * 1.96 * sqrt($h / $n * 2 + 0.1);

            $forecast[] = [
                'date'  => $projDate->format('Y-m-d'),
                'value' => round($projValue, 4),
                'upper' => round($projValue + $bandWidth, 4),
                'lower' => round(max(0, $projValue - $bandWidth), 4),
            ];
        }

        return $forecast;
    }

    // ─────────────────────────────────────────────────────────────────────────
    // PRIVATE — Growth rate calculations
    // ─────────────────────────────────────────────────────────────────────────
    private function calcGrowthRates(array $entries, string $frequency): array
    {
        if (count($entries) < 2) return [];

        $values = array_column($entries, 'value');
        $dates  = array_column($entries, 'entry_date');
        $n      = count($values);

        $popChanges = [];
        for ($i = 1; $i < $n; $i++) {
            $prev = (float) $values[$i - 1];
            $curr = (float) $values[$i];
            if ($prev == 0) continue;
            $popChanges[] = [
                'date'   => $dates[$i],
                'change' => round($curr - $prev, 4),
                'pct'    => round((($curr - $prev) / abs($prev)) * 100, 2),
            ];
        }

        $yoyChanges = [];
        $dateMap    = array_combine($dates, $values);
        foreach ($entries as $e) {
            $d    = Carbon::parse($e['entry_date']);
            $past = $d->copy()->subYear()->format('Y-m-d');
            if (isset($dateMap[$past]) && $dateMap[$past] != 0) {
                $curr = (float) $e['value'];
                $prev = (float) $dateMap[$past];
                $yoyChanges[] = [
                    'date' => $e['entry_date'],
                    'pct'  => round((($curr - $prev) / abs($prev)) * 100, 2),
                ];
            }
        }

        return [
            'pop' => $popChanges,
            'yoy' => $yoyChanges,
        ];
    }

//─────────────────────────────────────────────────────────────────────────
// MULTIVARIATE FORECAST
// GET /companies/{company}/statistica/multivariate-forecast
// ?target=3&predictors=1,5
// ─────────────────────────────────────────────────────────────────────────
public function multivariateForcast(Company $company)
{
    $this->authorizeCompany($company);
 
    // ── 1. Load all active series for the selector UI ───────────────────
    $allSeries = DB::table('statistica_series')
        ->where('company_id', $company->id)
        ->where('is_active', true)
        ->orderBy('category')
        ->orderBy('name')
        ->get(['id', 'name', 'category', 'unit', 'color', 'frequency'])
        ->map(fn($s) => [
            'id'        => $s->id,
            'name'      => $s->name,
            'category'  => $s->category,
            'unit'      => $s->unit,
            'color'     => $s->color,
            'frequency' => $s->frequency,
        ]);
 
    // ── 2. Parse query params ────────────────────────────────────────────
    $targetId      = (int) request('target', 0);
    $predictorIds  = array_filter(array_map('intval', explode(',', request('predictors', ''))));
 
    // Nothing selected yet — return blank page
    if (!$targetId || empty($predictorIds)) {
        return Inertia::render('Statistica/MultivariateForcast', [
            'company'        => ['id' => $company->id, 'name' => $company->name],
            'allSeries'      => $allSeries,
            'targetId'       => $targetId ?: null,
            'predictorIds'   => array_values($predictorIds),
            'result'         => null,
            'error'          => null,
        ]);
    }
 
    // ── 3. Validate target belongs to company ───────────────────────────
    $targetSeries = DB::table('statistica_series')
        ->where('id', $targetId)
        ->where('company_id', $company->id)
        ->first();
 
    if (!$targetSeries) {
        return Inertia::render('Statistica/MultivariateForcast', [
            'company'      => ['id' => $company->id, 'name' => $company->name],
            'allSeries'    => $allSeries,
            'targetId'     => $targetId,
            'predictorIds' => array_values($predictorIds),
            'result'       => null,
            'error'        => 'Target series not found.',
        ]);
    }
 
    // ── 4. Load target entries (all, unfiltered) ─────────────────────────
    $targetEntries = DB::table('statistica_entries')
        ->where('series_id', $targetId)
        ->orderBy('entry_date')
        ->get(['entry_date', 'value'])
        ->map(fn($e) => ['entry_date' => $e->entry_date, 'value' => (float) $e->value])
        ->toArray();
 
    if (count($targetEntries) < 4) {
        return Inertia::render('Statistica/MultivariateForcast', [
            'company'      => ['id' => $company->id, 'name' => $company->name],
            'allSeries'    => $allSeries,
            'targetId'     => $targetId,
            'predictorIds' => array_values($predictorIds),
            'result'       => null,
            'error'        => 'Target series needs at least 4 data points to run a forecast.',
        ]);
    }
 
    // ── 5. Load each predictor ───────────────────────────────────────────
    $predictors = [];
    foreach ($predictorIds as $pid) {
        if ($pid === $targetId) continue; // safety: skip if same as target
 
        $ps = DB::table('statistica_series')
            ->where('id', $pid)
            ->where('company_id', $company->id)
            ->first();
        if (!$ps) continue;
 
        $entries = DB::table('statistica_entries')
            ->where('series_id', $pid)
            ->orderBy('entry_date')
            ->get(['entry_date', 'value'])
            ->map(fn($e) => ['entry_date' => $e->entry_date, 'value' => (float) $e->value])
            ->toArray();
 
        $predictors[] = [
            'id'       => $ps->id,
            'name'     => $ps->name,
            'unit'     => $ps->unit,
            'color'    => $ps->color,
            'frequency'=> $ps->frequency,
            'entries'  => $entries,
        ];
    }
 
    if (empty($predictors)) {
        return Inertia::render('Statistica/MultivariateForcast', [
            'company'      => ['id' => $company->id, 'name' => $company->name],
            'allSeries'    => $allSeries,
            'targetId'     => $targetId,
            'predictorIds' => array_values($predictorIds),
            'result'       => null,
            'error'        => 'No valid predictor series found.',
        ]);
    }
 
    // ── 6. Build date → value maps ───────────────────────────────────────
    $targetMap = [];
    foreach ($targetEntries as $e) {
        $targetMap[$e['entry_date']] = $e['value'];
    }
 
    $predictorMaps = [];
    foreach ($predictors as $p) {
        $map = [];
        foreach ($p['entries'] as $e) {
            $map[$e['entry_date']] = $e['value'];
        }
        $predictorMaps[$p['id']] = $map;
    }
 
    // ── 7. Find overlapping dates (inner join across target + all predictors)
    $overlapDates = array_keys($targetMap);
    foreach ($predictorMaps as $map) {
        $overlapDates = array_intersect($overlapDates, array_keys($map));
    }
    $overlapDates = array_values($overlapDates);
    sort($overlapDates);
 
    $minOverlap = 5;
    if (count($overlapDates) < $minOverlap) {
        return Inertia::render('Statistica/MultivariateForcast', [
            'company'      => ['id' => $company->id, 'name' => $company->name],
            'allSeries'    => $allSeries,
            'targetId'     => $targetId,
            'predictorIds' => array_values($predictorIds),
            'result'       => null,
            'error'        => 'Not enough overlapping data points between the target and predictor series ('
                              . count($overlapDates) . ' found, minimum ' . $minOverlap . ' required). '
                              . 'Please choose series that share more common dates.',
        ]);
    }
 
    // ── 8. Build regression matrices from overlap ────────────────────────
    // y = target values on overlap dates
    // X = predictor values on overlap dates (one column per predictor) + intercept column
    $y = [];
    $X = [];
    foreach ($overlapDates as $date) {
        $y[] = $targetMap[$date];
        $row = [1.0]; // intercept
        foreach ($predictors as $p) {
            $row[] = $predictorMaps[$p['id']][$date];
        }
        $X[] = $row;
    }
 
    // ── 9. OLS: β = (XᵀX)⁻¹ Xᵀy ────────────────────────────────────────
    $nObs  = count($y);
    $nCols = count($X[0]); // intercept + one per predictor
 
    // Xᵀ (transpose)
    $Xt = [];
    for ($j = 0; $j < $nCols; $j++) {
        $Xt[$j] = [];
        for ($i = 0; $i < $nObs; $i++) {
            $Xt[$j][$i] = $X[$i][$j];
        }
    }
 
    // XᵀX
    $XtX = [];
    for ($j = 0; $j < $nCols; $j++) {
        $XtX[$j] = array_fill(0, $nCols, 0.0);
        for ($k = 0; $k < $nCols; $k++) {
            for ($i = 0; $i < $nObs; $i++) {
                $XtX[$j][$k] += $Xt[$j][$i] * $X[$i][$k];
            }
        }
    }
 
    // Xᵀy
    $Xty = array_fill(0, $nCols, 0.0);
    for ($j = 0; $j < $nCols; $j++) {
        for ($i = 0; $i < $nObs; $i++) {
            $Xty[$j] += $Xt[$j][$i] * $y[$i];
        }
    }
 
    // Invert XᵀX using Gauss-Jordan elimination
    $inv = $this->invertMatrix($XtX, $nCols);
 
    if ($inv === null) {
        return Inertia::render('Statistica/MultivariateForcast', [
            'company'      => ['id' => $company->id, 'name' => $company->name],
            'allSeries'    => $allSeries,
            'targetId'     => $targetId,
            'predictorIds' => array_values($predictorIds),
            'result'       => null,
            'error'        => 'The selected predictor series are too closely correlated with each other (multicollinearity). '
                              . 'Please remove one of the predictors and try again.',
        ]);
    }
 
    // β = inv(XᵀX) × Xᵀy
    $beta = array_fill(0, $nCols, 0.0);
    for ($j = 0; $j < $nCols; $j++) {
        for ($k = 0; $k < $nCols; $k++) {
            $beta[$j] += $inv[$j][$k] * $Xty[$k];
        }
    }
 
    // ── 10. Compute R² and residual standard error ───────────────────────
    $yMean   = array_sum($y) / $nObs;
    $ssTot   = 0.0;
    $ssRes   = 0.0;
    $residuals = [];
    for ($i = 0; $i < $nObs; $i++) {
        $yHat = 0.0;
        for ($j = 0; $j < $nCols; $j++) {
            $yHat += $beta[$j] * $X[$i][$j];
        }
        $residuals[] = $y[$i] - $yHat;
        $ssRes += pow($y[$i] - $yHat, 2);
        $ssTot += pow($y[$i] - $yMean, 2);
    }
    $rSquared = $ssTot > 0 ? round(1 - $ssRes / $ssTot, 4) : 0.0;
    $df       = max(1, $nObs - $nCols);
    $residualSe = sqrt($ssRes / $df);
 
    // ── 11. Holt-Winters baseline on TARGET ──────────────────────────────
    $hwBaseline = $this->buildForecast($targetEntries, $targetSeries->frequency);
 
    // ── 12. Holt-Winters forecasts on each PREDICTOR ────────────────────
    foreach ($predictors as &$p) {
        $p['forecast'] = $this->buildForecast($p['entries'], $p['frequency']);
    }
    unset($p);
 
    // ── 13. Last known predictor values (anchor for delta adjustment) ────
    $predictorLastActual = [];
    foreach ($predictors as $p) {
        $vals = array_column($p['entries'], 'value');
        $predictorLastActual[$p['id']] = end($vals);
    }
 
    // ── 14. Compute regression-adjusted forecast ─────────────────────────
    // adjusted[h] = baseline[h] + Σ βᵢ × (predictorForecast[h] - predictorLastActual[i])
    // β[0] is the intercept — we use it only via the baseline (don't double-add it)
    // coefficients for predictors are β[1], β[2], ...
 
    $adjustedForecast = [];
    $hwSteps          = count($hwBaseline);
 
    for ($h = 0; $h < $hwSteps; $h++) {
        $baseRow = $hwBaseline[$h];
        $delta   = 0.0;
 
        foreach ($predictors as $pidx => $p) {
            $coef           = $beta[$pidx + 1]; // +1 to skip intercept
            $predFutureVal  = isset($p['forecast'][$h]) ? $p['forecast'][$h]['value'] : $predictorLastActual[$p['id']];
            $delta         += $coef * ($predFutureVal - $predictorLastActual[$p['id']]);
        }
 
        $adjValue  = $baseRow['value'] + $delta;
        // Widen confidence band: combine HW band half-width with regression SE
        $hwHalfBand = ($baseRow['upper'] - $baseRow['lower']) / 2;
        $combinedSe = sqrt(pow($hwHalfBand, 2) + pow($residualSe * sqrt(1 + ($h + 1) / $nObs), 2));
 
        $adjustedForecast[] = [
            'date'     => $baseRow['date'],
            'baseline' => round($baseRow['value'], 4),
            'value'    => round($adjValue, 4),
            'upper'    => round($adjValue + $combinedSe, 4),
            'lower'    => round(max(0, $adjValue - $combinedSe), 4),
        ];
    }
 
    // ── 15. Build coefficients summary for display ───────────────────────
    $coefficients = [];
    foreach ($predictors as $pidx => $p) {
        $coefficients[] = [
            'series_id'   => $p['id'],
            'series_name' => $p['name'],
            'coefficient' => round($beta[$pidx + 1], 6),
        ];
    }
 
    // ── 16. Build historical target data for chart ───────────────────────
    $historicalTarget = array_map(fn($e) => [
        'date'  => $e['entry_date'],
        'value' => $e['value'],
    ], $targetEntries);
 
    // ── 17. Return to view ───────────────────────────────────────────────
    return Inertia::render('Statistica/MultivariateForcast', [
        'company'      => ['id' => $company->id, 'name' => $company->name],
        'allSeries'    => $allSeries,
        'targetId'     => $targetId,
        'predictorIds' => array_values(array_map(fn($p) => $p['id'], $predictors)),
        'result'       => [
            'target' => [
                'id'        => $targetSeries->id,
                'name'      => $targetSeries->name,
                'unit'      => $targetSeries->unit,
                'color'     => $targetSeries->color,
                'frequency' => $targetSeries->frequency,
                'historical'=> $historicalTarget,
                'forecast'  => $adjustedForecast,
            ],
            'predictors'      => $predictors,
            'r_squared'       => $rSquared,
            'overlap_count'   => count($overlapDates),
            'coefficients'    => $coefficients,
        ],
        'error' => null,
    ]);
}
 
// ─────────────────────────────────────────────────────────────────────────
// PRIVATE — Gauss-Jordan matrix inversion
// Returns null if matrix is singular (multicollinearity)
// ─────────────────────────────────────────────────────────────────────────
private function invertMatrix(array $M, int $n): ?array
{
    // Build augmented matrix [M | I]
    $aug = [];
    for ($i = 0; $i < $n; $i++) {
        $aug[$i] = $M[$i];
        for ($j = 0; $j < $n; $j++) {
            $aug[$i][$n + $j] = ($i === $j) ? 1.0 : 0.0;
        }
    }
 
    for ($col = 0; $col < $n; $col++) {
        // Find pivot
        $pivot = $col;
        for ($row = $col + 1; $row < $n; $row++) {
            if (abs($aug[$row][$col]) > abs($aug[$pivot][$col])) {
                $pivot = $row;
            }
        }
        [$aug[$col], $aug[$pivot]] = [$aug[$pivot], $aug[$col]];
 
        if (abs($aug[$col][$col]) < 1e-12) return null; // singular
 
        $div = $aug[$col][$col];
        for ($j = 0; $j < 2 * $n; $j++) {
            $aug[$col][$j] /= $div;
        }
 
        for ($row = 0; $row < $n; $row++) {
            if ($row === $col) continue;
            $factor = $aug[$row][$col];
            for ($j = 0; $j < 2 * $n; $j++) {
                $aug[$row][$j] -= $factor * $aug[$col][$j];
            }
        }
    }
 
    // Extract right half
    $inv = [];
    for ($i = 0; $i < $n; $i++) {
        $inv[$i] = array_slice($aug[$i], $n);
    }
    return $inv;
}

}