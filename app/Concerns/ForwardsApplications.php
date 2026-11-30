<?php

namespace App\Concerns;

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\CorrespondenceEmailStatus;
use App\Enums\CorrespondenceParty;
use App\Models\CorrespondenceMessage;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;

/**
 * The forward form (one or several recipients at once), shared by the Admin Officer's and the HOD/Dean's
 * application views. Forwards land in the correspondence thread (the
 * correspondence.thread component on the same page). The using component
 * must have a public Application $application property.
 */
trait ForwardsApplications
{
    use ProvidesRecipientChoices;

    /**
     * The chosen recipients: 'hod', 'dean', 'admin_officer', 'registrar'
     * or 'contact:{office contact id}'. Every one is authorized again on
     * the server when forwarding.
     *
     * @var array<int, string>
     */
    public array $forward_recipients = [];

    /**
     * The people copied (Cc), in the same form as forward_recipients.
     * To and Cc together hold at most ForwardApplication::MAX_RECIPIENTS.
     *
     * @var array<int, string>
     */
    public array $forward_cc = [];

    public string $forward_note = '';

    /**
     * Idempotency key of the forward being written, so a double click
     * forwards (and emails) only once.
     */
    #[Locked]
    public string $forward_key = '';

    public function mountForwardsApplications(): void
    {
        $this->forward_key = (string) Str::uuid();
    }

    public function forward(ForwardApplication $forwardApplication): void
    {
        $this->forward_recipients = collect($this->forward_recipients)->unique()->values()->all();
        $this->forward_cc = collect($this->forward_cc)->unique()->reject(fn ($value) => in_array($value, $this->forward_recipients, true))->values()->all();

        $validated = $this->validate([
            'forward_recipients' => ['required', 'array', 'min:1', 'max:'.ForwardApplication::MAX_RECIPIENTS],
            'forward_recipients.*' => ['string', 'regex:/^(admin_officer|hod|dean|registrar|contact:\d+)$/'],
            'forward_cc' => ['array', 'max:'.ForwardApplication::MAX_RECIPIENTS],
            'forward_cc.*' => ['string', 'regex:/^(admin_officer|hod|dean|registrar|contact:\d+)$/'],
            'forward_note' => ['nullable', 'string', 'max:1000'],
        ], [
            'forward_recipients.required' => __('Choose at least one recipient.'),
            'forward_recipients.min' => __('Choose at least one recipient.'),
            'forward_recipients.max' => __('You can forward to at most :max recipients at once.', ['max' => ForwardApplication::MAX_RECIPIENTS]),
            'forward_recipients.*.regex' => __('Choose a valid recipient.'),
            'forward_cc.*.regex' => __('Choose a valid recipient.'),
        ]);

        if (count($validated['forward_recipients']) + count($validated['forward_cc'] ?? []) > ForwardApplication::MAX_RECIPIENTS) {
            $this->addError('forward_recipients', __('You can forward to at most :max recipients at once.', ['max' => ForwardApplication::MAX_RECIPIENTS]));

            return;
        }

        $recipients = ForwardApplication::recipientsFromTokens($validated['forward_recipients']);
        $cc = ForwardApplication::recipientsFromTokens($validated['forward_cc'] ?? []);

        foreach ([...$recipients, ...$cc] as $recipient) {
            $this->authorize('forward', [$this->application, $recipient['target']]);
        }

        $forwards = $forwardApplication->handleMany($this->application, Auth::user(), $recipients, $validated['forward_note'] ?? null, $this->forward_key, $cc);

        $this->reset('forward_recipients', 'forward_cc', 'forward_note');
        $this->forward_key = (string) Str::uuid();
        $this->application->refresh();
        unset($this->forwardOptions);
        $this->afterForwarding();
        $this->dispatch('correspondence-posted');

        $this->js("document.querySelector('dialog[data-modal=\"confirm-forward\"]')?.close()");
        $this->dispatch('modal-close', name: 'confirm-forward');
        $destination = $forwards
            ->map(fn (CorrespondenceMessage $forward) => $forward->to_party === CorrespondenceParty::Office
                ? $forward->recipientName()
                : __('the :target', ['target' => $forward->to_party->label()]))
            ->join(', ');

        Flux::toast(variant: 'success', text: $forwards->first()->email_status === CorrespondenceEmailStatus::AwaitingGmail
            ? __('Application forwarded to :destination. It will be emailed once you connect your Gmail.', ['destination' => $destination])
            : __('Application forwarded to :destination.', ['destination' => $destination]));
    }

    /**
     * Refresh anything else on the page that a forward changes.
     */
    protected function afterForwarding(): void {}
}
