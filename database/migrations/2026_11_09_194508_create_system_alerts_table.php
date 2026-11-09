<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('system_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('type', 40);
            $table->char('fingerprint', 40)->unique();
            $table->string('severity', 10);
            $table->string('summary');
            $table->unsignedInteger('occurrences')->default(1);
            $table->timestamp('first_seen_at');
            $table->timestamp('last_seen_at');
            $table->timestamp('last_emailed_at')->nullable();
            $table->timestamp('resolved_at')->nullable();
            $table->string('resolution', 10)->nullable();
            $table->timestamps();

            $table->index(['resolved_at', 'severity']);
            $table->index('last_seen_at');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('system_alerts');
    }
};
