<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Stored notification links were built from integer ids. Rewrite them to
     * the ULID route keys so the links in existing bell entries keep working.
     */
    public function up(): void
    {
        DB::table('notifications')
            ->where('data', 'like', '%"url"%')
            ->orderBy('id')
            ->chunk(500, function ($notifications): void {
                foreach ($notifications as $notification) {
                    $data = json_decode($notification->data, true);

                    if (! is_array($data) || ! is_string($data['url'] ?? null)) {
                        continue;
                    }

                    $url = $this->rewrite($data['url']);

                    if ($url !== $data['url']) {
                        $data['url'] = $url;

                        DB::table('notifications')
                            ->where('id', $notification->id)
                            ->update(['data' => json_encode($data)]);
                    }
                }
            });
    }

    public function down(): void {}

    private function rewrite(string $url): string
    {
        $rules = [
            '~(/applications/)(\d+)~' => 'applications',
            '~(/students/)(\d+)~' => 'students',
            '~(/support-requests/)(\d+)~' => 'support_requests',
            '~(/contact-super-admin/)(\d+)~' => 'support_requests',
            '~([?&]conversation=)(\d+)~' => 'correspondence_conversations',
            '~([?&]open=)(\d+)~' => 'announcements',
        ];

        foreach ($rules as $pattern => $table) {
            $url = preg_replace_callback(
                $pattern,
                fn (array $match): string => $match[1].(DB::table($table)->where('id', $match[2])->value('ulid') ?? $match[2]),
                $url,
            ) ?? $url;
        }

        return $url;
    }
};
