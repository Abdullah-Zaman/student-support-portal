<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-user switch for the in-portal Gmail mailbox. Off by default;
     * only the Super Admin turns it on, and only for eligible roles.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('mailbox_enabled')->default(false)->after('is_test');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('mailbox_enabled');
        });
    }
};
