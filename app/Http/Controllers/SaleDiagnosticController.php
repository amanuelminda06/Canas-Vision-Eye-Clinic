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
 * Replays the sale write — receipt claim, sale row, one line — but every step
 * runs in its own transaction that is ALWAYS rolled back, so one failure can
 * no longer poison the next step and the original exception is reported.
 * OWNER-only; harmless on a healthy database because nothing is committed.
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
            'transactionLevel' => DB::transactionLevel(),
            'tables' => [],
            'receiptCounter' => null,
            'maxReceiptNumber' => null,
            'steps' => [],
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
            $report['tables']['readError'] = $this->describe($e);
        }

        $tz = Settings::timezone();
        $now = ClinicTime::nowUtc();

        // 1. BEGIN + a trivial statement only: is a bare transaction healthy?
        $report['steps']['bareTransaction'] = $this->step(function (array &$c): void {
            $c['pdoInTransaction'] = DB::connection()->getPdo()->inTransaction();
            $c['select1'] = DB::selectOne('select 1 as ok')->ok;
        });

        // 2. The receipt claim, exactly as the sale path calls it.
        $report['steps']['claim'] = $this->step(function (array &$c) use ($now, $tz): void {
            $c['claim'] = Receipt::nextReceiptNumber($now, $tz);
            $c['select1_after'] = DB::selectOne('select 1 as ok')->ok;
            $c['counterRows'] = DB::table('receipt_counters')->get()->all();
        });

        // 3. The same upsert through raw PDO, to separate SQL from Laravel.
        $report['steps']['rawUpsert'] = $this->step(function (array &$c) use ($tz, $now): void {
            $year = Receipt::receiptYear($now, $tz);
            $c['exec'] = DB::connection()->getPdo()->exec(
                'INSERT INTO receipt_counters (year, last_number) VALUES ('.$year.', 1)
                 ON CONFLICT (year) DO UPDATE SET last_number = receipt_counters.last_number + 1',
            );
            $c['select1_after'] = DB::selectOne('select 1 as ok')->ok;
        });

        // 4. The full sale write, as SaleController::store performs it.
        $report['steps']['saleWrite'] = $this->step(function (array &$c) use ($now, $tz, $request): void {
            $c['receiptNumber'] = Receipt::nextReceiptNumber($now, $tz);
            $c['serviceId'] = DB::table('services')->orderBy('id')->value('id');

            $saleId = (string) Str::ulid();
            $c['saleId'] = $saleId;

            DB::table('sales')->insert([
                'id' => $saleId,
                'receipt_number' => $c['receiptNumber'],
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
            $c['saleInserted'] = true;

            if ($c['serviceId'] !== null) {
                DB::table('sale_lines')->insert([
                    'id' => (string) Str::ulid(),
                    'sale_id' => $saleId,
                    'service_id' => $c['serviceId'],
                    'service_name_snapshot' => 'diagnostic (rolled back)',
                    'qty' => 1,
                    'unit_price' => '0.00',
                    'line_total' => '0.00',
                ]);
                $c['lineInserted'] = true;
            }
        });

        $report['ok'] = ! in_array(false, array_map(fn (array $s): bool => $s['ok'], $report['steps']), true);

        return response()->json($report, 200, [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Runs $body inside a transaction that is always rolled back. Checks the
     * body recorded before the failure are kept.
     *
     * @param  callable(array<string, mixed>&):void  $body
     * @return array{ok: bool, checks: array<string, mixed>}
     */
    private function step(callable $body): array
    {
        $checks = [];

        try {
            DB::beginTransaction();

            try {
                $body($checks);
                $ok = true;
            } finally {
                $checks['transactionLevel'] = DB::transactionLevel();
                DB::rollBack();
            }
        } catch (Throwable $e) {
            $ok = false;
            $checks['error'] = $this->describe($e);
        }

        return ['ok' => $ok, 'checks' => $checks];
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
