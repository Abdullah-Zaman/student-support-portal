<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Imported Gmail replies were stored with the UTC wall clock instead of
     * the app timezone. Move their sent_at and created_at forward by the
     * timezone offset so they show and sort at the right time.
     */
    public function up(): void
    {
        $timezone = config('app.timezone');

        DB::table('correspondence_messages')
            ->where('is_imported', true)
            ->orderBy('id')
            ->each(function (object $row) use ($timezone): void {
                $values = [];

                foreach (['sent_at', 'created_at'] as $column) {
                    if ($row->{$column} !== null) {
                        $values[$column] = Carbon::parse($row->{$column}, 'UTC')->setTimezone($timezone)->format('Y-m-d H:i:s');
                    }
                }

                DB::table('correspondence_messages')->where('id', $row->id)->update($values);
            });
    }
};
