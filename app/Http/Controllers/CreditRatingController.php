<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\CreditRatingSession;
use App\Models\CreditRatingStreamResult;
use Illuminate\Http\Request;
use Inertia\Inertia;

class CreditRatingController extends Controller
{
    // ─── Stream catalogue ────────────────────────────────────────────────────
    private const STREAM_LABELS = [
        'leasing'           => 'Leasing',
        'ijara'             => 'Ijara Mortgage',
        'direct_factoring'  => 'Direct Factoring',
        'reverse_factoring' => 'Reverse Factoring',
        'portfolio_mortgage'=> 'Portfolio Mortgage',
        'microfinance'      => 'Microfinance',
        'consumer_finance'  => 'Consumer Finance',
        'sukuk'             => 'Sukuk',
        'securitization'    => 'Securitization',
    ];

    // ─── ECL % → Rating ──────────────────────────────────────────────────────
    private const ECL_TO_RATING = [
        ['max' => 1,   'rating' => 'AAA', 'min' => 0,   'max_ecl' => 1],
        ['max' => 2,   'rating' => 'AA',  'min' => 1,   'max_ecl' => 2],
        ['max' => 4,   'rating' => 'A',   'min' => 2,   'max_ecl' => 4],
        ['max' => 6,   'rating' => 'BBB', 'min' => 4,   'max_ecl' => 6],
        ['max' => 10,  'rating' => 'BB',  'min' => 6,   'max_ecl' => 10],
        ['max' => 15,  'rating' => 'B',   'min' => 10,  'max_ecl' => 15],
        ['max' => 25,  'rating' => 'CCC', 'min' => 15,  'max_ecl' => 25],
        ['max' => 999, 'rating' => 'D',   'min' => 25,  'max_ecl' => 100],
    ];

    // ─── NPL weighted score → Rating ─────────────────────────────────────────
    private const SCORE_TO_RATING = [
        ['max' => 1.8, 'rating' => 'AAA', 'ecl_min' => 0,   'ecl_max' => 1],
        ['max' => 2.4, 'rating' => 'AA',  'ecl_min' => 1,   'ecl_max' => 2],
        ['max' => 2.9, 'rating' => 'A',   'ecl_min' => 2,   'ecl_max' => 4],
        ['max' => 3.3, 'rating' => 'BBB', 'ecl_min' => 4,   'ecl_max' => 6],
        ['max' => 3.7, 'rating' => 'BB',  'ecl_min' => 6,   'ecl_max' => 10],
        ['max' => 4.1, 'rating' => 'B',   'ecl_min' => 10,  'ecl_max' => 15],
        ['max' => 4.5, 'rating' => 'CCC', 'ecl_min' => 15,  'ecl_max' => 25],
        ['max' => 999, 'rating' => 'D',   'ecl_min' => 25,  'ecl_max' => 100],
    ];

    // ─── NPL indicator weights ────────────────────────────────────────────────
    private const NPL_WEIGHTS = [
        'npl_ratio'            => 0.30,
        'days_past_due'        => 0.20,
        'collateral_coverage'  => 0.15,
        'client_concentration' => 0.15,
        'portfolio_vintage'    => 0.10,
        'sector_concentration' => 0.10,
    ];

    // =========================================================================
    // INDEX — load page
    // =========================================================================
    public function index(Company $company)
    {
        $activeStreams = $this->getActiveStreams($company);

        $sessions = CreditRatingSession::where('company_id', $company->id)
            ->with('streamResults')
            ->orderByDesc('created_at')
            ->get()
            ->map(fn($s) => $this->formatSession($s));

        return Inertia::render('Tools/CreditRating', [
            'company'       => $company,
            'activeStreams'  => $activeStreams,
            'sessions'      => $sessions,
            'eclToRating'   => self::ECL_TO_RATING,
            'nplWeights'    => self::NPL_WEIGHTS,
        ]);
    }

    // =========================================================================
    // CALCULATE — run only, no save
    // =========================================================================
    public function calculate(Request $request, Company $company)
    {
        $validated = $request->validate([
            'model_type'  => 'required|in:ifrs9,npl',
            'streams'     => 'required|array|min:1',
            'streams.*.stream_key' => 'required|string',
            'streams.*.inputs'     => 'required|array',
        ]);

        $results = $this->runCalculation(
            $validated['model_type'],
            $validated['streams']
        );

        return response()->json($results);
    }

    // =========================================================================
    // SAVE — calculate + persist
    // =========================================================================
    public function save(Request $request, Company $company)
    {
        $validated = $request->validate([
            'session_name' => 'required|string|max:120',
            'model_type'   => 'required|in:ifrs9,npl',
            'streams'      => 'required|array|min:1',
            'streams.*.stream_key' => 'required|string',
            'streams.*.inputs'     => 'required|array',
        ]);

        $results = $this->runCalculation(
            $validated['model_type'],
            $validated['streams']
        );

        // Persist session
        $session = CreditRatingSession::create([
            'company_id'      => $company->id,
            'created_by'      => auth()->id(),
            'session_name'    => $validated['session_name'],
            'model_type'      => $validated['model_type'],
            'overall_rating'  => $results['overall_rating'],
            'overall_ecl'     => $results['overall_ecl'],
            'total_portfolio' => $results['total_portfolio'],
        ]);

        foreach ($results['streams'] as $streamData) {
            CreditRatingStreamResult::create([
                'session_id'        => $session->id,
                'stream_key'        => $streamData['stream_key'],
                'stream_label'      => $streamData['stream_label'],
                'inputs'            => $streamData['inputs'],
                'portfolio_balance' => $streamData['portfolio_balance'],
                'weighted_ecl'      => $streamData['weighted_ecl'],
                'rating'            => $streamData['rating'],
                'suggested_ecl_min' => $streamData['suggested_ecl_min'],
                'suggested_ecl_max' => $streamData['suggested_ecl_max'],
            ]);
        }

        return response()->json([
            'session' => $this->formatSession($session->load('streamResults')),
        ]);
    }

    // =========================================================================
    // DELETE session
    // =========================================================================
    public function destroy(Company $company, CreditRatingSession $session)
    {
        abort_if($session->company_id !== $company->id, 403);
        $session->delete();
        return response()->json(['ok' => true]);
    }

    // =========================================================================
    // EXPORT — handled by CreditRatingExporter
    // =========================================================================
    public function export(Company $company, CreditRatingSession $session)
    {
        abort_if($session->company_id !== $company->id, 403);
        $session->load('streamResults');

        $exporter = new \App\Exports\CreditRatingExporter($session);
        return $exporter->download("credit-rating-{$session->session_name}.xlsx");
    }

    // =========================================================================
    // PRIVATE HELPERS
    // =========================================================================

    private function getActiveStreams(Company $company): array
    {
        $productTypes = $company->product_types ?? [];
        $streams = [];
        foreach (self::STREAM_LABELS as $key => $label) {
            if (in_array($key, $productTypes)) {
                $streams[] = ['key' => $key, 'label' => $label];
            }
        }
        return $streams;
    }

    private function runCalculation(string $modelType, array $streamsInput): array
    {
        $streamResults   = [];
        $totalPortfolio  = 0;
        $weightedEclSum  = 0;

        foreach ($streamsInput as $streamInput) {
            $key     = $streamInput['stream_key'];
            $label   = self::STREAM_LABELS[$key] ?? $key;
            $inputs  = $streamInput['inputs'];

            if ($modelType === 'ifrs9') {
                $result = $this->calcIfrs9($inputs);
            } else {
                $result = $this->calcNpl($inputs);
            }

            $balance         = (float) ($inputs['total_portfolio'] ?? 0);
            $totalPortfolio += $balance;
            $weightedEclSum += $balance * $result['weighted_ecl'];

            $streamResults[] = [
                'stream_key'        => $key,
                'stream_label'      => $label,
                'inputs'            => $inputs,
                'portfolio_balance' => $balance,
                'weighted_ecl'      => $result['weighted_ecl'],
                'rating'            => $result['rating'],
                'suggested_ecl_min' => $result['suggested_ecl_min'],
                'suggested_ecl_max' => $result['suggested_ecl_max'],
                'detail'            => $result['detail'] ?? [],
            ];
        }

        // Overall portfolio — balance-weighted ECL
        $overallEcl    = $totalPortfolio > 0 ? $weightedEclSum / $totalPortfolio : 0;
        $overallRating = $this->eclToRating($overallEcl);

        return [
            'streams'         => $streamResults,
            'overall_rating'  => $overallRating['rating'],
            'overall_ecl'     => round($overallEcl, 4),
            'total_portfolio' => $totalPortfolio,
        ];
    }

    // ─── IFRS 9 calculation ───────────────────────────────────────────────────
    private function calcIfrs9(array $inputs): array
    {
        $total   = (float) ($inputs['total_portfolio'] ?? 0);
        $stages  = ['stage1', 'stage2', 'stage3'];
        $eclSum  = 0;
        $detail  = [];

        foreach ($stages as $stage) {
            $balance  = (float) ($inputs["{$stage}_balance"]  ?? 0);
            $rate     = (float) ($inputs["{$stage}_ecl_rate"] ?? 0);
            $eclAmt   = $balance * ($rate / 100);
            $eclSum  += $eclAmt;
            $detail[$stage] = [
                'balance'  => $balance,
                'ecl_rate' => $rate,
                'ecl_amt'  => $eclAmt,
                'pct_of_portfolio' => $total > 0 ? round($balance / $total * 100, 2) : 0,
            ];
        }

        $weightedEcl = $total > 0 ? ($eclSum / $total) * 100 : 0;
        $ratingData  = $this->eclToRating($weightedEcl);

        return [
            'weighted_ecl'      => round($weightedEcl, 4),
            'rating'            => $ratingData['rating'],
            'suggested_ecl_min' => $ratingData['min'],
            'suggested_ecl_max' => $ratingData['max_ecl'],
            'detail'            => $detail,
        ];
    }

    // ─── NPL Scorecard calculation ────────────────────────────────────────────
    private function calcNpl(array $inputs): array
    {
        $weightedScore = 0;
        $detail        = [];

        foreach (self::NPL_WEIGHTS as $indicator => $weight) {
            $score          = (float) ($inputs[$indicator] ?? 1);
            $score          = max(1, min(5, $score)); // clamp 1–5
            $weightedScore += $score * $weight;
            $detail[$indicator] = [
                'score'  => $score,
                'weight' => $weight,
                'contribution' => round($score * $weight, 4),
            ];
        }

        $ratingData = $this->scoreToRating($weightedScore);

        // Midpoint of suggested ECL range as the representative ECL
        $midEcl = ($ratingData['ecl_min'] + $ratingData['ecl_max']) / 2;

        return [
            'weighted_ecl'      => round($midEcl, 4),
            'rating'            => $ratingData['rating'],
            'suggested_ecl_min' => $ratingData['ecl_min'],
            'suggested_ecl_max' => $ratingData['ecl_max'],
            'weighted_score'    => round($weightedScore, 4),
            'detail'            => $detail,
        ];
    }

    // ─── Lookup helpers ───────────────────────────────────────────────────────
    private function eclToRating(float $ecl): array
    {
        foreach (self::ECL_TO_RATING as $band) {
            if ($ecl < $band['max']) return $band;
        }
        return end(self::ECL_TO_RATING);
    }

    private function scoreToRating(float $score): array
    {
        foreach (self::SCORE_TO_RATING as $band) {
            if ($score < $band['max']) return $band;
        }
        return end(self::SCORE_TO_RATING);
    }

    private function formatSession(CreditRatingSession $session): array
    {
        return [
            'id'              => $session->id,
            'session_name'    => $session->session_name,
            'model_type'      => $session->model_type,
            'overall_rating'  => $session->overall_rating,
            'overall_ecl'     => $session->overall_ecl,
            'total_portfolio' => $session->total_portfolio,
            'created_at'      => $session->created_at->format('d M Y, H:i'),
            'streams'         => $session->streamResults->map(fn($r) => [
                'stream_key'        => $r->stream_key,
                'stream_label'      => $r->stream_label,
                'inputs'            => $r->inputs,
                'portfolio_balance' => $r->portfolio_balance,
                'weighted_ecl'      => $r->weighted_ecl,
                'rating'            => $r->rating,
                'suggested_ecl_min' => $r->suggested_ecl_min,
                'suggested_ecl_max' => $r->suggested_ecl_max,
            ])->values()->all(),
        ];
    }
}