<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('student_mail_senders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('department_id')->constrained()->cascadeOnDelete();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('google_email')->unique();
            $table->text('access_token')->nullable();
            $table->text('refresh_token');
            $table->timestamp('token_expires_at')->nullable();
            $table->string('scopes', 1000)->nullable();
            $table->boolean('needs_reconnect')->default(false);
            $table->boolean('is_active')->default(true);
            $table->unsignedInteger('daily_limit')->default(400);
            $table->unsignedInteger('sent_today')->default(0);
            $table->date('sent_on')->nullable();
            $table->timestamp('connected_at');
            $table->timestamps();

            $table->index(['department_id', 'is_active']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_mail_senders');
    }
};
