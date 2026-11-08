<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A stored, indexed number for the priority (low 1 to urgent 4), worked
     * out by the database itself so it can never drift from priority and
     * existing rows are filled when the column is added. The dashboards and
     * lists sort by it instead of a CASE expression.
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->unsignedTinyInteger('priority_rank')->storedAs(
                "CASE priority WHEN 'low' THEN 1 WHEN 'normal' THEN 2 WHEN 'high' THEN 3 WHEN 'urgent' THEN 4 ELSE 2 END",
            )->after('priority');

            $table->index(['department_id', 'priority_rank', 'updated_at'], 'applications_department_rank_updated_index');
        });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropIndex('applications_department_rank_updated_index');
            $table->dropColumn('priority_rank');
        });
    }
};
