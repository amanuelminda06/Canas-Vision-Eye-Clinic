<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Support\Reporting\Reports;
use App\Support\Roles;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Concerns\CreatesPatients;
use Tests\Concerns\CreatesSales;
use Tests\Concerns\CreatesUsers;
use Tests\TestCase;

/**
 * CMS reporting (OWNER only): the filter page, summary and detailed PDFs,
 * clinic-local date filtering and the audited export.
 */
class ReportTest extends TestCase
{
    use CreatesPatients;
    use CreatesSales;
    use CreatesUsers;
    use RefreshDatabase;

    public function test_the_owner_can_open_the_report_filter_page(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);

        $this->actingAs($owner)
            ->get('/dashboard/reports')
            ->assertOk()
            ->assertSee(__('reports.title'))
            ->assertSee(__('reports.section.sales'))
            ->assertSee(__('reports.form.detailed'));
    }

    public function test_other_roles_cannot_reach_the_reports(): void
    {
        foreach ([Roles::RECEPTION, Roles::STAFF] as $role) {
            $this->actingAs($this->createUser(['role' => $role]))
                ->get('/dashboard/reports')
                ->assertRedirect('/403');
        }
    }

    public function test_a_summary_export_returns_a_pdf_with_the_headline_figures(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $service = $this->createService(['current_price' => '300.00']);

        $this->createSale([
            'created_by' => $owner->id,
            'status' => 'CONFIRMED',
            'sale_date' => '2026-06-15 10:00:00',
        ], [['service' => $service, 'qty' => 2]]);

        $response = $this->actingAs($owner)->get(
            '/dashboard/reports/export?section=sales&type=summary&dateFrom=2026-06-01&dateTo=2026-06-30'
        );

        $response->assertOk();
        $response->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringContainsString(
            'attachment; filename="report-sales-summary-',
            (string) $response->headers->get('Content-Disposition'),
        );

        $body = (string) $response->getContent();

        $this->assertStringStartsWith('%PDF-1.4', $body);
        $this->assertStringContainsString('Sales report', $body);
        $this->assertStringContainsString(__('reports.summary.confirmedRevenue', [], 'en'), $body);
        $this->assertStringContainsString('ETB 600.00', $body);
    }

    public function test_a_detailed_export_lists_the_individual_rows(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $service = $this->createService(['current_price' => '300.00']);
        $patient = $this->createPatient(['full_name' => 'Detail Row Patient']);
        $sale = $this->createSale([
            'created_by' => $owner->id,
            'patient_id' => $patient->id,
            'status' => 'CONFIRMED',
            'sale_date' => '2026-06-15 10:00:00',
        ], [['service' => $service, 'qty' => 1]]);

        $response = $this->actingAs($owner)->get(
            '/dashboard/reports/export?section=sales&type=detailed&dateFrom=2026-06-01&dateTo=2026-06-30'
        );

        $response->assertOk();

        $body = (string) $response->getContent();

        $this->assertStringContainsString('Detail Row Patient', $body);
        $this->assertStringContainsString((string) $sale->receipt_number, $body);
        $this->assertStringContainsString('ETB 300.00', $body);
    }

    public function test_the_date_range_excludes_rows_outside_it(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);
        $service = $this->createService();

        $inside = $this->createSale([
            'created_by' => $owner->id,
            'sale_date' => '2026-06-15 10:00:00',
        ], [['service' => $service, 'qty' => 1]]);
        $outside = $this->createSale([
            'created_by' => $owner->id,
            'sale_date' => '2026-01-10 10:00:00',
        ], [['service' => $service, 'qty' => 1]]);

        $body = (string) $this->actingAs($owner)->get(
            '/dashboard/reports/export?section=sales&type=detailed&dateFrom=2026-06-01&dateTo=2026-06-30'
        )->getContent();

        $this->assertStringContainsString((string) $inside->receipt_number, $body);
        $this->assertStringNotContainsString((string) $outside->receipt_number, $body);
    }

    public function test_the_overview_falls_back_to_a_summary(): void
    {
        $report = Reports::build([
            'section' => 'overview',
            'type' => 'detailed',
            'dateFrom' => '2026-06-01',
            'dateTo' => '2026-06-30',
        ]);

        $this->assertSame('summary', $report['type']);
        $this->assertSame([], $report['tables']);
        $this->assertNotSame([], $report['summary']);
    }

    public function test_the_export_is_audited(): void
    {
        $owner = $this->createUser(['role' => Roles::OWNER]);

        $this->actingAs($owner)
            ->get('/dashboard/reports/export?section=patients&type=summary&dateFrom=2026-06-01&dateTo=2026-06-30')
            ->assertOk();

        $audit = AuditLog::query()->where('action', 'EXPORTED')->firstOrFail();

        $this->assertSame('report', $audit->entity);
        $this->assertSame('export', $audit->entity_id);
        $this->assertSame('pdf', $audit->new_json['format']);
        $this->assertSame('patients', $audit->new_json['section']);
        $this->assertSame('2026-06-01 → 2026-06-30', $audit->new_json['period']);
    }
}
