<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Moves application numbers from SC-{YEAR}-{id} to
     * {DEPARTMENT_CODE}-{YEAR}-{sequence}, numbering existing applications in
     * submission order per department per year and syncing the counters.
     */
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->string('application_no', 40)->nullable()->change();
        });

        $codes = DB::table('departments')->pluck('code', 'id');
        $sequences = [];

        DB::table('applications')->orderBy('created_at')->orderBy('id')->get(['id', 'department_id', 'created_at'])
            ->each(function ($application) use ($codes, &$sequences) {
                $code = strtoupper(trim((string) ($codes[$application->department_id] ?? '')));

                if ($code === '') {
                    throw new RuntimeException("Department {$application->department_id} has no code; cannot renumber applications.");
                }

                $year = (int) substr((string) $application->created_at, 0, 4);
                $number = $sequences[$application->department_id][$year] = ($sequences[$application->department_id][$year] ?? 0) + 1;

                DB::table('applications')->where('id', $application->id)
                    ->update(['application_no' => sprintf('%s-%d-%06d', $code, $year, $number)]);
            });

        foreach ($sequences as $departmentId => $years) {
            foreach ($years as $year => $lastNumber) {
                DB::table('application_counters')->updateOrInsert(
                    ['department_id' => $departmentId, 'year' => $year],
                    ['last_number' => $lastNumber, 'created_at' => now(), 'updated_at' => now()],
                );
            }
        }
    }

    public function down(): void
    {
        //
    }
};
