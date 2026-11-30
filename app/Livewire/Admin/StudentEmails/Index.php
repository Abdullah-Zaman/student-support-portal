<?php

namespace App\Livewire\Admin\StudentEmails;

use App\Enums\StudentEmailType;
use App\Models\Student;
use App\Models\StudentMailSender;
use App\Support\Gmail\GmailSender;
use App\Support\StudentEmailSettings;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * The Admin Officer's "Student emails" page for their own department: the
 * master switch, a switch per kind of email, students whose emails are
 * stopped, and the Gmail accounts the emails are sent from. Every action
 * is authorized through the manage-student-emails gate and checked
 * against the Admin Officer's own department. Bell notifications are
 * never affected by anything on this page.
 */
#[Title('Student emails')]
class Index extends Component
{
    public const MAX_DAILY_LIMIT = 2000;

    public bool $master_enabled = true;

    /** @var array<string, bool> */
    public array $type_enabled = [];

    public string $search = '';

    #[Locked]
    public ?int $remove_sender_id = null;

    public function mount(): void
    {
        $this->authorize('manage-student-emails');

        $departmentId = $this->departmentId();
        $this->master_enabled = StudentEmailSettings::masterEnabled($departmentId);

        foreach (StudentEmailType::cases() as $type) {
            $this->type_enabled[$type->value] = StudentEmailSettings::typeEnabled($departmentId, $type);
        }
    }

    public function updatedMasterEnabled(bool $value): void
    {
        $this->authorize('manage-student-emails');

        StudentEmailSettings::setMaster($this->departmentId(), $value);

        activity()->causedBy(Auth::user())->withProperties(['enabled' => $value])->log('student emails master switch changed');
        Flux::toast(variant: 'success', text: $value ? __('Student emails are on.') : __('Student emails are off. Students still get bell notifications.'));
    }

    public function updatedTypeEnabled(mixed $value, string $key): void
    {
        $this->authorize('manage-student-emails');

        $type = StudentEmailType::tryFrom($key);

        if ($type === null) {
            return;
        }

        StudentEmailSettings::setType($this->departmentId(), $type, (bool) $value);

        activity()->causedBy(Auth::user())->withProperties(['type' => $type->value, 'enabled' => (bool) $value])->log('student email type switch changed');
        Flux::toast(variant: 'success', text: __('Saved.'));
    }

    /**
     * @return Collection<int, StudentMailSender>
     */
    #[Computed]
    public function senders(): Collection
    {
        return StudentMailSender::query()
            ->where('department_id', $this->departmentId())
            ->orderBy('google_email')
            ->get();
    }

    /**
     * Students of this department matching the search by name or
     * registration number, whose emails are still on.
     *
     * @return Collection<int, Student>
     */
    #[Computed]
    public function searchResults(): Collection
    {
        $term = trim($this->search);

        if (mb_strlen($term) < 2) {
            return new Collection;
        }

        $like = '%'.addcslashes($term, '%_\\').'%';

        return Student::query()
            ->with('user:id,name,email,department_id')
            ->whereNull('emails_stopped_at')
            ->whereHas('user', fn ($users) => $users->where('department_id', $this->departmentId()))
            ->where(fn ($query) => $query
                ->whereRegistrationNoMatches($term)
                ->orWhereHas('user', fn ($users) => $users->where('name', 'like', $like)))
            ->orderBy('registration_no')
            ->limit(8)
            ->get();
    }

    /**
     * @return Collection<int, Student>
     */
    #[Computed]
    public function stoppedStudents(): Collection
    {
        return Student::query()
            ->with('user:id,name,email,department_id')
            ->whereNotNull('emails_stopped_at')
            ->whereHas('user', fn ($users) => $users->where('department_id', $this->departmentId()))
            ->orderBy('registration_no')
            ->get();
    }

    public function stopStudent(string $studentId): void
    {
        $student = $this->findStudent($studentId);

        $student->update(['emails_stopped_at' => now()]);

        $this->search = '';
        unset($this->searchResults, $this->stoppedStudents);
        Flux::toast(variant: 'success', text: __('Emails to :name are stopped.', ['name' => $student->user->name]));
    }

    public function resumeStudent(string $studentId): void
    {
        $student = $this->findStudent($studentId);

        $student->update(['emails_stopped_at' => null]);

        unset($this->searchResults, $this->stoppedStudents);
        Flux::toast(variant: 'success', text: __('Emails to :name are on again.', ['name' => $student->user->name]));
    }

    public function toggleSender(int $senderId): void
    {
        $sender = $this->findSender($senderId);

        $sender->update(['is_active' => ! $sender->is_active]);

        activity()->causedBy(Auth::user())->performedOn($sender)->withProperties(['is_active' => $sender->is_active])->log('student mail sender switched');
        unset($this->senders);
    }

    public function updateLimit(int $senderId, mixed $value): void
    {
        $sender = $this->findSender($senderId);

        $limit = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => self::MAX_DAILY_LIMIT]]);

        if ($limit === false) {
            Flux::toast(variant: 'danger', text: __('The daily limit must be a whole number from 1 to :max.', ['max' => self::MAX_DAILY_LIMIT]));
            unset($this->senders);

            return;
        }

        $sender->update(['daily_limit' => $limit]);

        activity()->causedBy(Auth::user())->performedOn($sender)->withProperties(['daily_limit' => $limit])->log('student mail sender limit changed');
        unset($this->senders);
        Flux::toast(variant: 'success', text: __('Daily limit saved.'));
    }

    public function confirmRemoveSender(int $senderId): void
    {
        $this->remove_sender_id = $this->findSender($senderId)->id;
        $this->modal('remove-sender')->show();
    }

    public function removeSender(GmailSender $gmail): void
    {
        $sender = $this->findSender((int) $this->remove_sender_id);

        $gmail->revoke($sender);
        $sender->delete();

        activity()->causedBy(Auth::user())->withProperties(['google_email' => $sender->google_email])->log('student mail sender removed');

        $this->remove_sender_id = null;
        unset($this->senders);
        $this->js("document.querySelector('dialog[data-modal=\"remove-sender\"]')?.close()");
        $this->dispatch('modal-close', name: 'remove-sender');
        Flux::toast(variant: 'success', text: __('Sender removed. Its access was revoked at Google.'));
    }

    public function render(): View
    {
        return view('livewire.admin.student-emails.index', [
            'types' => StudentEmailType::cases(),
        ]);
    }

    private function departmentId(): int
    {
        return (int) Auth::user()->department_id;
    }

    private function findSender(int $senderId): StudentMailSender
    {
        $this->authorize('manage-student-emails');

        return StudentMailSender::query()
            ->where('department_id', $this->departmentId())
            ->findOrFail($senderId);
    }

    private function findStudent(string $studentId): Student
    {
        $this->authorize('manage-student-emails');

        return Student::query()
            ->with('user')
            ->whereHas('user', fn ($users) => $users->where('department_id', $this->departmentId()))
            ->where('ulid', $studentId)->firstOrFail();
    }
}
