<?php

use App\Enums\StudentEmailType;
use App\Livewire\Admin\StudentEmails\Index;
use App\Models\Department;
use App\Models\GoogleAccount;
use App\Models\Student;
use App\Models\StudentMailSender;
use App\Support\StudentEmailSettings;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    $this->department = Department::factory()->create();
    $this->admin = createAdminOfficer($this->department);
});

/**
 * Google's callback for adding a sender, as the given Google account.
 *
 * @param  array<int, string>|null  $scopes
 */
function fakeSenderCallback(string $email, ?array $scopes = null, ?string $refreshToken = 'refresh-xyz'): void
{
    Socialite::fake('google', GoogleUser::fake([
        'id' => 'google-1',
        'name' => 'Sender',
        'email' => $email,
        'token' => 'access-abc',
        'refreshToken' => $refreshToken,
        'expiresIn' => 3599,
        'approvedScopes' => $scopes ?? ['openid', 'email', 'profile', GoogleAccount::GMAIL_SEND_SCOPE],
    ]));
}

test('only an Admin Officer can open the page', function () {
    $this->actingAs($this->admin)->get(route('admin.student-emails'))->assertOk()->assertSee('All student emails');
    $this->actingAs(createStudentUser($this->department))->get(route('admin.student-emails'))->assertForbidden();
    $this->actingAs(createSuperAdmin())->get(route('admin.student-emails'))->assertForbidden();
});

test('the master switch and the type switches are saved for the department only', function () {
    Livewire::actingAs($this->admin)->test(Index::class)
        ->set('master_enabled', false)
        ->set('type_enabled.closed', false);

    expect(StudentEmailSettings::masterEnabled($this->department->id))->toBeFalse()
        ->and(StudentEmailSettings::typeEnabled($this->department->id, StudentEmailType::Closed))->toBeFalse()
        ->and(StudentEmailSettings::typeEnabled($this->department->id, StudentEmailType::Resolved))->toBeTrue();

    $other = Department::factory()->create();
    expect(StudentEmailSettings::masterEnabled($other->id))->toBeTrue();
});

test('an admin can stop and resume emails for a student found by name or registration number', function () {
    $student = createStudentUser($this->department);
    $student->update(['name' => 'Zainab Rauf']);
    $student->student->update(['registration_no' => 'SU92-BSSEM-F22-171']);

    $page = Livewire::actingAs($this->admin)->test(Index::class)
        ->set('search', 'zainab')
        ->assertSee('SU92-BSSEM-F22-171')
        ->call('stopStudent', $student->student->ulid);

    expect($student->student->fresh()->emails_stopped_at)->not->toBeNull();

    $page->assertSee('Zainab Rauf')->call('resumeStudent', $student->student->ulid);

    expect($student->student->fresh()->emails_stopped_at)->toBeNull();

    $page->set('search', 'SU92-BSSEM')->assertSee('Zainab Rauf');
});

test('an admin cannot stop emails for a student of another department', function () {
    $outsiderStudentId = createStudentUser()->student->ulid;

    Livewire::actingAs($this->admin)->test(Index::class)
        ->call('stopStudent', $outsiderStudentId)
        ->assertNotFound();

    expect(Student::withoutGlobalScopes()->where('ulid', $outsiderStudentId)->first()->emails_stopped_at)->toBeNull();
});

test('a sender can be made inactive, given a limit and removed, and the token is revoked', function () {
    Http::fake();
    $sender = StudentMailSender::factory()->for($this->department)->create();

    $page = Livewire::actingAs($this->admin)->test(Index::class)
        ->call('toggleSender', $sender->id);
    expect($sender->fresh()->is_active)->toBeFalse();

    $page->call('updateLimit', $sender->id, '250');
    expect($sender->fresh()->daily_limit)->toBe(250);

    $page->call('updateLimit', $sender->id, '0');
    expect($sender->fresh()->daily_limit)->toBe(250);

    $page->call('confirmRemoveSender', $sender->id)->call('removeSender');
    expect(StudentMailSender::query()->count())->toBe(0);
    Http::assertSent(fn ($request) => str_contains($request->url(), 'oauth2.googleapis.com/revoke'));
});

test('an admin cannot change a sender of another department', function () {
    $foreign = StudentMailSender::factory()->create();

    Livewire::actingAs($this->admin)->test(Index::class)
        ->call('toggleSender', $foreign->id)
        ->assertNotFound();

    expect($foreign->fresh()->is_active)->toBeTrue();
});

test('adding a sender sends the admin to Google for gmail.send only', function () {
    config([
        'services.google.client_id' => 'client-id',
        'services.google.client_secret' => 'client-secret',
        'services.google.redirect' => 'http://localhost/auth/google/callback',
    ]);

    $location = $this->actingAs($this->admin)->get(route('google.connect-sender'))->assertRedirect()->headers->get('Location');
    parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

    expect(explode(' ', $query['scope']))->toContain(GoogleAccount::GMAIL_SEND_SCOPE)
        ->not->toContain(GoogleAccount::GMAIL_READONLY_SCOPE);

    $this->actingAs(createStudentUser($this->department))->get(route('google.connect-sender'))->assertForbidden();
});

test('the Google callback stores a new sender for the admin department with the default limit', function () {
    fakeSenderCallback('portal.sender@gmail.com');

    $this->actingAs($this->admin)
        ->withSession(['google_oauth_intent' => 'sender'])
        ->get(route('google.callback'))
        ->assertRedirect(route('admin.student-emails'));

    $sender = StudentMailSender::query()->firstWhere('google_email', 'portal.sender@gmail.com');
    expect($sender->department_id)->toBe($this->department->id)
        ->and($sender->daily_limit)->toBe(400)
        ->and($sender->is_active)->toBeTrue()
        ->and($sender->refresh_token)->toBe('refresh-xyz');
});

test('the callback refuses an account without send permission or already used by another department', function () {
    fakeSenderCallback('a@gmail.com', ['openid', 'email', 'profile']);
    $this->actingAs($this->admin)->withSession(['google_oauth_intent' => 'sender'])->get(route('google.callback'))
        ->assertSessionHas('sender_error');

    StudentMailSender::factory()->create(['google_email' => 'taken@gmail.com']);
    fakeSenderCallback('taken@gmail.com');
    $this->actingAs($this->admin)->withSession(['google_oauth_intent' => 'sender'])->get(route('google.callback'))
        ->assertSessionHas('sender_error');

    expect(StudentMailSender::query()->where('department_id', $this->department->id)->count())->toBe(0);
});
