<?php

use App\Actions\Forwarding\ForwardApplication;
use App\Livewire\Admin\RegistrarSettings;
use App\Livewire\SuperAdmin\Reviewers\Index;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\GoogleAccount;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

test('a super admin creates an HOD for a department', function () {
    $department = Department::factory()->create();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startCreate')
        ->set('role', 'hod')
        ->set('name', 'Dr. Hamza')
        ->set('email', 'hod.it@superior.edu.pk')
        ->set('department_id', (string) $department->id)
        ->call('save')
        ->assertHasNoErrors();

    $hod = User::query()->where('email', 'hod.it@superior.edu.pk')->sole();
    expect($hod->hasRole('hod'))->toBeTrue()
        ->and($hod->department_id)->toBe($department->id)
        ->and($hod->faculty_id)->toBeNull();
});

test('a super admin creates a Dean for a faculty', function () {
    $faculty = Faculty::factory()->create();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startCreate')
        ->set('role', 'dean')
        ->set('name', 'Dr. Dean')
        ->set('email', 'dean.foc@superior.edu.pk')
        ->set('faculty_id', (string) $faculty->id)
        ->call('save')
        ->assertHasNoErrors();

    $dean = User::query()->where('email', 'dean.foc@superior.edu.pk')->sole();
    expect($dean->hasRole('dean'))->toBeTrue()
        ->and($dean->faculty_id)->toBe($faculty->id)
        ->and($dean->department_id)->toBeNull();
});

test('a department cannot get a second active HOD', function () {
    $department = Department::factory()->create();
    createHod($department);

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startCreate')
        ->set('role', 'hod')
        ->set('name', 'Second HOD')
        ->set('email', 'second.hod@superior.edu.pk')
        ->set('department_id', (string) $department->id)
        ->call('save')
        ->assertHasErrors(['department_id']);
});

test('a suspended HOD cannot be reactivated while another HOD is active', function () {
    $department = Department::factory()->create();
    $oldHod = createHod($department);
    $oldHod->update(['status' => 'suspended']);
    createHod($department);

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('reactivate', $oldHod->ulid);

    expect($oldHod->refresh()->status->value)->toBe('suspended');
});

test('an admin officer cannot manage HODs and Deans', function () {
    Livewire::actingAs(createAdminOfficer())
        ->test(Index::class)
        ->assertForbidden();
});

test('an admin officer sets the Registrar email', function () {
    Livewire::actingAs(createAdminOfficer())
        ->test(RegistrarSettings::class)
        ->set('registrar_email', 'Registrar@Superior.edu.pk')
        ->set('registrar_name', '  Mr. Kamran ')
        ->call('save')
        ->assertHasNoErrors();

    expect(ForwardApplication::registrarEmail())->toBe('registrar@superior.edu.pk')
        ->and(ForwardApplication::registrarName())->toBe('Mr. Kamran');
});

test('the Registrar name is required whenever the Registrar email is set, and both may be cleared together', function () {
    $component = Livewire::actingAs(createAdminOfficer())
        ->test(RegistrarSettings::class)
        ->set('registrar_email', 'registrar@superior.edu.pk')
        ->set('registrar_name', '   ')
        ->call('save')
        ->assertHasErrors(['registrar_name' => 'required']);

    expect(ForwardApplication::registrarEmail())->toBeNull();

    $component->set('registrar_email', '')->set('registrar_name', '')->call('save')->assertHasNoErrors();
});

test('the account form blocks browser autofill', function () {
    $this->actingAs(createSuperAdmin());

    Livewire::test(Index::class)
        ->assertSeeHtml('autocomplete="off"');
});

test('changing a reviewer\'s email ends their sessions and unlinks their Gmail', function () {
    $hod = createHod();
    $hod->forceFill(['mailbox_enabled' => true])->save();
    GoogleAccount::factory()->create(['user_id' => $hod->id, 'google_email' => $hod->email]);
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $hod->id, 'payload' => '', 'last_activity' => now()->timestamp]);
    Http::fake();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startEdit', $hod->ulid)
        ->set('email', 'new.hod@superior.edu.pk')
        ->call('save')
        ->assertHasNoErrors();

    expect(DB::table('sessions')->where('user_id', $hod->id)->count())->toBe(0)
        ->and($hod->fresh()->googleAccount()->exists())->toBeFalse()
        ->and($hod->fresh()->mailbox_enabled)->toBeFalse();
});

test('a manual password for a new HOD is set directly and the email does not contain it', function () {
    Notification::fake();
    $department = Department::factory()->create();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startCreate')
        ->set('role', 'hod')
        ->set('name', 'Dr. Hamza')
        ->set('email', 'hod.it@superior.edu.pk')
        ->set('department_id', (string) $department->id)
        ->set('password', 'ChosenSecret99')
        ->call('save')
        ->assertHasNoErrors();

    $hod = User::query()->where('email', 'hod.it@superior.edu.pk')->sole();

    expect($hod->has_password)->toBeTrue()
        ->and(Hash::check('ChosenSecret99', $hod->password))->toBeTrue()
        ->and($hod->invitationStatus())->toBeNull();

    Notification::assertSentTo($hod, StaffInvitation::class, function (StaffInvitation $notification) use ($hod) {
        $mail = $notification->toMail($hod);
        $text = implode(' ', array_merge($mail->introLines, [$mail->actionText]));

        return $notification->token === null
            && str_contains($text, 'password shared by your administrator')
            && ! str_contains($text, 'ChosenSecret99');
    });
});

test('a manual reviewer password needs at least 8 characters and empty keeps the invite link', function () {
    Notification::fake();
    $faculty = Faculty::factory()->create();

    $component = Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startCreate')
        ->set('role', 'dean')
        ->set('name', 'Dr. Dean')
        ->set('email', 'dean.foc@superior.edu.pk')
        ->set('faculty_id', (string) $faculty->id)
        ->set('password', 'short')
        ->call('save')
        ->assertHasErrors(['password' => 'min']);

    expect(User::query()->where('email', 'dean.foc@superior.edu.pk')->exists())->toBeFalse();

    $component->set('password', '')->call('save')->assertHasNoErrors();

    $dean = User::query()->where('email', 'dean.foc@superior.edu.pk')->sole();
    expect($dean->has_password)->toBeFalse()->and($dean->invitationStatus())->toBe('invited');
    Notification::assertSentTo($dean, StaffInvitation::class, fn (StaffInvitation $notification) => $notification->token !== null);
});

test('an HOD can have an email outside the university domain', function () {
    Notification::fake();
    $department = Department::factory()->create();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startCreate')
        ->set('role', 'hod')
        ->set('name', 'Dr. Hamza')
        ->set('email', 'Dr.Hamza@gmail.com')
        ->set('department_id', (string) $department->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(User::query()->where('email', 'dr.hamza@gmail.com')->exists())->toBeTrue();
});

test('a super admin permanently deletes an HOD', function () {
    $hod = User::factory()->create(['department_id' => Department::factory()->create()->id]);
    $hod->assignRole('hod');

    Livewire::actingAs(createSuperAdmin())->test(Index::class)->call('delete', $hod->ulid)->assertHasNoErrors();

    expect(User::query()->whereKey($hod->id)->exists())->toBeFalse();
});
