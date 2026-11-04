<?php

namespace Database\Seeders;

use App\Models\ApplicationCategory;
use App\Models\Department;
use Illuminate\Database\Seeder;

class ApplicationCategorySeeder extends Seeder
{
    public function run(): void
    {
        $department = Department::query()->where('code', 'SE')->firstOrFail();

        $categories = [
            'Fee Issue',
            'Attendance Issue',
            'Examination Issue',
            'Result/Grade Issue',
            'Registration Issue',
            'Academic Issue',
            'LMS/Portal Issue',
            'Scholarship/Financial Aid',
            'Timetable Issue',
            'Faculty/Teacher Related',
            'Student ID Card (old/new)',
            'IT Issues (student login/password)',
            'Course Enrollment (semester add/drop)',
            'Program Change/Migration',
            'Freeze/Unfreeze/Re-admission',
            'Profile Update/Name Correction',
            'Complaints',
            'General Query',
            'Other',
        ];

        foreach ($categories as $index => $name) {
            ApplicationCategory::query()->updateOrCreate(
                ['department_id' => $department->id, 'name' => $name],
                ['is_active' => true, 'sort_order' => $index],
            );
        }
    }
}
