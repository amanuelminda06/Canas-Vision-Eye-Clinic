<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Audit;
use App\Support\Pdf\PdfWriter;
use App\Support\Reporting\Reports;
use App\Support\Settings;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * CMS reporting (OWNER only): build a summary or detailed report over a
 * clinic-local date range and export it as a PDF.
 *
 * The export is audited (EXPORTED) like the other data exports. Clinical data
 * is never included — Reports reads only non-clinical, aggregate surfaces.
 */
class ReportController extends Controller
{
    /** GET /dashboard/reports — the filter form. */
    public function index(Request $request): Response
    {
        $range = Reports::resolveRange($request->query());

        return response()->view('reports.index', [
            'sections' => Reports::SECTIONS,
            'types' => Reports::TYPES,
            'section' => Reports::normalizeSection((string) $request->query('section', 'overview')),
            'type' => Reports::normalizeType((string) $request->query('type', 'summary')),
            'dateFrom' => $range['fromKey'],
            'dateTo' => $range['toKey'],
        ]);
    }

    /** GET /dashboard/reports/export — the PDF download. */
    public function export(Request $request): Response
    {
        $actor = $request->user();
        $filters = [
            'dateFrom' => (string) $request->query('dateFrom', ''),
            'dateTo' => (string) $request->query('dateTo', ''),
            'section' => (string) $request->query('section', 'overview'),
            'type' => (string) $request->query('type', 'summary'),
        ];

        $report = Reports::build($filters);

        Audit::write('report', 'export', 'EXPORTED', null, array_merge($filters, [
            'format' => 'pdf',
            'period' => $report['period'],
        ]), ['id' => $actor->id, 'name' => $actor->name]);

        $bytes = $this->renderPdf($report);
        $filename = sprintf('report-%s-%s-%s.pdf', $report['section'], $report['type'], gmdate('Y-m-d'));

        return response($bytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, max-age=0, must-revalidate',
        ]);
    }

    private function renderPdf(array $report): string
    {
        $pdf = PdfWriter::make();

        $pdf->writeHeading((string) Settings::get('clinic_name', 'Canas Vision Eye Clinic'), 18.0);
        $pdf->writeText($report['title'], 13.0, 'F1', 2.0);
        $pdf->writeText(__('reports.period', ['period' => $report['period']], 'en'), 9.5, 'F1', 2.0);
        $pdf->writeText(__('reports.generated', ['at' => now()->toDayDateTimeString()], 'en'), 8.5, 'F1', 8.0);

        $pdf->writeHeading(__('reports.summary.heading', [], 'en'), 12.0);

        foreach ($report['summary'] as $row) {
            $pdf->writeText($row['label'].': '.$row['value'], 9.5, 'F1', 1.0);
        }

        foreach ($report['tables'] as $table) {
            $pdf->writeSpacer(6.0);
            $pdf->writeHeading($table['title'], 12.0);
            $pdf->writeTable($table['columns'], $table['rows'], $table['weights']);
        }

        return $pdf->output();
    }
}
