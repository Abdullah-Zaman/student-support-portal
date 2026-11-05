<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * An imported Gmail email keeps every To address in to_emails (to_email
     * only holds the one that decided the conversation). Imported rows
     * already stored get it filled from Gmail: their mailbox threads are
     * marked for a full re-read, and the next sync fills to_emails and
     * makes the email readable to every portal staff member on it.
     */
    public function up(): void
    {
        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->json('to_emails')->nullable()->after('to_email');
        });

        $applicationIds = DB::table('correspondence_messages')
            ->where('is_imported', true)
            ->distinct()
            ->pluck('application_id');

        DB::table('correspondence_mailbox_threads')
            ->whereIn('application_id', $applicationIds)
            ->update(['history_id' => null]);
    }

    public function down(): void
    {
        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->dropColumn('to_emails');
        });
    }
};
