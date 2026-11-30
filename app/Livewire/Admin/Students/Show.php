<?php

namespace App\Livewire\Admin\Students;

use App\Concerns\RegistrationValidationRules;
use App\Enums\OnboardingRequirement;
use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Livewire\Concerns\ReviewsStudentVerifications;
use App\Models\Application;
use App\Models\Program;
use App\Models\Student;
use App\Models\StudentVerification;
use App\Support\RegistrationNumber;
use App\Support\StudentSemester;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Student Profile')]
class Show extends Component
{
    use RegistrationValidationRules, ReviewsStudentVerifications;

    public Student $student;

    public string $name = '';

    public string $program_id = '';

    public string $registration_no = '';

    public string $batch = '';

    public ?int $semester = null;

    public string $semester_reason = '';

    public bool $onboarding_exempt = false;

    /**
     * @var list<string>
     */
    public array $onboarding_satisfied = [];

    public string $onboarding_reason = '';

    public function mount(Student $student): void
    {
        $this->authorize('view', $student);

        $this->student = $student->load(['user', 'program']);
        $this->name = $student->user->name;
        $this->program_id = (string) $student->program_id;
        $this->registration_no = $student->registration_no;
        $this->batch = $student->batch;
        $this->semester = $student->current_semester;
        $this->semester_reason = (string) $student->semester_override_reason;
        $this->onboarding_exempt = $student->onboarding_exempt;
        $this->onboarding_satisfied = $student->onboarding_satisfied ?? [];
        $this->onboarding_reason = (string) $student->onboarding_override_reason;
    }

    /**
     * Exempt the student from onboarding, or mark single requirements as
     * satisfied for them. A reason is required whenever something is
     * waived; the Student model writes the audit-log entry.
     */
    public function saveOnboardingOverride(): void
    {
        $this->authorize('overrideOnboarding', $this->student);
        abort_if($this->student->is_alumni, 403);

        $validated = $this->validate([
            'onboarding_exempt' => ['boolean'],
            'onboarding_satisfied' => ['array'],
            'onboarding_satisfied.*' => ['string', Rule::enum(OnboardingRequirement::class)],
            'onboarding_reason' => [
                Rule::requiredIf($this->onboarding_exempt || $this->onboarding_satisfied !== []),
                'nullable',
                'string',
                'max:255',
            ],
        ], [
            'onboarding_reason.required' => __('Enter the reason for this override.'),
        ]);

        $satisfied = array_values(array_unique($validated['onboarding_satisfied']));
        $waivesAnything = $validated['onboarding_exempt'] || $satisfied !== [];

        $this->student->update([
            'onboarding_exempt' => $validated['onboarding_exempt'],
            'onboarding_satisfied' => $satisfied === [] ? null : $satisfied,
            'onboarding_override_reason' => $waivesAnything ? trim((string) $validated['onboarding_reason']) : null,
        ]);

        Flux::toast(variant: 'success', text: __('Onboarding override saved.'));
    }

    #[Computed]
    public function isSuperAdmin(): bool
    {
        return Auth::user()->hasRole(RoleName::SuperAdmin->value);
    }

    /**
     * Every program of the student's department, inactive ones included,
     * since an existing student may belong to a since-deactivated program.
     *
     * @return Collection<int, Program>
     */
    #[Computed]
    public function programs(): Collection
    {
        return Program::query()
            ->where('department_id', $this->student->user->department_id)
            ->orderBy('name')
            ->get();
    }

    /**
     * @return Collection<int, Application>
     */
    #[Computed]
    public function applications(): Collection
    {
        return Application::query()
            ->where('student_id', $this->student->id)
            ->with('category')
            ->latest()
            ->get();
    }

    #[Computed]
    public function verification(): ?StudentVerification
    {
        return StudentVerification::query()->where('student_id', $this->student->id)->first();
    }

    protected function verificationReviewed(): void
    {
        unset($this->verification);
    }

    #[Computed]
    public function isSuspended(): bool
    {
        return $this->student->user->status === UserStatus::Suspended;
    }

    public function updateName(): void
    {
        $this->authorize('updateName', $this->student);

        $validated = $this->validate([
            'name' => $this->nameRules(),
        ])['name'];

        $this->student->user->update(['name' => $validated]);

        Flux::toast(variant: 'success', text: __('Name updated.'));
    }

    /**
     * Registration number, program and batch edit, for Super Admin and the
     * student's own department Admin Officer. The Student model writes the
     * audit-log entry. semester_at_submission on existing applications is a
     * snapshot and is never touched.
     */
    public function updateProfile(): void
    {
        $this->authorize('updateProfile', $this->student);

        $programs = $this->programs();
        $this->registration_no = strtoupper(trim($this->registration_no));
        $isAlumni = $this->student->is_alumni;
        $program = $programs->firstWhere('id', (int) $this->program_id);
        $registrationChanged = $this->registration_no !== $this->student->registration_no;

        $validated = $this->validate([
            'program_id' => ['required', 'integer', Rule::in($programs->modelKeys())],
            'registration_no' => match (true) {
                ! $registrationChanged => ['required', 'string'],
                $isAlumni => ['required', 'string', 'max:30', Rule::unique(Student::class, 'registration_no')->ignore($this->student->id)],
                default => $this->registrationNoRules($program?->code, $this->student->id),
            },
            'batch' => $isAlumni ? ['required', 'string', 'max:20'] : ['required', 'string', 'regex:/^[FS]\d{2}$/'],
        ], [
            'batch.regex' => __('Use a batch like F22 or S23.'),
            ...$this->registrationMessages(),
        ]);

        $parsed = RegistrationNumber::parse($validated['registration_no'], openProgramsOnly: false);

        if (! $isAlumni) {
            if (($parsed['program_code'] ?? null) !== $program?->code) {
                $this->addError('program_id', __("This doesn't match the student's registration number."));

                return;
            }

            if ($parsed['batch'] !== $validated['batch']) {
                $this->addError('batch', __('The batch must match the registration number (:batch).', ['batch' => $parsed['batch']]));

                return;
            }
        }

        $this->student->update([
            'registration_no' => $validated['registration_no'],
            'program_id' => $program->id,
            'batch' => $validated['batch'],
        ]);

        Flux::toast(variant: 'success', text: __('Student profile updated.'));
    }

    /**
     * Override this student's semester (a gap, freeze, repeat or
     * re-admission). It is stored as an offset from the automatic
     * semester, so the student still moves forward each term.
     */
    public function overrideSemester(): void
    {
        $this->authorize('overrideSemester', $this->student);
        abort_if($this->student->is_alumni, 403);

        $validated = $this->validate([
            'semester' => ['required', 'integer', 'between:1,'.StudentSemester::totalSemesters()],
            'semester_reason' => ['required', 'string', 'max:255'],
        ], [
            'semester_reason.required' => __('Enter the reason for the override.'),
        ]);

        $this->student->update([
            'semester_offset' => $validated['semester'] - (StudentSemester::automatic($this->student->batch) ?? 1),
            'semester_override_reason' => $validated['semester_reason'],
        ]);

        Flux::toast(variant: 'success', text: __('Semester override saved.'));
    }

    public function clearSemesterOverride(): void
    {
        $this->authorize('overrideSemester', $this->student);

        $this->student->update(['semester_offset' => 0, 'semester_override_reason' => null]);
        $this->semester = $this->student->current_semester;
        $this->semester_reason = '';

        Flux::toast(variant: 'success', text: __('Semester override removed.'));
    }

    public function suspend(): void
    {
        $this->authorize('suspend', $this->student);

        $this->student->user->update(['status' => UserStatus::Suspended]);

        Flux::toast(variant: 'success', text: __('Student suspended.'));
    }

    public function reactivate(): void
    {
        $this->authorize('reactivate', $this->student);

        $this->student->user->update(['status' => UserStatus::Active]);

        Flux::toast(variant: 'success', text: __('Student reactivated.'));
    }

    /**
     * Super Admin only: activate a student whose verification email cannot
     * be opened (e.g. an old mailbox that no longer exists).
     */
    public function markEmailVerified(): void
    {
        $this->authorize('markEmailVerified', $this->student);

        $user = $this->student->user;
        $user->forceFill(['email_verified_at' => now()]);

        if ($user->status === UserStatus::PendingVerification) {
            $user->status = UserStatus::Active;
        }

        $user->save();

        activity()
            ->causedBy(Auth::user())
            ->performedOn($user)
            ->withProperties(['registration_no' => $this->student->registration_no])
            ->log('student email marked verified');

        $this->js("document.querySelector('dialog[data-modal=\"confirm-mark-verified\"]')?.close()");
        $this->dispatch('modal-close', name: 'confirm-mark-verified');
        Flux::toast(variant: 'success', text: __('Email marked as verified. The student can now log in.'));
    }

    public function render(): View
    {
        return view('livewire.admin.students.show');
    }
}
