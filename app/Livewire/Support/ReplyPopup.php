<?php

namespace App\Livewire\Support;

use App\Actions\Support\MarkSupportRepliesRead;
use App\Actions\Support\ReplyAsReporter;
use App\Actions\Support\UpdateSupportRequest;
use App\Livewire\Attributes\IgnoreRepeatedSubmit;
use App\Livewire\Concerns\HasSubmitToken;
use App\Models\SupportRequestMessage;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Component;

/**
 * Dashboard popup with the newest unread support reply for the signed-in
 * user (Super Admin or staff reporter), with "Mark as read" and an inline
 * reply box. Polls every 15 seconds while the tab is visible, and shows
 * replies that were still unread when the user comes back to the dashboard.
 */
class ReplyPopup extends Component
{
    use HasSubmitToken;

    public string $reply = '';

    #[Computed]
    public function unread(): ?SupportRequestMessage
    {
        return SupportRequestMessage::query()
            ->unreadFor(Auth::user())
            ->with(['supportRequest', 'sender'])
            ->latest('id')
            ->first();
    }

    #[Computed]
    public function unreadTotal(): int
    {
        return SupportRequestMessage::query()->unreadFor(Auth::user())->count();
    }

    public function markAsRead(MarkSupportRepliesRead $markRead): void
    {
        $message = $this->current();

        if ($message) {
            $markRead->handle(Auth::user(), $message->supportRequest);
        }

        $this->afterChange();
    }

    #[IgnoreRepeatedSubmit]
    public function sendReply(MarkSupportRepliesRead $markRead, ReplyAsReporter $replyAsReporter, UpdateSupportRequest $updateSupportRequest): void
    {
        $message = $this->current();
        abort_if($message === null, 404);

        $supportRequest = $message->supportRequest;
        $this->authorize('reply', $supportRequest);

        $validated = $this->validate(['reply' => ['required', 'string', 'max:2000']], [
            'reply.required' => __('Write a reply first.'),
        ]);

        $user = Auth::user();

        if ($user->id === $supportRequest->reporter_id) {
            $replyAsReporter->handle($supportRequest, $user, $validated['reply']);
        } else {
            $updateSupportRequest->reply($supportRequest, $user, $validated['reply']);
        }

        $markRead->handle($user, $supportRequest);
        $this->afterChange();

        Flux::toast(variant: 'success', text: __('Reply sent.'));
    }

    /**
     * The message shown in the popup, re-checked server side so a stale
     * or tampered id never marks someone else's request as read.
     */
    private function current(): ?SupportRequestMessage
    {
        return SupportRequestMessage::query()
            ->unreadFor(Auth::user())
            ->with('supportRequest')
            ->latest('id')
            ->first();
    }

    private function afterChange(): void
    {
        $this->reply = '';
        unset($this->unread, $this->unreadTotal);
        $this->dispatch('support-replies-updated');
        $this->dispatch('notifications-updated');
    }

    public function render(): View
    {
        return view('livewire.support.reply-popup');
    }
}
