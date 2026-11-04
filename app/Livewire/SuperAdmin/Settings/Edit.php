<?php

namespace App\Livewire\SuperAdmin\Settings;

use App\Actions\Forwarding\ForwardApplication;
use App\Models\Setting;
use App\Support\ClosedApplications;
use App\Support\StudentReopen;
use App\Support\StudentSemester;
use Flux\Flux;
use Illuminate\Contracts\View\View;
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

    public int $fall_start_month;

    public int $spring_start_month;

    /**
     * Where forwards to the Registrar go (emailed in Phase D).
     */
    public string $registrar_email = '';

    public function mount(): void
    {
        $this->authorize('manage', Setting::class);

        $this->subject_max_length = (int) Setting::get('applications.subject_max_length', '100');
        $this->body_max_length = (int) Setting::get('applications.body_max_length', '500');
        $this->closed_visible_days_staff = ClosedApplications::staffDays();
        $this->closed_visible_days_student = ClosedApplications::studentDays();
        $this->student_reopen_days = StudentReopen::days();
        $this->fall_start_month = StudentSemester::fallStartMonth();
        $this->spring_start_month = StudentSemester::springStartMonth();
        $this->registrar_email = (string) ForwardApplication::registrarEmail();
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
            'fall_start_month' => ['required', 'integer', 'between:1,12'],
            'spring_start_month' => ['required', 'integer', 'between:1,12', 'different:fall_start_month'],
            'registrar_email' => ['nullable', 'string', 'email', 'max:255'],
        ]);

        Setting::set('applications.subject_max_length', (string) $validated['subject_max_length']);
        Setting::set('applications.body_max_length', (string) $validated['body_max_length']);
        Setting::set(ClosedApplications::STAFF_DAYS_SETTING, (string) $validated['closed_visible_days_staff']);
        Setting::set(ClosedApplications::STUDENT_DAYS_SETTING, (string) $validated['closed_visible_days_student']);
        Setting::set(StudentReopen::DAYS_SETTING, (string) $validated['student_reopen_days']);
        Setting::set(StudentSemester::FALL_START_SETTING, (string) $validated['fall_start_month']);
        Setting::set(StudentSemester::SPRING_START_SETTING, (string) $validated['spring_start_month']);
        Setting::set(ForwardApplication::REGISTRAR_EMAIL_SETTING, $validated['registrar_email'] ? strtolower($validated['registrar_email']) : null);

        Flux::toast(variant: 'success', text: __('Settings saved.'));
    }

    public function render(): View
    {
        return view('livewire.super-admin.settings.edit');
    }
}
