<?php

namespace Database\Seeders;

use App\Models\Department;
use App\Models\Office;
use App\Models\OfficeContact;
use Illuminate\Database\Seeder;
use RuntimeException;

/**
 * DEMO DATA — must be deleted before deployment.
 *
 * Fictional offices and contacts for demonstrating the forwarding feature.
 * The addresses are fake but on the real university domain, so the seeder
 * refuses to run in production or without MAIL_ALWAYS_TO set (the staff
 * mail redirect), which guarantees no mail ever reaches them directly.
 *
 * Not called from DatabaseSeeder or DemoSeeder — run explicitly with:
 *   php artisan db:seed --class=DemoOfficesSeeder
 *
 * Idempotent: an existing office (matched by name, case-insensitively)
 * keeps its name, flags and contacts and only gains the missing contacts.
 * Every contact it creates has "[demo]" at the end of its designation, so
 * they can be found and removed together.
 *
 * @phpstan-type OfficeDef array{names: array<int, string>, hod: bool, dean: bool, contacts: array<int, array{0: string, 1: string, 2: string}>}
 */
class DemoOfficesSeeder extends Seeder
{
    public const DEMO_MARKER = OfficeContact::DEMO_MARKER;

    public function run(): void
    {
        if (app()->environment('production')) {
            throw new RuntimeException('DemoOfficesSeeder creates fake demo data and must never run in production.');
        }

        if (blank(config('mail.always_to'))) {
            throw new RuntimeException('DemoOfficesSeeder refused to run: MAIL_ALWAYS_TO is not set. The demo addresses are fake but on the real university domain, so set MAIL_ALWAYS_TO first to make sure no mail is sent to them directly.');
        }

        $department = Department::query()->where('code', 'SE')->firstOrFail();

        foreach (self::offices() as $definition) {
            $office = $this->findOrCreateOffice($department, $definition);

            foreach ($definition['contacts'] as [$name, $designation, $email]) {
                OfficeContact::query()->firstOrCreate(
                    ['office_id' => $office->id, 'email' => $email],
                    [
                        'name' => $name,
                        'designation' => $designation.' '.self::DEMO_MARKER,
                        'is_active' => true,
                    ],
                );
            }
        }
    }

    /**
     * @param  OfficeDef  $definition
     */
    private function findOrCreateOffice(Department $department, array $definition): Office
    {
        $existing = Office::query()
            ->withoutGlobalScopes()
            ->where('department_id', $department->id)
            ->get()
            ->first(fn (Office $office): bool => in_array(
                mb_strtolower($office->name),
                array_map('mb_strtolower', $definition['names']),
                true,
            ));

        return $existing ?? Office::query()->create([
            'department_id' => $department->id,
            'name' => $definition['names'][0],
            'is_active' => true,
            'available_to_hod' => $definition['hod'],
            'available_to_dean' => $definition['dean'],
        ]);
    }

    /**
     * @return array<int, OfficeDef>
     */
    private static function offices(): array
    {
        return [
            [
                'names' => ['Human Resources', 'HR'],
                'hod' => true,
                'dean' => true,
                'contacts' => [
                    ['Nadia Farooq', 'HR Manager', 'nadia.farooq@superior.edu.pk'],
                    ['Imran Qureshi', 'Payroll and Benefits Officer', 'imran.qureshi@superior.edu.pk'],
                ],
            ],
            [
                'names' => ['Examination'],
                'hod' => true,
                'dean' => true,
                'contacts' => [
                    ['Tariq Mehmood', 'Controller of Examinations', 'tariq.mehmood@superior.edu.pk'],
                    ['Saima Rauf', 'Head of Examinations Main Campus', 'saima.rauf@superior.edu.pk'],
                ],
            ],
            [
                'names' => ['Student Affairs Office'],
                'hod' => true,
                'dean' => true,
                'contacts' => [
                    ['Kamran Siddiqui', 'Head of Student Affairs', 'kamran.siddiqui@superior.edu.pk'],
                ],
            ],
            [
                'names' => ['Superior International Office'],
                'hod' => false,
                'dean' => true,
                'contacts' => [
                    ['Rabia Hussain', 'Director International Office', 'rabia.hussain@superior.edu.pk'],
                ],
            ],
            [
                'names' => ["Registrar's Office"],
                'hod' => true,
                'dean' => true,
                'contacts' => [
                    ['Asad Mirza', 'Deputy Registrar Academics', 'asad.mirza@superior.edu.pk'],
                    ['Mehwish Anwar', 'Assistant Registrar Records', 'mehwish.anwar@superior.edu.pk'],
                ],
            ],
            [
                'names' => ['Finance & Accounts'],
                'hod' => true,
                'dean' => false,
                'contacts' => [
                    ['Zubair Chaudhry', 'Accounts Manager', 'zubair.chaudhry@superior.edu.pk'],
                ],
            ],
        ];
    }
}
