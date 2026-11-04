<?php

namespace App\Livewire\Student;

use App\Enums\OnboardingRequirement;
use App\Enums\VerificationStatus;
use App\Models\StudentVerification;
use App\Support\OnboardingRequirements;
use App\Support\Verification\CardVerifier;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * The one page a new student can use until the enabled requirements are
 * met: ID card check, profile photo (a child component) and class section.
 */
#[Title('Finish setting up')]
class Onboarding extends Component
{
    use WithFileUploads;

    public const CARD_MAX_KILOBYTES = 5120;

    private const MAX_UPLOADS_PER_HOUR = 10;

    public ?TemporaryUploadedFile $card = null;

    public string $section = '';

    public function mount(): void
    {
        $this->section = (string) Auth::user()->student->section;

        $this->redirectWhenDone();
    }

    public function uploadCard(CardVerifier $verifier): void
    {
        $student = Auth::user()->student;

        Gate::authorize('submitVerification', $student);

        if (! (StudentVerification::query()->where('student_id', $student->id)->first()?->acceptsUpload() ?? true)) {
            $this->addError('card', $this->isUnderReview() ? __('Your card could not be verified. Please contact your Admin Office.') : __('Your card cannot be uploaded again right now.'));

            return;
        }

        $throttleKey = 'id-card-upload:'.Auth::id();

        if (RateLimiter::tooManyAttempts($throttleKey, self::MAX_UPLOADS_PER_HOUR)) {
            $this->addError('card', __('Too many uploads. Try again in :minutes minutes.', [
                'minutes' => (int) ceil(RateLimiter::availableIn($throttleKey) / 60),
            ]));

            return;
        }

        RateLimiter::hit($throttleKey, 3600);

        $this->validate([
            'card' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.self::CARD_MAX_KILOBYTES, 'dimensions:max_width=6000,max_height=6000'],
        ], [
            'card.required' => __('Choose a photo of the front of your ID card.'),
            'card.image' => __('The card must be a JPG, PNG or WebP image.'),
            'card.mimes' => __('The card must be a JPG, PNG or WebP image.'),
            'card.max' => __('The card image must not be larger than 5 MB.'),
            'card.dimensions' => __('The card image must not be larger than 6000 x 6000 pixels.'),
        ]);

        $verifier->submit($student, $this->card);

        $this->reset('card');
        unset($this->verification);

        $this->redirectWhenDone();
    }

    public function saveSection(): void
    {
        $user = Auth::user();

        $validated = $this->validate([
            'section' => ['required', 'string', 'in:'.implode(',', OnboardingRequirements::sectionOptions($user))],
        ], [
            'section.required' => __('Choose your section.'),
            'section.in' => __('Choose a section from the published timetable.'),
        ]);

        $user->student->update(['section' => $validated['section']]);

        Flux::toast(variant: 'success', text: __('Section saved.'));

        $this->redirectWhenDone();
    }

    #[Computed]
    public function verification(): ?StudentVerification
    {
        return StudentVerification::query()->where('student_id', Auth::user()->student->id)->first();
    }

    /**
     * @return list<OnboardingRequirement>
     */
    #[Computed]
    public function pending(): array
    {
        return OnboardingRequirements::pendingFor(Auth::user());
    }

    /**
     * @return list<string>
     */
    #[Computed]
    public function sectionOptions(): array
    {
        return OnboardingRequirements::sectionOptions(Auth::user());
    }

    public function isRequired(OnboardingRequirement $requirement): bool
    {
        return OnboardingRequirements::isRequired($requirement);
    }

    public function isPending(OnboardingRequirement $requirement): bool
    {
        return in_array($requirement, $this->pending(), true);
    }

    public function isChecking(): bool
    {
        return $this->verification()?->status === VerificationStatus::Checking;
    }

    /**
     * Called by the page while a card is being checked, so the student
     * sees the result (or is sent on) as soon as the queued job is done.
     */
    public function refreshStatus(): void
    {
        unset($this->verification, $this->pending);

        $this->redirectWhenDone();
    }

    public function isUnderReview(): bool
    {
        return $this->verification()?->status === VerificationStatus::NeedsReview;
    }

    private function redirectWhenDone(): void
    {
        if (OnboardingRequirements::pendingFor(Auth::user()) === []) {
            $this->redirect(route('student.dashboard'), navigate: true);
        }
    }

    public function render(): View
    {
        return view('livewire.student.onboarding');
    }
}
