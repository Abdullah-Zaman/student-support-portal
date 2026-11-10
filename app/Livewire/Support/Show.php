<?php

namespace App\Livewire\Support;

use App\Actions\Support\MarkSupportRepliesRead;
use App\Actions\Support\ReplyAsReporter;
use App\Livewire\Attributes\IgnoreRepeatedSubmit;
use App\Livewire\Concerns\HasSubmitToken;
use App\Models\SupportRequest;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * One of the reporter's own support requests, read-only: what they wrote,
 * its status, the conversation with the Super Admin, and a reply box
 * until the request is resolved. Opening it marks the Super Admin's
 * replies as read.
 */
#[Title('Support request')]
class Show extends Component
{
    use HasSubmitToken;

    #[Locked]
    public SupportRequest $supportRequest;

    public string $reply = '';

    public function mount(SupportRequest $supportRequest, MarkSupportRepliesRead $markRead): void
    {
        $this->authorize('view', $supportRequest);

        $markRead->handle(Auth::user(), $supportRequest);

        $this->supportRequest = $supportRequest->load(['attachments', 'application', 'student.user', 'messages.sender']);
    }

    #[IgnoreRepeatedSubmit]
    public function sendReply(ReplyAsReporter $replyAsReporter): void
    {
        $this->authorize('reply', $this->supportRequest);

        $validated = $this->validate(['reply' => ['required', 'string', 'max:2000']], [
            'reply.required' => __('Write a reply first.'),
        ]);

        $replyAsReporter->handle($this->supportRequest, Auth::user(), $validated['reply']);

        $this->reply = '';
        $this->supportRequest->load('messages.sender');
        Flux::toast(variant: 'success', text: __('Reply sent. The Super Admin was told.'));
    }

    public function render(): View
    {
        $this->supportRequest->loadMissing(['attachments', 'application', 'student.user', 'messages.sender']);

        return view('livewire.support.show');
    }
}
