<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Per-student onboarding overrides: exempt a student altogether, or
     * mark single requirements as satisfied, always with a reason.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->boolean('onboarding_exempt')->default(false)->after('section');
            $table->json('onboarding_satisfied')->nullable()->after('onboarding_exempt');
            $table->string('onboarding_override_reason', 255)->nullable()->after('onboarding_satisfied');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['onboarding_exempt', 'onboarding_satisfied', 'onboarding_override_reason']);
        });
    }
};
