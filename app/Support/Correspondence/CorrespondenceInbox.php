<?php

namespace App\Support\Correspondence;

use App\Enums\CorrespondenceParty;
use App\Models\CorrespondenceConversation;
use App\Models\CorrespondenceMessage;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Inbox queries for the Admin Officer, HOD and Dean over their own
 * private conversations. A message is unread until someone holding the
 * recipient's role opens its conversation (that also shows it as "Seen"
 * to the sender).
 */
class CorrespondenceInbox
{
    /**
     * @return Builder<CorrespondenceConversation>
     */
    public function conversations(User $staff): Builder
    {
        return CorrespondenceConversation::query()->visibleTo($staff);
    }

    /**
     * Messages to the staff member's party that they have not opened.
     *
     * @return Builder<CorrespondenceMessage>
     */
    public function unreadMessages(User $staff): Builder
    {
        $party = CorrespondenceParty::forRole($staff->staffRole());

        if ($party === null) {
            return CorrespondenceMessage::query()->whereRaw('1 = 0');
        }

        return self::constrainToUnread(CorrespondenceMessage::query()->visibleTo($staff), $party, $staff);
    }

    /**
     * Same result as unreadMessages()->count(), but walks the staff
     * member's own participant rows instead of every conversation.
     */
    public function unreadCount(User $staff): int
    {
        $party = CorrespondenceParty::forRole($staff->staffRole());

        if ($party === null) {
            return 0;
        }

        return $this->readableInScope($staff, $party)
            ->where('m.to_party', $party->value)
            ->whereNull('m.seen_at')
            ->where(fn ($query) => $query->whereNull('m.from_user_id')->orWhere('m.from_user_id', '!=', $staff->id))
            ->count();
    }

    /**
     * One row per conversation the staff member may read (within their
     * department or faculty): its latest readable message id and how many
     * readable messages are unread, in a single grouped pass over their own
     * participant rows.
     *
     * Each row has conversation_id, latest_message_id and unread_count.
     *
     * @return Collection<int, \stdClass>
     */
    public function conversationStats(User $staff, CorrespondenceParty $party): Collection
    {
        return $this->readableInScope($staff, $party)
            ->groupBy('m.conversation_id')
            ->selectRaw(
                'm.conversation_id, max(m.id) as latest_message_id, count(case when m.to_party = ? and m.seen_at is null and (m.from_user_id is null or m.from_user_id <> ?) then 1 end) as unread_count',
                [$party->value, $staff->id],
            )
            ->get();
    }

    /**
     * The staff member's readable messages (participant rows) on
     * conversations of applications in their department or faculty.
     */
    private function readableInScope(User $staff, CorrespondenceParty $party): QueryBuilder
    {
        $query = DB::table('correspondence_message_participants as p')
            ->join('correspondence_messages as m', 'm.id', '=', 'p.correspondence_message_id')
            ->join('correspondence_conversations as c', 'c.id', '=', 'm.conversation_id')
            ->join('applications as a', 'a.id', '=', 'c.application_id')
            ->where('p.user_id', $staff->id);

        if ($party === CorrespondenceParty::Dean) {
            return $query->whereIn('a.department_id', DB::table('departments')->select('id')->where('faculty_id', $staff->faculty_id));
        }

        return $query->where('a.department_id', $staff->department_id);
    }

    /**
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function constrainToUnread(Builder $query, CorrespondenceParty $party, User $staff): Builder
    {
        return CorrespondenceMessage::constrainToReadable($query, $staff)
            ->where('to_party', $party)
            ->whereNull('seen_at')
            ->where(fn (Builder $query) => $query->whereNull('from_user_id')->orWhere('from_user_id', '!=', $staff->id));
    }

    /**
     * Adds "the latest message the staff member may read" as latest_message_id.
     *
     * @param  Builder<CorrespondenceConversation>  $query
     * @return Builder<CorrespondenceConversation>
     */
    public static function withLatestReadableMessageId(Builder $query, User $staff): Builder
    {
        return $query->withMax(
            ['messages as latest_message_id' => fn (Builder $messages) => CorrespondenceMessage::constrainToReadable($messages, $staff)],
            'id',
        );
    }
}
