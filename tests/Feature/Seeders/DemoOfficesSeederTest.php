<?php

use App\Models\Department;
use App\Models\Office;
use App\Models\OfficeContact;
use Database\Seeders\DemoOfficesSeeder;

beforeEach(function () {
    seedAcademicStructure();
    config(['mail.always_to' => 'catch-all@example.test']);
});

it('creates no duplicates when run twice', function () {
    $this->seed(DemoOfficesSeeder::class);
    $this->seed(DemoOfficesSeeder::class);

    expect(Office::withoutGlobalScopes()->count())->toBe(6)
        ->and(OfficeContact::count())->toBe(9);
});

it('reuses existing offices case-insensitively and keeps their flags and contacts', function () {
    $department = Department::query()->where('code', 'SE')->firstOrFail();
    $hr = Office::factory()->create([
        'department_id' => $department->id,
        'name' => 'hr',
        'available_to_hod' => false,
        'available_to_dean' => false,
    ]);
    $ownContact = OfficeContact::factory()->create(['office_id' => $hr->id, 'designation' => 'Mine']);

    $this->seed(DemoOfficesSeeder::class);

    expect(Office::withoutGlobalScopes()->whereIn('name', ['hr', 'Human Resources'])->count())->toBe(1)
        ->and($hr->refresh()->name)->toBe('hr')
        ->and($hr->available_to_hod)->toBeFalse()
        ->and($hr->available_to_dean)->toBeFalse()
        ->and($ownContact->refresh()->designation)->toBe('Mine')
        ->and($hr->contacts()->count())->toBe(3);
});

it('sets the availability switches so they can be demonstrated', function () {
    $this->seed(DemoOfficesSeeder::class);

    $finance = Office::withoutGlobalScopes()->where('name', 'Finance & Accounts')->firstOrFail();
    $international = Office::withoutGlobalScopes()->where('name', 'Superior International Office')->firstOrFail();

    expect([$finance->available_to_hod, $finance->available_to_dean])->toBe([true, false])
        ->and([$international->available_to_hod, $international->available_to_dean])->toBe([false, true]);
});

it('refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    expect(fn () => (new DemoOfficesSeeder)->run())->toThrow(RuntimeException::class, 'production');
    expect(Office::withoutGlobalScopes()->count())->toBe(0);
});

it('refuses to run when MAIL_ALWAYS_TO is empty', function () {
    config(['mail.always_to' => '']);

    expect(fn () => $this->seed(DemoOfficesSeeder::class))->toThrow(RuntimeException::class, 'MAIL_ALWAYS_TO');
    expect(Office::withoutGlobalScopes()->count())->toBe(0);
});

it('marks every created contact as demo data on the university domain', function () {
    $this->seed(DemoOfficesSeeder::class);

    OfficeContact::all()->each(function (OfficeContact $contact) {
        expect($contact->designation)->toEndWith('[demo]')
            ->and($contact->email)->toEndWith('@superior.edu.pk')
            ->and($contact->is_active)->toBeTrue();
    });
});
