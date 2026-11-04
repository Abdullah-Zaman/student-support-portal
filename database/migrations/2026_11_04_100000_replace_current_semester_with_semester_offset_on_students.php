<?php

use App\Support\StudentSemester;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * The semester is now worked out from the batch and today's date. A
     * stored value is kept as an offset from that automatic semester, so
     * existing students keep the semester they have today.
     */
    public function up(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->smallInteger('semester_offset')->default(0)->after('batch');
            $table->string('semester_override_reason', 255)->nullable()->after('semester_offset');
        });

        DB::table('students')->whereNotNull('current_semester')->orderBy('id')->each(function (object $student): void {
            $automatic = StudentSemester::automatic((string) $student->batch);

            if ($automatic === null) {
                return;
            }

            DB::table('students')->where('id', $student->id)->update([
                'semester_offset' => (int) $student->current_semester - $automatic,
            ]);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn('current_semester');
        });
    }

    public function down(): void
    {
        Schema::table('students', function (Blueprint $table) {
            $table->unsignedTinyInteger('current_semester')->nullable()->after('program_id');
        });

        DB::table('students')->where('is_alumni', false)->orderBy('id')->each(function (object $student): void {
            $automatic = StudentSemester::automatic((string) $student->batch) ?? 1;

            DB::table('students')->where('id', $student->id)->update([
                'current_semester' => max(1, min(StudentSemester::totalSemesters(), $automatic + (int) $student->semester_offset)),
            ]);
        });

        Schema::table('students', function (Blueprint $table) {
            $table->dropColumn(['semester_offset', 'semester_override_reason']);
        });
    }
};
