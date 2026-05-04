<?php

// app/Http/Controllers/Admin/HealthGraphController.php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
// Spatie model that stores historical points
use Spatie\Health\Models\HealthCheckResultHistoryItem as History;

class HealthGraphController extends Controller
{
    /**
     * Render the admin page (Blade will request JSON from `series`).
     */
    public function index(Request $request)
    {
        $header_js_defines = ['resources/js/admins/health_graphs.js'];
        $header_css_defines = [
            // 'resources/css/clients/index.css',
        ];

        // Share the variable globally
        view()->share('header_js_defines', $header_js_defines);
        view()->share('header_css_defines', $header_css_defines);
        // Provide available check names to help the UI build filters.
        $checks = History::query()->select('check_name')->distinct()->orderBy('check_name')->pluck('check_name')->all();

        return view('admin.health.graphs.index', [
            'checks' => $checks,
            // sensible defaults for the first render
            'defaultRange' => '24h',
        ]);
    }

    /**
     * Return time-series JSON for selected checks and range.
     * Example query:
     *   GET /admin/health/graphs/series?range=7d&checks[]=DatabaseCheck&checks[]=QuerySpeed
     */
    public function series(Request $request)
    {
        $validated = $request->validate([
            'range' => ['sometimes', Rule::in(['24h', '7d', '30d', '90d'])],
            'checks' => ['sometimes', 'array'],
            'checks.*' => ['string', 'max:255'],
        ]);

        $range = $validated['range'] ?? '24h';
        $since = $this->rangeStart($range);

        $q = History::query()->where('created_at', '>=', $since);

        if (! empty($validated['checks'])) {
            $q->whereIn('check_name', $validated['checks']);
        }

        // Pull minimal fields for the graph; meta is JSON, may contain elapsed_ms, etc.
        $rows = $q->orderBy('created_at')->get(['check_name', 'status', 'short_summary', 'meta', 'created_at']);

        // Group by check_name → dataset per check
        $datasets = [];
        foreach ($rows->groupBy('check_name') as $checkName => $items) {
            $points = [];
            foreach ($items as $it) {
                $meta = is_array($it->meta) ? $it->meta : (json_decode($it->meta ?? '[]', true) ?: []);
                $points[] = [
                    't' => $it->created_at->toIso8601String(),
                    'status' => $this->statusToNumeric($it->status), // ok=1, warning=0, failed/crashed=-1, unknown=null
                    'label' => $it->status,
                    'summary' => $it->short_summary,
                    'elapsed_ms' => $meta['elapsed_ms'] ?? null, // e.g. from your QuerySpeedCheck
                ];
            }

            $datasets[] = [
                'name' => $checkName,
                'points' => $points,
            ];
        }

        return response()->json([
            'range' => $range,
            'since' => $since->toIso8601String(),
            'now' => Carbon::now()->toIso8601String(),
            'datasets' => $datasets,
        ]);
    }

    /**
     * Map Spatie statuses to numeric values for charting.
     * ok → 1, warning → 0, failed/crashed → -1, unknown → null.
     */
    protected function statusToNumeric(?string $status): ?int
    {
        $s = strtolower((string) $status);

        return match ($s) {
            'ok' => 1,
            'warning' => 0,
            'failed', 'crashed' => -1,
            default => null,
        };
    }

    /**
     * Convert range to a Carbon start time.
     */
    protected function rangeStart(string $range): Carbon
    {
        return match ($range) {
            '24h' => Carbon::now()->subHours(24),
            '7d' => Carbon::now()->subDays(7),
            '30d' => Carbon::now()->subDays(30),
            '90d' => Carbon::now()->subDays(90),
            default => Carbon::now()->subHours(24),
        };
    }
}
