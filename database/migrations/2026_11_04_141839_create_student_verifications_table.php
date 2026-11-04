<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * One row per student. Only the name and registration number read
     * from the card are kept, never the full OCR text.
     */
    public function up(): void
    {
        Schema::create('student_verifications', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->unique()->constrained()->restrictOnDelete();
            $table->string('card_path')->nullable();
            $table->string('status', 20)->default('pending')->index();
            $table->string('extracted_name')->nullable();
            $table->string('extracted_registration_no', 40)->nullable();
            $table->boolean('name_matched')->nullable();
            $table->boolean('roll_matched')->nullable();
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->string('rejection_reason', 500)->nullable();
            $table->string('review_note', 500)->nullable();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('method', 30)->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('student_verifications');
    }
};
