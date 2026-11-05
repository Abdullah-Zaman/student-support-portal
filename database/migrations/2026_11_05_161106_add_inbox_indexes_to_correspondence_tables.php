<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Covering indexes for the staff inbox: a user's participant rows
     * walked by message id, and the latest forward per application and party.
     */
    public function up(): void
    {
        Schema::table('correspondence_message_participants', function (Blueprint $table) {
            $table->index(['user_id', 'correspondence_message_id'], 'cmp_user_message_index');
        });

        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->index(['application_id', 'to_party', 'type', 'created_at'], 'cm_application_party_type_created_index');
            $table->index(['conversation_id', 'to_party', 'seen_at', 'from_user_id'], 'cm_conversation_unread_index');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('correspondence_message_participants', function (Blueprint $table) {
            $table->dropIndex('cmp_user_message_index');
        });

        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->dropIndex('cm_application_party_type_created_index');
            $table->dropIndex('cm_conversation_unread_index');
        });
    }
};
