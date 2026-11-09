<?php

namespace App\Livewire\Correspondence;

use App\Enums\CorrespondenceParty;
use App\Enums\RoleName;
use App\Models\CorrespondenceConversation;
use App\Models\CorrespondenceMessage;
use App\Support\Correspondence\CorrespondenceInbox;
use Illuminate\Contracts\Pagination\LengthAwarePaginator as LengthAwarePaginatorContract;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

/**
 * The staff inbox for the Admin Officer, HOD and Dean: their own private
 * conversations (not applications), unread first, with Unread / Awaiting
 * my reply / Awaiting their reply filters. The Super Admin has none.
 */
#[Title('Inbox')]
class Inbox extends Component
{
    use WithPagination;

    public const FILTERS = ['unread', 'awaiting_me', 'awaiting_them'];

    #[Url]
    public string $filter = '';

    public function mount(): void
    {
        abort_if($this->party() === null, 403);
    }

    public function updatedFilter(): void
    {
        $this->resetPage();
    }

    /**
     * @return LengthAwarePaginatorContract<int, CorrespondenceConversation>
     */
    #[Computed]
    public function conversations(): LengthAwarePaginatorContract
    {
        $user = Auth::user();
        $party = $this->party();
        $stats = app(CorrespondenceInbox::class)->conversationStats($user, $party);

        if ($this->filter === 'unread') {
            $stats = $stats->where('unread_count', '>', 0);
        } elseif ($this->filter === 'awaiting_me' || $this->filter === 'awaiting_them') {
            $column = $this->filter === 'awaiting_me' ? 'to_party' : 'from_party';
            $matching = CorrespondenceMessage::query()
                ->whereIn('id', $stats->pluck('latest_message_id'))
                ->where($column, $party)
                ->pluck('id')
                ->flip();
            $stats = $stats->filter(fn (object $row): bool => $matching->has($row->latest_message_id));
        }

        $rows = $stats->all();
        usort($rows, fn (object $a, object $b): int => [$b->unread_count, $b->latest_message_id] <=> [$a->unread_count, $a->latest_message_id]);
        $stats = new Collection($rows);
        $page = Paginator::resolveCurrentPage();
        $pageStats = $stats->forPage($page, 15)->keyBy('conversation_id');

        $loaded = CorrespondenceConversation::query()
            ->whereKey($pageStats->keys())
            ->with(['application.student.user', 'latestMessage.sender'])
            ->get()
            ->keyBy('id');

        $items = new EloquentCollection($pageStats->map(function (object $row) use ($loaded): CorrespondenceConversation {
            $conversation = $loaded[$row->conversation_id];
            $conversation->setAttribute('unread_count', (int) $row->unread_count);
            $conversation->setAttribute('latest_message_id', (int) $row->latest_message_id);

            return $conversation;
        })->values()->all());

        $conversations = new LengthAwarePaginator($items, $stats->count(), 15, $page, ['path' => Paginator::resolveCurrentPath(), 'pageName' => 'page']);

        CorrespondenceConversation::withTitles($conversations->getCollection(), $user);

        return $conversations;
    }

    public function conversationUrl(CorrespondenceConversation $conversation): string
    {
        return route((string) $this->party()?->applicationRouteName(), $conversation->application).'?conversation='.$conversation->ulid.'#correspondence';
    }

    public function render(): View
    {
        return view('livewire.correspondence.inbox');
    }

    private function party(): ?CorrespondenceParty
    {
        $role = Auth::user()->staffRole();

        return $role === RoleName::SuperAdmin ? null : CorrespondenceParty::forRole($role);
    }
}
