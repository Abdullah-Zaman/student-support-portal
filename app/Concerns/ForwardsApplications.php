<?php

namespace App\Concerns;

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\CorrespondenceEmailStatus;
use App\Enums\CorrespondenceParty;
use App\Enums\ForwardTarget;
use App\Models\CorrespondenceMessage;
use App\Models\Office;
use App\Models\OfficeContact;
use Flux\Flux;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;

/**
 * The forward form (one or several recipients at once), shared by the Admin Officer's and the HOD/Dean's
 * application views. Forwards land in the correspondence thread (the
 * correspondence.thread component on the same page). The using component
 * must have a public Application $application property.
 */
trait ForwardsApplications
{
    /**
     * The chosen recipients: 'hod', 'dean', 'admin_officer', 'registrar'
     * or 'contact:{office contact id}'. Every one is authorized again on
     * the server when forwarding.
     *
     * @var array<int, string>
     */
    public array $forward_recipients = [];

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

    /**
     * Each target this user may forward to, with the reason it is
     * unavailable right now (no active HOD/Dean, no Registrar email) or
     * null when it is available.
     *
     * @return array<string, string|null>
     */
    #[Computed]
    public function forwardOptions(): array
    {
        $user = Auth::user();
        $role = $user->staffRole();

        if ($role === null) {
            return [];
        }

        $forwardApplication = app(ForwardApplication::class);
        $options = [];

        foreach (ForwardTarget::allowedFrom($role) as $target) {
            if ($user->can('forward', [$this->application, $target])) {
                $options[$target->value] = $forwardApplication->unavailableReason($this->application, $target, $user);
            }
        }

        return $options;
    }

    /**
     * Active offices with their active contacts that this user may
     * forward to.
     *
     * @return Collection<int, Office>
     */
    #[Computed]
    public function forwardOffices(): Collection
    {
        return Office::query()
            ->selectableBy(Auth::user(), $this->application->department_id)
            ->whereHas('contacts', fn ($query) => $query->where('is_active', true))
            ->with(['contacts' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->orderBy('name')
            ->get();
    }

    public function forward(ForwardApplication $forwardApplication): void
    {
        $this->forward_recipients = collect($this->forward_recipients)->unique()->values()->all();

        $validated = $this->validate([
            'forward_recipients' => ['required', 'array', 'min:1', 'max:'.ForwardApplication::MAX_RECIPIENTS],
            'forward_recipients.*' => ['string', 'regex:/^(admin_officer|hod|dean|registrar|contact:\d+)$/'],
            'forward_note' => ['required', 'string', 'max:1000'],
        ], [
            'forward_recipients.required' => __('Choose at least one recipient.'),
            'forward_recipients.min' => __('Choose at least one recipient.'),
            'forward_recipients.max' => __('You can forward to at most :max recipients at once.', ['max' => ForwardApplication::MAX_RECIPIENTS]),
            'forward_recipients.*.regex' => __('Choose a valid recipient.'),
            'forward_note.required' => __('Add a note for the people you are forwarding to.'),
        ]);

        $recipients = array_values(array_map(function (string $recipient): array {
            if (str_starts_with($recipient, 'contact:')) {
                return ['target' => ForwardTarget::Office, 'contact' => OfficeContact::query()->find((int) substr($recipient, 8))];
            }

            return ['target' => ForwardTarget::from($recipient), 'contact' => null];
        }, $validated['forward_recipients']));

        foreach ($recipients as $recipient) {
            $this->authorize('forward', [$this->application, $recipient['target']]);
        }

        $forwards = $forwardApplication->handleMany($this->application, Auth::user(), $recipients, $validated['forward_note'], $this->forward_key);

        $this->reset('forward_recipients', 'forward_note');
        $this->forward_key = (string) Str::uuid();
        $this->application->refresh();
        unset($this->forwardOptions);
        $this->afterForwarding();
        $this->dispatch('correspondence-posted');

        $this->modal('confirm-forward')->close();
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
