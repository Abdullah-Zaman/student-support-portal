<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A forward to several recipients is one row per recipient (each with
     * its own recipient copy) that share a group id and go out as one
     * email.
     */
    public function up(): void
    {
        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->string('forward_group', 64)->nullable()->after('idempotency_key')->index();
        });
    }

    public function down(): void
    {
        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->dropIndex(['forward_group']);
            $table->dropColumn('forward_group');
        });
    }
};
