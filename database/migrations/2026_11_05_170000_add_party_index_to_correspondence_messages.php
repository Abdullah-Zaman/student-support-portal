<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Lets the HOD and Dean "forwarded to me" lists find the applications
     * addressed to a party without scanning every message.
     */
    public function up(): void
    {
        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->index(['to_party', 'application_id'], 'cm_party_application_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->dropIndex('cm_party_application_index');
        });
    }
};
