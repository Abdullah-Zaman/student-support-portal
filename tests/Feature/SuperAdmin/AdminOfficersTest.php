<?php

use App\Enums\RoleName;
use App\Enums\UserStatus;
use App\Livewire\SuperAdmin\AdminOfficers\Index;
use App\Models\Application;
use App\Models\ApplicationCategory;
use App\Models\Department;
use App\Models\GoogleAccount;
use App\Models\InternalNote;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    createRoles();
});

test('an admin officer and a student get a 403 from the admin officers page', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);

    Livewire::actingAs($admin)->test(Index::class)->assertForbidden();
    Livewire::actingAs($student)->test(Index::class)->assertForbidden();

    $this->actingAs($admin)->get(route('super-admin.admins.index'))->assertForbidden();
});

test('a super admin can create an admin officer who is active but cannot log in with a password until invited link is used', function () {
    Notification::fake();
    $department = Department::factory()->create();
    $superAdmin = createSuperAdmin();

    Livewire::actingAs($superAdmin)
        ->test(Index::class)
        ->call('startCreate')
        ->set('name', 'Zeeshan Ahmed')
        ->set('email', 'zeeshan.ahmed@superior.edu.pk')
        ->set('department_id', (string) $department->id)
        ->call('save')
        ->assertHasNoErrors();

    $admin = User::query()->where('email', 'zeeshan.ahmed@superior.edu.pk')->firstOrFail();

    expect($admin->status)->toBe(UserStatus::Active);
    expect($admin->hasRole(RoleName::AdminOfficer->value))->toBeTrue();
    expect($admin->invitationStatus())->toBe('invited');

    auth()->logout();

    $this->post(route('login.store'), [
        'email' => $admin->email,
        'password' => 'Password123!',
    ]);

    $this->assertGuest();
});

test('an admin officer can have an email outside the university domain', function () {
    $department = Department::factory()->create();
    $superAdmin = createSuperAdmin();

    Livewire::actingAs($superAdmin)
        ->test(Index::class)
        ->call('startCreate')
        ->set('name', 'Zeeshan Ahmed')
        ->set('email', 'zeeshan.ahmed@gmail.com')
        ->set('department_id', (string) $department->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(User::query()->where('email', 'zeeshan.ahmed@gmail.com')->exists())->toBeTrue();
});

test('an admin officer can be edited, suspended and reactivated, with no delete ability', function () {
    $department = Department::factory()->create();
    $superAdmin = createSuperAdmin();
    $admin = createAdminOfficer($department);

    $component = Livewire::actingAs($superAdmin)
        ->test(Index::class)
        ->call('startEdit', $admin->ulid)
        ->set('name', 'Updated Name')
        ->set('email', 'updated.officer@superior.edu.pk')
        ->call('save')
        ->assertHasNoErrors();

    expect($admin->refresh()->name)->toBe('Updated Name');

    $component->call('suspend', $admin->ulid)->assertHasNoErrors();
    expect($admin->refresh()->status)->toBe(UserStatus::Suspended);

    $component->call('reactivate', $admin->ulid)->assertHasNoErrors();
    expect($admin->refresh()->status)->toBe(UserStatus::Active);
});

test('a manual password is set directly and the invitation email only says one was set', function () {
    Notification::fake();
    $department = Department::factory()->create();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startCreate')
        ->set('name', 'Zeeshan Ahmed')
        ->set('email', 'zeeshan.ahmed@superior.edu.pk')
        ->set('department_id', (string) $department->id)
        ->set('password', 'ChosenSecret99')
        ->call('save')
        ->assertHasNoErrors();

    $admin = User::query()->where('email', 'zeeshan.ahmed@superior.edu.pk')->firstOrFail();

    expect($admin->has_password)->toBeTrue()
        ->and(Hash::check('ChosenSecret99', $admin->password))->toBeTrue()
        ->and($admin->invitationStatus())->toBeNull()
        ->and($admin->invitation_token_hash)->toBeNull();

    Notification::assertSentTo($admin, StaffInvitation::class, function (StaffInvitation $notification) use ($admin) {
        $mail = $notification->toMail($admin);
        $text = implode(' ', array_merge($mail->introLines, [$mail->actionText]));

        return $notification->token === null
            && str_contains($text, 'password shared by your administrator')
            && ! str_contains($text, 'ChosenSecret99');
    });
});

test('a staff member created with a manual password is verified so they can sign in', function () {
    Notification::fake();
    $department = Department::factory()->create();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startCreate')
        ->set('name', 'Zeeshan Ahmed')
        ->set('email', 'zeeshan.ahmed@superior.edu.pk')
        ->set('department_id', (string) $department->id)
        ->set('password', 'ChosenSecret99')
        ->call('save')
        ->assertHasNoErrors();

    $admin = User::query()->where('email', 'zeeshan.ahmed@superior.edu.pk')->firstOrFail();

    expect($admin->email_verified_at)->not->toBeNull();

    $this->actingAs($admin)->get(route('admin.dashboard'))->assertOk();
});

test('a staff member invited by link stays unverified until the invitation is accepted', function () {
    Notification::fake();
    $department = Department::factory()->create();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startCreate')
        ->set('name', 'Zeeshan Ahmed')
        ->set('email', 'zeeshan.ahmed@superior.edu.pk')
        ->set('department_id', (string) $department->id)
        ->call('save')
        ->assertHasNoErrors();

    expect(User::query()->where('email', 'zeeshan.ahmed@superior.edu.pk')->firstOrFail()->email_verified_at)->toBeNull();
});

test('a manual admin officer password must have at least 8 characters', function () {
    $department = Department::factory()->create();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startCreate')
        ->set('name', 'Zeeshan Ahmed')
        ->set('email', 'zeeshan.ahmed@superior.edu.pk')
        ->set('department_id', (string) $department->id)
        ->set('password', 'short')
        ->call('save')
        ->assertHasErrors(['password' => 'min']);

    expect(User::query()->where('email', 'zeeshan.ahmed@superior.edu.pk')->exists())->toBeFalse();
});

test('an empty password keeps the invitation link flow', function () {
    Notification::fake();
    $department = Department::factory()->create();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startCreate')
        ->set('name', 'Zeeshan Ahmed')
        ->set('email', 'zeeshan.ahmed@superior.edu.pk')
        ->set('department_id', (string) $department->id)
        ->call('save')
        ->assertHasNoErrors();

    $admin = User::query()->where('email', 'zeeshan.ahmed@superior.edu.pk')->firstOrFail();

    expect($admin->has_password)->toBeFalse()->and($admin->invitationStatus())->toBe('invited');
    Notification::assertSentTo($admin, StaffInvitation::class, fn (StaffInvitation $notification) => $notification->token !== null);
});

test('a password cannot be set through the edit form', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startEdit', $admin->ulid)
        ->set('password', 'SneakyPassword1')
        ->call('save')
        ->assertHasErrors('password');
});

test('a super admin permanently deletes an admin officer with their Gmail connection and sessions', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    GoogleAccount::factory()->create(['user_id' => $admin->id]);
    DB::table('sessions')->insert(['id' => 'abc', 'user_id' => $admin->id, 'payload' => '', 'last_activity' => time()]);
    Http::fake();

    Livewire::actingAs(createSuperAdmin())->test(Index::class)->call('delete', $admin->ulid)->assertHasNoErrors();

    expect(User::query()->whereKey($admin->id)->exists())->toBeFalse()
        ->and(GoogleAccount::query()->where('user_id', $admin->id)->exists())->toBeFalse()
        ->and(DB::table('sessions')->where('user_id', $admin->id)->exists())->toBeFalse()
        ->and(Activity::query()->where('description', 'staff account deleted')->where('properties->email', $admin->email)->exists())->toBeTrue();
});

test('an admin officer who already has portal history is not deleted', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $student = createStudentUser($department);
    $application = Application::factory()->create([
        'student_id' => $student->student->id,
        'department_id' => $department->id,
        'category_id' => ApplicationCategory::factory()->create(['department_id' => $department->id])->id,
    ]);
    InternalNote::query()->create(['application_id' => $application->id, 'admin_id' => $admin->id, 'body' => 'Note']);

    Livewire::actingAs(createSuperAdmin())->test(Index::class)->call('delete', $admin->ulid);

    expect(User::query()->whereKey($admin->id)->exists())->toBeTrue();
});

test('only a super admin can delete staff and never themselves', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $other = createAdminOfficer($department);
    $superAdmin = createSuperAdmin();

    expect($superAdmin->can('delete', $admin))->toBeTrue()
        ->and($superAdmin->can('delete', $superAdmin))->toBeFalse()
        ->and($admin->can('delete', $other))->toBeFalse();
});
