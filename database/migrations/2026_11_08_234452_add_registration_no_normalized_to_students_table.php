<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->string('registration_no_normalized', 40)->nullable()->after('registration_no')->index();
        });

        DB::table('students')->orderBy('id')->each(function (object $student): void {
            DB::table('students')->where('id', $student->id)->update([
                'registration_no_normalized' => strtolower((string) preg_replace('/[^A-Za-z0-9]/', '', $student->registration_no)),
            ]);
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('registration_no_normalized');
        });
    }
};
