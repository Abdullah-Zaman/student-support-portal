<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Plain replies used to be stored as the resolution note. A resolution
     * note now exists only on resolved requests, so clear it everywhere else.
     */
    public function up(): void
    {
        DB::table('support_requests')
            ->where('status', '!=', 'resolved')
            ->whereNotNull('resolution_note')
            ->update(['resolution_note' => null]);
    }

    /**
     * The cleared notes were copies of replies that stay in the conversation.
     */
    public function down(): void
    {
        //
    }
};
