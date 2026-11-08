<?php

use App\Support\ApplicationStatsRollup;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Daily counters per department, program, batch and category, so the
     * Insights page adds up a few rows instead of scanning applications.
     * Filled from the real applications as soon as the table exists.
     */
    public function up(): void
    {
        Schema::create('application_daily_stats', function (Blueprint $table) {
            $table->date('date');
            $table->unsignedBigInteger('department_id');
            $table->unsignedBigInteger('program_id')->default(0);
            $table->string('batch', 20)->default('');
            $table->unsignedBigInteger('category_id');
            $table->integer('submitted')->default(0);
            $table->integer('resolved')->default(0);
            $table->integer('rejected')->default(0);
            $table->bigInteger('resolution_seconds')->default(0);

            $table->primary(['date', 'department_id', 'program_id', 'batch', 'category_id'], 'application_daily_stats_primary');
            $table->index(['department_id', 'date'], 'application_daily_stats_department_date_index');
        });

        ApplicationStatsRollup::rebuild();
    }

    public function down(): void
    {
        Schema::dropIfExists('application_daily_stats');
    }
};
