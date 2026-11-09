<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * @var list<string>
     */
    private array $tables = [
        'applications',
        'correspondence_conversations',
        'users',
        'students',
        'announcements',
        'application_attachments',
        'correspondence_attachments',
        'support_request_attachments',
        'support_requests',
        'system_alerts',
    ];

    public function up(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->char('ulid', 26)->nullable()->after('id');
            });

            DB::table($table)->whereNull('ulid')->orderBy('id')->chunkById(500, function ($rows) use ($table): void {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update([
                        'ulid' => Str::lower((string) Str::ulid()),
                    ]);
                }
            });

            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->char('ulid', 26)->nullable(false)->unique()->change();
            });
        }
    }

    public function down(): void
    {
        foreach ($this->tables as $table) {
            Schema::table($table, function (Blueprint $blueprint): void {
                $blueprint->dropUnique(['ulid']);
                $blueprint->dropColumn('ulid');
            });
        }
    }
};
