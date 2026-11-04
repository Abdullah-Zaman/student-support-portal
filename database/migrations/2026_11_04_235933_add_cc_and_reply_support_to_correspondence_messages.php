<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * CC and per-message visibility. A message is readable only by the
     * portal staff listed in correspondence_message_participants (sender,
     * To, CC), no longer by everyone holding a conversation's party.
     * cc_recipients holds the CC picks ("dean", "contact:5") so a
     * Reply all can pre-fill them; reply_to_id threads a reply under the
     * message it answers.
     *
     * Existing portal messages keep who could read them before: their
     * sender, their recipient and, when the Admin Officer side was
     * involved, the department's Admin Officers.
     */
    public function up(): void
    {
        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->json('cc_recipients')->nullable();
            $table->foreignId('reply_to_id')->nullable()->constrained('correspondence_messages')->restrictOnDelete();
        });

        $adminOfficers = DB::table('users')
            ->join('model_has_roles', fn ($join) => $join->on('model_has_roles.model_id', '=', 'users.id')->where('model_has_roles.model_type', '=', 'App\\Models\\User'))
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', 'admin_officer')
            ->get(['users.id', 'users.department_id'])
            ->groupBy('department_id');

        DB::table('correspondence_messages')
            ->join('applications', 'applications.id', '=', 'correspondence_messages.application_id')
            ->where('correspondence_messages.is_imported', false)
            ->orderBy('correspondence_messages.id')
            ->select(['correspondence_messages.id', 'correspondence_messages.from_user_id', 'correspondence_messages.to_user_id', 'correspondence_messages.from_party', 'correspondence_messages.to_party', 'applications.department_id'])
            ->chunk(500, function ($messages) use ($adminOfficers) {
                $rows = [];

                foreach ($messages as $message) {
                    $userIds = [$message->from_user_id, $message->to_user_id];

                    if ($message->from_party === 'admin_officer' || $message->to_party === 'admin_officer') {
                        $userIds = [...$userIds, ...($adminOfficers->get($message->department_id)?->pluck('id')->all() ?? [])];
                    }

                    foreach (array_unique(array_filter($userIds)) as $userId) {
                        $rows[] = ['correspondence_message_id' => $message->id, 'user_id' => $userId, 'created_at' => now(), 'updated_at' => now()];
                    }
                }

                DB::table('correspondence_message_participants')->insertOrIgnore($rows);
            });
    }

    public function down(): void
    {
        Schema::table('correspondence_messages', function (Blueprint $table) {
            $table->dropConstrainedForeignId('reply_to_id');
            $table->dropColumn('cc_recipients');
        });
    }
};
