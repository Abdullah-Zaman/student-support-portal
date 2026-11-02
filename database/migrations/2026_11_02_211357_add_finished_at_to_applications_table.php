<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->timestamp('finished_at')->nullable()->index()->after('closed_at');
        });

        DB::table('applications')
            ->whereIn('status', ['closed', 'resolved', 'rejected'])
            ->orderBy('id')
            ->each(function (object $application) {
                $statusChangedAt = DB::table('application_events')
                    ->where('application_id', $application->id)
                    ->where('to_value', $application->status)
                    ->max('created_at');

                $finishedAt = match ($application->status) {
                    'closed' => $application->closed_at ?? $application->resolved_at,
                    'resolved' => $application->resolved_at,
                    default => null,
                } ?? $statusChangedAt ?? $application->updated_at;

                DB::table('applications')->where('id', $application->id)->update(['finished_at' => $finishedAt]);
            });
    }

    public function down(): void
    {
        Schema::table('applications', function (Blueprint $table) {
            $table->dropColumn('finished_at');
        });
    }
};
