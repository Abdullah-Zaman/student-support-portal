<?php

use App\Enums\CorrespondenceParty;
use App\Enums\CorrespondenceType;
use App\Livewire\Admin\Offices\Index;
use App\Models\CorrespondenceMessage;
use App\Models\Department;
use App\Models\Office;
use App\Models\OfficeContact;
use App\Models\User;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    createRoles();
});

/**
 * @return array{admin: User, office: Office, contact: OfficeContact}
 */
function deletableOffice(): array
{
    $department = Department::factory()->create();
    $office = Office::factory()->create(['department_id' => $department->id, 'name' => 'Accounts']);
    $contact = OfficeContact::factory()->create(['office_id' => $office->id, 'email' => 'ali@superior.edu.pk']);

    return ['admin' => createAdminOfficer($department), 'office' => $office, 'contact' => $contact];
}

function forwardTo(Office $office, OfficeContact $contact, bool $linked = true): void
{
    CorrespondenceMessage::factory()->create([
        'application_id' => createApplicationInDepartment($office->department, createStudentUser($office->department))->id,
        'type' => CorrespondenceType::Forward,
        'to_party' => CorrespondenceParty::Office,
        'office_contact_id' => $linked ? $contact->id : null,
        'to_email' => $contact->email,
        'to_office_name' => $office->name,
    ]);
}

test('an unused contact is deleted after confirmation and logged', function () {
    $s = deletableOffice();

    Livewire::actingAs($s['admin'])->test(Index::class)
        ->call('confirmDelete', 'contact', $s['contact']->id)
        ->call('applyDelete');

    expect(OfficeContact::query()->count())->toBe(0)
        ->and(Office::query()->count())->toBe(1)
        ->and(Activity::query()->where('description', 'contact deleted')->count())->toBe(1)
        ->and(Activity::query()->where('event', 'deleted')->count())->toBe(0);
});

test('an unused office is deleted together with its unused contacts', function () {
    $s = deletableOffice();
    OfficeContact::factory()->create(['office_id' => $s['office']->id]);

    Livewire::actingAs($s['admin'])->test(Index::class)
        ->call('confirmDelete', 'office', $s['office']->id)
        ->call('applyDelete');

    expect(Office::query()->count())->toBe(0)
        ->and(OfficeContact::query()->count())->toBe(0)
        ->and(Activity::query()->where('description', 'office deleted')->count())->toBe(1);
});

test('a used contact cannot be deleted, only deactivated', function (bool $linked) {
    $s = deletableOffice();
    forwardTo($s['office'], $s['contact'], $linked);

    Livewire::actingAs($s['admin'])->test(Index::class)
        ->assertSee('This was used in earlier forwards, so it can only be deactivated.')
        ->assertDontSee("confirmDelete('contact', {$s['contact']->id})", false)
        ->call('confirmDelete', 'contact', $s['contact']->id)
        ->assertHasErrors('delete');

    expect($s['contact']->fresh())->not->toBeNull();
})->with([true, false]);

test('an office is refused if any of its contacts was used', function () {
    $s = deletableOffice();
    $unused = OfficeContact::factory()->create(['office_id' => $s['office']->id]);
    forwardTo($s['office'], $s['contact']);

    Livewire::actingAs($s['admin'])->test(Index::class)
        ->call('confirmDelete', 'office', $s['office']->id)
        ->assertHasErrors('delete');

    expect($s['office']->fresh())->not->toBeNull()
        ->and($unused->fresh())->not->toBeNull();
});

test('an Admin Officer cannot delete another department office', function () {
    $s = deletableOffice();
    $other = createAdminOfficer(Department::factory()->create());

    Livewire::actingAs($other)->test(Index::class)
        ->call('confirmDelete', 'office', $s['office']->id)
        ->assertNotFound();

    expect($s['office']->fresh())->not->toBeNull();
});
