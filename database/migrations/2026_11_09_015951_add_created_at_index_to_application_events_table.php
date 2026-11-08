<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The staff dashboards list the latest five events, newest first.
     */
    public function up(): void
    {
        Schema::table('application_events', function (Blueprint $table) {
            $table->index('created_at', 'application_events_created_at_index');
        });
    }

    public function down(): void
    {
        Schema::table('application_events', function (Blueprint $table) {
            $table->dropIndex('application_events_created_at_index');
        });
    }
};
