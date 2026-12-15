<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Sick leave recorded against a clinical visit, printed as the third patient
 * form (medical certificate). Reason is free text; the dates drive the leave
 * period and the day count on the printed sheet.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table): void {
            $table->date('sick_leave_from')->nullable()->after('notes');
            $table->date('sick_leave_to')->nullable()->after('sick_leave_from');
            $table->text('sick_leave_reason')->nullable()->after('sick_leave_to');
        });
    }

    public function down(): void
    {
        Schema::table('clinical_visits', function (Blueprint $table): void {
            $table->dropColumn(['sick_leave_from', 'sick_leave_to', 'sick_leave_reason']);
        });
    }
};
