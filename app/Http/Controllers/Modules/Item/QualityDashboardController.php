<?php

namespace App\Http\Controllers\Modules\Item;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Quality\QualityReport;
use Inertia\Inertia;
use Inertia\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** Quality Dashboard and its CSV exports (FR-Q9). */
class QualityDashboardController extends Controller
{
    public function __construct(private QualityReport $report) {}

    public function index(): Response
    {
        return Inertia::render('item/quality-dashboard/Index', [
            'summary' => $this->report->summary(),
            'distribution' => $this->report->distribution(),
            'byRule' => $this->report->byRule(),
            'blocked' => $this->report->blocked(),
            'weekly' => $this->report->weekly(),
        ]);
    }

    /** ?type=items (one row per item) or ?type=issues (one row per issue needing attention). */
    public function export(string $type): StreamedResponse
    {
        abort_unless(in_array($type, ['items', 'issues'], true), 404);
        AuditLog::record('quality.exported', null, "Exported item quality {$type}");
        $rows = $type === 'items' ? $this->report->itemRows() : $this->report->issueRows();

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF"); // UTF-8 BOM so Excel shows ৳ and Bangla correctly
            foreach ($rows as $row) {
                fputcsv($out, $row);
            }
            fclose($out);
        }, "item-quality-{$type}-".now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
