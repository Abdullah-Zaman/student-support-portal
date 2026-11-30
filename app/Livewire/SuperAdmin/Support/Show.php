<?php

namespace App\Livewire\SuperAdmin\Support;

use App\Actions\Support\MarkSupportRepliesRead;
use App\Actions\Support\UpdateSupportRequest;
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
 * One support request for the Super Admin: the message, attachments,
 * reporter and related application or student, with actions to set it in
 * progress, reply in the conversation, or resolve it with an optional
 * resolution note entered in its own dialog.
 */
#[Title('Support request')]
class Show extends Component
{
    use HasSubmitToken;

    #[Locked]
    public SupportRequest $supportRequest;

    public string $reply = '';

    public string $resolutionNote = '';

    public function mount(SupportRequest $supportRequest, MarkSupportRepliesRead $markRead): void
    {
        $this->authorize('manage', SupportRequest::class);
        $this->authorize('view', $supportRequest);

        $markRead->handle(Auth::user(), $supportRequest);

        $this->supportRequest = $supportRequest->load(['reporter', 'attachments', 'application', 'student.user', 'resolver', 'messages.sender']);
    }

    #[IgnoreRepeatedSubmit]
    public function markInProgress(UpdateSupportRequest $updateSupportRequest): void
    {
        $this->authorize('update', $this->supportRequest);

        $updateSupportRequest->markInProgress($this->supportRequest, Auth::user());

        Flux::toast(variant: 'success', text: __('Marked as in progress. The reporter was told.'));
    }

    #[IgnoreRepeatedSubmit]
    public function sendReply(UpdateSupportRequest $updateSupportRequest): void
    {
        $this->authorize('update', $this->supportRequest);

        $validated = $this->validate(['reply' => ['required', 'string', 'max:2000']], [
            'reply.required' => __('Write a reply for the reporter.'),
        ]);

        $updateSupportRequest->reply($this->supportRequest, Auth::user(), $validated['reply']);
        $this->reply = '';
        $this->supportRequest->load('messages.sender');

        Flux::toast(variant: 'success', text: __('Reply saved. The reporter was told.'));
    }

    #[IgnoreRepeatedSubmit]
    public function resolve(UpdateSupportRequest $updateSupportRequest): void
    {
        $this->authorize('update', $this->supportRequest);

        $validated = $this->validate(['resolutionNote' => ['nullable', 'string', 'max:2000']]);

        $updateSupportRequest->resolve($this->supportRequest, Auth::user(), $validated['resolutionNote']);

        $this->resolutionNote = '';
        $this->js("document.querySelector('dialog[data-modal=\"confirm-resolve\"]')?.close()");
        $this->dispatch('modal-close', name: 'confirm-resolve');
        Flux::toast(variant: 'success', text: __('Request resolved. The reporter was told.'));
    }

    public function render(): View
    {
        $this->supportRequest->loadMissing(['reporter', 'attachments', 'application', 'student.user', 'resolver', 'messages.sender']);

        return view('livewire.super-admin.support.show');
    }
}
