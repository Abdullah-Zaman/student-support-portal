<?php

namespace App\Livewire\SuperAdmin\Settings;

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\RoleName;
use App\Models\Setting;
use App\Support\ClosedApplications;
use App\Support\Insights;
use App\Support\OnboardingRequirements;
use App\Support\StudentReopen;
use App\Support\StudentSemester;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('System Settings')]
class Edit extends Component
{
    public int $subject_max_length;

    public int $body_max_length;

    public int $closed_visible_days_staff;

    public int $closed_visible_days_student;

    public int $student_reopen_days;

    public bool $onboarding_enabled = true;

    public bool $onboarding_require_id_card = true;

    public bool $onboarding_check_name = true;

    public bool $onboarding_check_registration_no = true;

    public bool $onboarding_require_photo = true;

    public bool $onboarding_require_section = true;

    public bool $insights_admin_officer = false;

    public bool $insights_hod = false;

    public bool $insights_dean = false;

    public int $fall_start_month;

    public int $spring_start_month;

    /**
     * Where forwards to the Registrar go (emailed in Phase D).
     */
    public string $registrar_email = '';

    /**
     * How the Registrar is greeted and named in the portal.
     */
    public string $registrar_name = '';

    public function mount(): void
    {
        $this->authorize('manage', Setting::class);

        $this->subject_max_length = (int) Setting::get('applications.subject_max_length', '100');
        $this->body_max_length = (int) Setting::get('applications.body_max_length', '500');
        $this->closed_visible_days_staff = ClosedApplications::staffDays();
        $this->closed_visible_days_student = ClosedApplications::studentDays();
        $this->student_reopen_days = StudentReopen::days();
        $this->onboarding_enabled = OnboardingRequirements::isEnabled(OnboardingRequirements::ENABLED_SETTING);
        $this->onboarding_require_id_card = OnboardingRequirements::isEnabled(OnboardingRequirements::REQUIRE_ID_CARD_SETTING);
        $this->onboarding_check_name = OnboardingRequirements::checksName();
        $this->onboarding_check_registration_no = OnboardingRequirements::checksRegistrationNo();
        $this->onboarding_require_photo = OnboardingRequirements::isEnabled(OnboardingRequirements::REQUIRE_PHOTO_SETTING);
        $this->onboarding_require_section = OnboardingRequirements::isEnabled(OnboardingRequirements::REQUIRE_SECTION_SETTING);
        $this->insights_admin_officer = Insights::isEnabledForRole(RoleName::AdminOfficer);
        $this->insights_hod = Insights::isEnabledForRole(RoleName::Hod);
        $this->insights_dean = Insights::isEnabledForRole(RoleName::Dean);
        $this->fall_start_month = StudentSemester::fallStartMonth();
        $this->spring_start_month = StudentSemester::springStartMonth();
        $this->registrar_email = (string) ForwardApplication::registrarEmail();
        $this->registrar_name = (string) ForwardApplication::registrarName();
    }

    public function save(): void
    {
        $this->authorize('manage', Setting::class);

        $validated = $this->validate([
            'subject_max_length' => ['required', 'integer', 'between:50,200'],
            'body_max_length' => ['required', 'integer', 'between:200,2000'],
            'closed_visible_days_staff' => ['required', 'integer', 'between:1,365'],
            'closed_visible_days_student' => ['required', 'integer', 'between:1,365'],
            'student_reopen_days' => ['required', 'integer', 'between:1,365'],
            'onboarding_enabled' => ['boolean'],
            'onboarding_require_id_card' => ['boolean'],
            'onboarding_check_name' => ['boolean'],
            'onboarding_check_registration_no' => ['boolean'],
            'onboarding_require_photo' => ['boolean'],
            'onboarding_require_section' => ['boolean'],
            'insights_admin_officer' => ['boolean'],
            'insights_hod' => ['boolean'],
            'insights_dean' => ['boolean'],
            'fall_start_month' => ['required', 'integer', 'between:1,12'],
            'spring_start_month' => ['required', 'integer', 'between:1,12', 'different:fall_start_month'],
            'registrar_email' => ['nullable', 'string', 'email', 'max:255'],
            'registrar_name' => [Rule::requiredIf(fn () => trim($this->registrar_email) !== ''), 'nullable', 'string', 'max:100'],
        ], [
            'registrar_name.required' => __('Enter the Registrar name. It is used in the greeting of forwarded emails.'),
        ]);

        Setting::set('applications.subject_max_length', (string) $validated['subject_max_length']);
        Setting::set('applications.body_max_length', (string) $validated['body_max_length']);
        Setting::set(ClosedApplications::STAFF_DAYS_SETTING, (string) $validated['closed_visible_days_staff']);
        Setting::set(ClosedApplications::STUDENT_DAYS_SETTING, (string) $validated['closed_visible_days_student']);
        Setting::set(StudentReopen::DAYS_SETTING, (string) $validated['student_reopen_days']);
        foreach ([
            OnboardingRequirements::ENABLED_SETTING => 'onboarding_enabled',
            OnboardingRequirements::REQUIRE_ID_CARD_SETTING => 'onboarding_require_id_card',
            OnboardingRequirements::CHECK_NAME_SETTING => 'onboarding_check_name',
            OnboardingRequirements::CHECK_REGISTRATION_NO_SETTING => 'onboarding_check_registration_no',
            OnboardingRequirements::REQUIRE_PHOTO_SETTING => 'onboarding_require_photo',
            OnboardingRequirements::REQUIRE_SECTION_SETTING => 'onboarding_require_section',
        ] as $settingKey => $property) {
            Setting::set($settingKey, $validated[$property] ? '1' : '0');
        }

        Insights::setEnabledForRole(RoleName::AdminOfficer, $validated['insights_admin_officer']);
        Insights::setEnabledForRole(RoleName::Hod, $validated['insights_hod']);
        Insights::setEnabledForRole(RoleName::Dean, $validated['insights_dean']);

        Setting::set(StudentSemester::FALL_START_SETTING, (string) $validated['fall_start_month']);
        Setting::set(StudentSemester::SPRING_START_SETTING, (string) $validated['spring_start_month']);
        Setting::set(ForwardApplication::REGISTRAR_EMAIL_SETTING, $validated['registrar_email'] ? strtolower($validated['registrar_email']) : null);
        Setting::set(ForwardApplication::REGISTRAR_NAME_SETTING, trim((string) $validated['registrar_name']) !== '' ? trim($validated['registrar_name']) : null);

        Flux::toast(variant: 'success', text: __('Settings saved.'));
    }

    public function render(): View
    {
        return view('livewire.super-admin.settings.edit');
    }
}
