<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('system_alerts', function (Blueprint $table) {
            $table->foreignId('resolved_by')->nullable()->after('resolution')->constrained('users')->nullOnDelete();
            $table->unsignedInteger('reopened_count')->default(0)->after('resolved_by');
            $table->timestamp('reopened_at')->nullable()->after('reopened_count');
        });
    }

    public function down(): void
    {
        Schema::table('system_alerts', function (Blueprint $table) {
            $table->dropConstrainedForeignId('resolved_by');
            $table->dropColumn(['reopened_count', 'reopened_at']);
        });
    }
};
