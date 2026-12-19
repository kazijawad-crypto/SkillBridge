<?php

namespace App\Http\Controllers;

use App\Services\AnalyticsService;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AnalyticsController extends Controller
{
    public function index(Request $request, AnalyticsService $analytics): View
    {
        $filters = $this->filters($request, $analytics);
        $projects = $analytics->projects($request->user())->orderBy('title')->get(['id', 'title']);
        $report = $analytics->report($request->user(), $filters);

        return view('analytics.index', compact('filters', 'projects', 'report'));
    }

    public function export(Request $request, AnalyticsService $analytics): StreamedResponse
    {
        $filters = $this->filters($request, $analytics);
        $report = $analytics->report($request->user(), $filters);

        return response()->streamDownload(function () use ($report) {
            $file = fopen('php://output', 'w');
            fputcsv($file, ['Metric', 'Value'], escape: '');
            foreach ($report['rows'] as $row) {
                fputcsv($file, $row, escape: '');
            }
            if ($report['includesLegacyPayments']) {
                fputcsv($file, ['Data note', 'Legacy invoice balances use their last recorded update date.'], escape: '');
            }
            fclose($file);
        }, 'skillbridge-analytics.csv', ['Content-Type' => 'text/csv; charset=UTF-8', 'Cache-Control' => 'private, no-store']);
    }

    private function filters(Request $request, AnalyticsService $analytics): array
    {
        $user = $request->user();
        abort_unless($user->isClient() || $user->isFreelancer(), 403);

        $filters = $request->validate([
            'project_id' => ['nullable', 'integer', 'min:1'],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'through' => ['nullable', 'date_format:Y-m-d', ...($request->filled('from') ? ['after_or_equal:from'] : [])],
        ]);
        if (isset($filters['project_id'])) {
            abort_unless($analytics->projects($user)->whereKey($filters['project_id'])->exists(), 404);
        }

        return $filters;
    }
}
