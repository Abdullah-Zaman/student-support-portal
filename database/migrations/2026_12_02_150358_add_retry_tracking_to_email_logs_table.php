<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->char('job_uuid', 36)->nullable()->after('failure_reason');
            $table->unsignedSmallInteger('attempts')->default(1)->after('job_uuid');
            $table->index('job_uuid');
        });
    }

    public function down(): void
    {
        Schema::table('email_logs', function (Blueprint $table) {
            $table->dropIndex(['job_uuid']);
            $table->dropColumn(['job_uuid', 'attempts']);
        });
    }
};
