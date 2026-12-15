<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sale_lines', function (Blueprint $table): void {
            $table->decimal('paid_amount', 12, 2)->default(0)->after('line_total');
        });

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE sale_lines DROP FOREIGN KEY sale_lines_service_id_foreign');
            DB::statement('ALTER TABLE sale_lines MODIFY service_id CHAR(26) NULL');
            DB::statement('ALTER TABLE sale_lines ADD CONSTRAINT sale_lines_service_id_foreign FOREIGN KEY (service_id) REFERENCES services(id)');
        } elseif ($driver === 'pgsql') {
            DB::statement('ALTER TABLE sale_lines ALTER COLUMN service_id DROP NOT NULL');
        } else {
            // SQLite: cannot easily alter; for tests, we recreate approach is messy.
            // As a pragmatic step for SQLite testing, we'll use raw SQL workaround.
            // Note: this may not be perfect for all SQLite versions.
            try {
                DB::statement('CREATE TABLE sale_lines_new (id CHAR(26) PRIMARY KEY NOT NULL, sale_id CHAR(26) NOT NULL, service_id CHAR(26) NULL, service_name_snapshot VARCHAR(255) NOT NULL, qty SMALLINT UNSIGNED NOT NULL, unit_price DECIMAL(12,2) NOT NULL, line_total DECIMAL(12,2) NOT NULL, paid_amount DECIMAL(12,2) NOT NULL DEFAULT 0, FOREIGN KEY(sale_id) REFERENCES sales(id), FOREIGN KEY(service_id) REFERENCES services(id))');
                DB::statement('INSERT INTO sale_lines_new (id, sale_id, service_id, service_name_snapshot, qty, unit_price, line_total, paid_amount) SELECT id, sale_id, service_id, service_name_snapshot, qty, unit_price, line_total, 0 FROM sale_lines');
                Schema::drop('sale_lines');
                DB::statement('ALTER TABLE sale_lines_new RENAME TO sale_lines');
                DB::statement('CREATE INDEX sale_lines_sale_id_index ON sale_lines (sale_id)');
                DB::statement('CREATE INDEX sale_lines_service_id_index ON sale_lines (service_id)');
            } catch (Throwable $e) {
                // Fallback: do nothing, tests may fail for custom lines
                throw $e;
            }
        }
    }

    public function down(): void
    {
        Schema::table('sale_lines', function (Blueprint $table): void {
            $table->dropColumn('paid_amount');
        });
        // Not fully reversing nullable change for simplicity
    }
};
