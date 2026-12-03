<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\ClinicTime;
use App\Support\Sales\Receipt;
use App\Support\Settings;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * TEMPORARY deployment diagnostic for the "500 on Confirm sale" report.
 *
 * Replays exactly what SaleController::store writes — the receipt-counter
 * claim, the sale row and one line — inside a transaction that is ALWAYS
 * rolled back, and returns what the database said. OWNER-only; harmless on a
 * healthy database because nothing is committed.
 *
 * Delete this controller and its route once the production error is known.
 */
class SaleDiagnosticController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $report = [
            'driver' => DB::connection()->getDriverName(),
            'database' => DB::connection()->getDatabaseName(),
            'timezone' => Settings::timezone(),
            'tables' => [],
            'receiptCounter' => null,
            'maxReceiptNumber' => null,
            'claim' => null,
            'insert' => null,
            'error' => null,
        ];

        foreach (['sales', 'sale_lines', 'receipt_counters', 'services'] as $table) {
            try {
                $report['tables'][$table] = Schema::hasTable($table);
            } catch (Throwable $e) {
                $report['tables'][$table] = 'probe failed: '.$e->getMessage();
            }
        }

        try {
            $report['receiptCounter'] = DB::table('receipt_counters')->get()->all();
            $report['maxReceiptNumber'] = DB::table('sales')->max('receipt_number');
        } catch (Throwable $e) {
            $report['error'] = $this->describe($e);
        }

        $tz = Settings::timezone();
        $now = ClinicTime::nowUtc();

        DB::beginTransaction();

        try {
            $receiptNumber = Receipt::nextReceiptNumber($now, $tz);
            $report['claim'] = $receiptNumber;

            $serviceId = DB::table('services')->orderBy('id')->value('id');

            $saleId = (string) Str::ulid();

            DB::table('sales')->insert([
                'id' => $saleId,
                'receipt_number' => $receiptNumber,
                'patient_id' => null,
                'doctor_id' => null,
                'sale_date' => $now,
                'status' => 'CONFIRMED',
                'payment_method' => 'CASH',
                'total' => '0.00',
                'created_by' => (string) $request->user()->id,
                'confirmed_at' => $now,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            if ($serviceId !== null) {
                DB::table('sale_lines')->insert([
                    'id' => (string) Str::ulid(),
                    'sale_id' => $saleId,
                    'service_id' => $serviceId,
                    'service_name_snapshot' => 'diagnostic (rolled back)',
                    'qty' => 1,
                    'unit_price' => '0.00',
                    'line_total' => '0.00',
                ]);
            }

            $report['insert'] = 'ok (rolled back)';
        } catch (Throwable $e) {
            $report['error'] = $this->describe($e);
        } finally {
            DB::rollBack();
        }

        $report['ok'] = $report['error'] === null;

        return response()->json($report, $report['ok'] ? 200 : 500, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /** @return array<string, mixed> */
    private function describe(Throwable $e): array
    {
        $out = [
            'class' => $e::class,
            'message' => $e->getMessage(),
            'at' => $e->getFile().':'.$e->getLine(),
        ];

        if ($e instanceof QueryException) {
            $out['sql'] = $e->getSql();
            $out['bindings'] = array_map(
                fn ($b) => $b instanceof \DateTimeInterface ? $b->format('c') : $b,
                $e->getBindings(),
            );
        }

        $out['trace'] = array_map(
            fn (array $frame): string => ($frame['class'] ?? '').($frame['type'] ?? '').($frame['function'] ?? '')
                .(isset($frame['file']) ? ' @ '.$frame['file'].':'.($frame['line'] ?? '?') : ''),
            array_slice($e->getTrace(), 0, 6),
        );

        return $out;
    }
}
