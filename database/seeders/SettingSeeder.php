<?php

namespace Database\Seeders;

use App\Models\Setting;
use App\Support\ClosedApplications;
use App\Support\OnboardingRequirements;
use App\Support\StudentSemester;
use Illuminate\Database\Seeder;

class SettingSeeder extends Seeder
{
    public function run(): void
    {
        Setting::set('applications.subject_max_length', '100');
        Setting::set('applications.body_max_length', '500');
        Setting::set('student_reopen_days', '7');
        Setting::set(ClosedApplications::STAFF_DAYS_SETTING, (string) ClosedApplications::DEFAULT_STAFF_DAYS);
        Setting::set(ClosedApplications::STUDENT_DAYS_SETTING, (string) ClosedApplications::DEFAULT_STUDENT_DAYS);
        foreach (OnboardingRequirements::toggleKeys() as $key) {
            Setting::set($key, '1');
        }

        Setting::set(StudentSemester::FALL_START_SETTING, (string) StudentSemester::DEFAULT_FALL_START_MONTH);
        Setting::set(StudentSemester::SPRING_START_SETTING, (string) StudentSemester::DEFAULT_SPRING_START_MONTH);
    }
}
