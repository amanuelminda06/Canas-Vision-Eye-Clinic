<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Infants are registered by month, not year.
 *
 * `age` stays the number of whole years (0 for a child under one). When a
 * registrar picks "Months" on the patient form, `age` is stored as 0 and this
 * column carries the month (0–11), so a six-month-old reads "6 months"
 * everywhere instead of losing the detail as a bare zero.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->unsignedTinyInteger('age_months')->nullable()->after('age');
        });
    }

    public function down(): void
    {
        Schema::table('patients', function (Blueprint $table) {
            $table->dropColumn('age_months');
        });
    }
};
