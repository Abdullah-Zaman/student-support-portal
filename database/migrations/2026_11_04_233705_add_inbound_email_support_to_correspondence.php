<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Replies that arrive by email are imported into the correspondence
     * thread. An imported message is readable only by the portal staff in
     * correspondence_message_participants (sender, To or CC). The mailbox
     * threads table remembers which Gmail threads each staff member's
     * mailbox is checked for.
     */
    public function up(): void
    {
        Schema::table('google_accounts', function (Blueprint $table) {
            $table->timestamp('inbox_synced_at')->nullable();
        });

        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->boolean('is_imported')->default(false);
            $table->string('subject', 255)->nullable();
            $table->json('cc_emails')->nullable();
            $table->timestamp('sent_at')->nullable();
        });

        Schema::table('correspondence_attachments', function (Blueprint $table) {
            $table->string('file_path', 255)->nullable()->change();
            $table->string('gmail_part_id', 50)->nullable();
        });

        Schema::create('correspondence_message_participants', function (Blueprint $table) {
            $table->id();
            $table->foreignId('correspondence_message_id')->constrained('correspondence_messages', indexName: 'cmp_message_foreign')->restrictOnDelete();
            $table->foreignId('user_id')->constrained(indexName: 'cmp_user_foreign')->restrictOnDelete();
            $table->string('gmail_message_id', 100)->nullable();
            $table->timestamps();

            $table->unique(['correspondence_message_id', 'user_id'], 'message_participant_unique');
            $table->index('user_id');
        });

        Schema::create('correspondence_mailbox_threads', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->restrictOnDelete();
            $table->foreignId('application_id')->constrained()->restrictOnDelete();
            $table->string('gmail_thread_id', 100);
            $table->string('history_id', 50)->nullable();
            $table->timestamps();

            $table->unique(['user_id', 'gmail_thread_id']);
            $table->index('application_id');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('correspondence_mailbox_threads');
        Schema::dropIfExists('correspondence_message_participants');

        Schema::table('correspondence_attachments', function (Blueprint $table) {
            $table->dropColumn('gmail_part_id');
        });

        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->dropColumn(['is_imported', 'subject', 'cc_emails', 'sent_at']);
        });

        Schema::table('google_accounts', function (Blueprint $table) {
            $table->dropColumn('inbox_synced_at');
        });
    }
};
