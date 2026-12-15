<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The visit refraction section records PD for distance and near. `pd_mm`
 * already holds the distance value, so only the near value is added.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table): void {
            $table->string('pd_near_mm', 32)->nullable()->after('pd_mm');
        });
    }

    public function down(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table): void {
            $table->dropColumn('pd_near_mm');
        });
    }
};
