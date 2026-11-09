<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The back-and-forth on a support request between its reporter and the
     * Super Admin. read_at is when the other side saw the message.
     */
    public function up(): void
    {
        Schema::create('support_request_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('support_request_id')->constrained()->cascadeOnDelete();
            $table->foreignId('sender_id')->constrained('users')->restrictOnDelete();
            $table->text('body');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(['support_request_id', 'read_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('support_request_messages');
    }
};
