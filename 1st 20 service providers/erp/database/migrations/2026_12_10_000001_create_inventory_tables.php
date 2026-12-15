<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('inventory_categories', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->ulid('parent_id')->nullable();
            $table->unsignedInteger('display_order')->default(0);
            $table->dateTimeTz('created_at')->nullable()->useCurrent();
            $table->dateTimeTz('updated_at')->nullable();

            $table->index('parent_id');
            $table->index('name');
            $table->foreign('parent_id')->references('id')->on('inventory_categories')->nullOnDelete();
        });

        Schema::create('inventory_brands', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->dateTimeTz('created_at')->nullable()->useCurrent();
            $table->dateTimeTz('updated_at')->nullable();

            $table->unique('name');
        });

        Schema::create('inventory_types', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->string('name');
            $table->dateTimeTz('created_at')->nullable()->useCurrent();
            $table->dateTimeTz('updated_at')->nullable();

            $table->unique('name');
        });

        Schema::create('inventory_items', function (Blueprint $table) {
            $table->ulid('id')->primary();
            $table->ulid('category_id');
            $table->string('name');
            $table->string('item_code', 64);
            $table->string('brand_name')->nullable();
            $table->string('type_name')->nullable();
            $table->decimal('price', 12, 2)->default(0);
            $table->unsignedInteger('quantity')->default(0);
            $table->string('status', 16)->default('IN_STOCK'); // IN_STOCK|DAMAGED|EXPIRED
            $table->text('status_reason')->nullable();
            $table->dateTimeTz('status_changed_at')->nullable();
            $table->string('created_by')->nullable();
            $table->dateTimeTz('created_at')->nullable()->useCurrent();
            $table->dateTimeTz('updated_at')->nullable();

            $table->unique('item_code');
            $table->index('category_id');
            $table->index('status');
            $table->index('name');
            $table->index('brand_name');
            $table->index('type_name');
            $table->foreign('category_id')->references('id')->on('inventory_categories');
        });

        Schema::table('sale_lines', function (Blueprint $table): void {
            $table->ulid('inventory_item_id')->nullable()->after('service_id');
            $table->string('inventory_brand_snapshot')->nullable()->after('inventory_item_id');
            $table->string('inventory_type_snapshot')->nullable()->after('inventory_brand_snapshot');
            $table->index('inventory_item_id');
        });

        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE sale_lines ADD CONSTRAINT sale_lines_inventory_item_id_foreign FOREIGN KEY (inventory_item_id) REFERENCES inventory_items(id)');
        } elseif ($driver !== 'sqlite') {
            // pgsql etc
            Schema::table('sale_lines', function (Blueprint $table): void {
                $table->foreign('inventory_item_id')->references('id')->on('inventory_items');
            });
        }
        // SQLite: skip FK alteration (SQLite doesn't support adding FK via ALTER);
        // the column exists which is enough for tests.

        // Seed default categories: Glasses (with Frame, Lens) and Equipment.
        $now = now();
        $glassesId = (string) Str::ulid();
        $frameId = (string) Str::ulid();
        $lensId = (string) Str::ulid();
        $equipmentId = (string) Str::ulid();

        DB::table('inventory_categories')->insert([
            ['id' => $glassesId, 'name' => 'Glasses', 'parent_id' => null, 'display_order' => 1, 'created_at' => $now, 'updated_at' => $now],
            ['id' => $frameId, 'name' => 'Frame', 'parent_id' => $glassesId, 'display_order' => 2, 'created_at' => $now, 'updated_at' => $now],
            ['id' => $lensId, 'name' => 'Lens', 'parent_id' => $glassesId, 'display_order' => 3, 'created_at' => $now, 'updated_at' => $now],
            ['id' => $equipmentId, 'name' => 'Equipment', 'parent_id' => null, 'display_order' => 4, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        $driver = Schema::getConnection()->getDriverName();
        if ($driver === 'mysql') {
            DB::statement('ALTER TABLE sale_lines DROP FOREIGN KEY sale_lines_inventory_item_id_foreign');
        } elseif ($driver !== 'sqlite') {
            Schema::table('sale_lines', function (Blueprint $table): void {
                $table->dropForeign(['inventory_item_id']);
            });
        }
        Schema::table('sale_lines', function (Blueprint $table): void {
            $table->dropIndex(['inventory_item_id']);
        });
        Schema::table('sale_lines', function (Blueprint $table): void {
            $table->dropColumn(['inventory_item_id', 'inventory_brand_snapshot', 'inventory_type_snapshot']);
        });

        Schema::dropIfExists('inventory_items');
        Schema::dropIfExists('inventory_types');
        Schema::dropIfExists('inventory_brands');
        Schema::dropIfExists('inventory_categories');
    }
};
