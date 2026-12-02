<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\Pdf\PdfWriter;
use PHPUnit\Framework\TestCase;

/**
 * The tiny PDF writer behind the report exports. These assertions keep the
 * byte structure valid and the text/table behaviour stable without a browser.
 */
class PdfWriterTest extends TestCase
{
    public function test_it_produces_a_valid_single_page_pdf(): void
    {
        $pdf = PdfWriter::make()->output();

        $this->assertStringStartsWith('%PDF-1.4', $pdf);
        $this->assertStringContainsString('/Type /Catalog', $pdf);
        $this->assertStringContainsString('/Type /Pages', $pdf);
        $this->assertStringContainsString('/Type /Page ', $pdf);
        $this->assertStringContainsString('startxref', $pdf);
        $this->assertStringEndsWith('%%EOF', $pdf);
    }

    public function test_the_cross_reference_offsets_point_at_real_objects(): void
    {
        $writer = PdfWriter::make();
        $writer->writeText('Revenue report');
        $pdf = $writer->output();

        preg_match('/startxref\n(\d+)\n%%EOF$/', $pdf, $startxref);
        $this->assertNotEmpty($startxref, 'The PDF has no startxref.');

        $this->assertSame('xref', substr($pdf, (int) $startxref[1], 4));

        preg_match('/xref\n0 (\d+)\n(.*?)trailer/s', $pdf, $xref);
        $this->assertNotEmpty($xref, 'The PDF has no cross-reference table.');

        $entries = array_values(array_filter(explode("\n", trim($xref[2]))));
        $this->assertCount((int) $xref[1], $entries);

        foreach ($entries as $index => $entry) {
            if ($index === 0) {
                continue; // the free-list head
            }

            $offset = (int) substr($entry, 0, 10);
            $this->assertStringStartsWith($index.' 0 obj', substr($pdf, $offset, 20));
        }
    }

    public function test_it_escapes_pdf_special_characters(): void
    {
        $writer = PdfWriter::make();
        $writer->writeText('Revenue (net) \\ fees');
        $pdf = $writer->output();

        $this->assertStringContainsString('Revenue \\(net\\) \\\\ fees', $pdf);
    }

    public function test_it_wraps_long_text_and_breaks_pages(): void
    {
        $writer = PdfWriter::make();

        for ($i = 0; $i < 200; $i++) {
            $writer->writeText("Line {$i} ".str_repeat('long report text ', 8));
        }

        $pdf = $writer->output();

        $this->assertGreaterThan(1, preg_match_all('#/Type /Page /Parent#', $pdf));
        $this->assertStringContainsString('Line 0', $pdf);
        $this->assertStringContainsString('Line 199', $pdf);
    }

    public function test_it_renders_table_headers_and_rows(): void
    {
        $writer = PdfWriter::make();
        $writer->writeTable(
            ['Receipt', 'Patient', 'Total'],
            [
                ['R-1001', 'Jane Doe', 'ETB 300.00'],
                ['R-1002', 'John Roe', 'ETB 150.00'],
            ],
            [2, 3, 2],
        );
        $pdf = $writer->output();

        foreach (['Receipt', 'Patient', 'Total', 'R-1001', 'Jane Doe', 'ETB 300.00', 'R-1002', 'John Roe'] as $text) {
            $this->assertStringContainsString($text, $pdf);
        }

        // Headers use Helvetica (F1); rows use the monospaced Courier (F2).
        $this->assertStringContainsString('/F1 ', $pdf);
        $this->assertStringContainsString('/F2 ', $pdf);
    }

    public function test_a_long_table_breaks_across_pages(): void
    {
        $rows = [];

        for ($i = 0; $i < 120; $i++) {
            $rows[] = ['R-'.$i, 'Patient '.$i, 'ETB 100.00'];
        }

        $writer = PdfWriter::make();
        $writer->writeTable(['Receipt', 'Patient', 'Total'], $rows);
        $pdf = $writer->output();

        $this->assertGreaterThan(1, preg_match_all('#/Type /Page /Parent#', $pdf));
        $this->assertStringContainsString('R-0', $pdf);
        $this->assertStringContainsString('R-119', $pdf);
    }
}
