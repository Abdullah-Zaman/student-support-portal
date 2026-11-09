<?php

use App\Actions\Mailbox\SetMailboxAccess;
use App\Enums\UserStatus;
use App\Livewire\SuperAdmin\Reviewers\Index;
use App\Models\Faculty;
use App\Models\GoogleAccount;
use App\Models\User;
use App\Support\Gmail\GmailSender;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

/**
 * Switch the mailbox on without going through the guarded action.
 */
function enableMailbox(User $user): User
{
    $user->forceFill(['mailbox_enabled' => true])->save();

    return $user->refresh();
}

test('the mailbox is off by default and an HOD becomes eligible once enabled', function () {
    $hod = createHod();

    expect($hod->mailbox_enabled)->toBeFalse()
        ->and($hod->isMailboxEligible())->toBeTrue()
        ->and(Gate::forUser($hod)->allows('use-mailbox'))->toBeFalse();

    expect(Gate::forUser(enableMailbox($hod))->allows('use-mailbox'))->toBeTrue();
});

test('a role outside the config list is not eligible until it is added', function () {
    $dean = createDean();

    expect($dean->isMailboxEligible())->toBeFalse();

    config(['mailbox.eligible_roles' => ['hod', 'dean']]);

    expect($dean->isMailboxEligible())->toBeTrue();
});

test('an admin officer, super admin and student can never have a mailbox', function (string $kind) {
    config(['mailbox.eligible_roles' => ['hod', 'dean', 'admin_officer', 'super_admin', 'student']]);
    $user = match ($kind) {
        'admin' => createAdminOfficer(),
        'super' => createSuperAdmin(),
        'student' => createStudentUser(),
    };

    expect($user->isMailboxEligible())->toBeFalse();

    expect(fn () => $user->forceFill(['mailbox_enabled' => true])->save())->toThrow(LogicException::class);
    expect(fn () => app(SetMailboxAccess::class)->handle(createSuperAdmin(), $user, true))
        ->toThrow(ValidationException::class);
    expect($user->refresh()->mailbox_enabled)->toBeFalse();
})->with(['admin', 'super', 'student']);

test('an admin officer cannot toggle a mailbox and the policy refuses an ineligible target', function () {
    $hod = createHod();

    Livewire::actingAs(createAdminOfficer())->test(Index::class)->assertForbidden();

    expect(Gate::forUser(createAdminOfficer())->allows('toggleMailbox', [$hod, true]))->toBeFalse()
        ->and(Gate::forUser(createSuperAdmin())->allows('toggleMailbox', [$hod, true]))->toBeTrue()
        ->and(Gate::forUser(createSuperAdmin())->allows('toggleMailbox', [createAdminOfficer(), true]))->toBeFalse();
});

test('the super admin turns a mailbox on and off from the HODs page', function () {
    $hod = createHod();
    fakeGmailApi();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('setMailbox', $hod->ulid, true);

    expect($hod->refresh()->mailbox_enabled)->toBeTrue();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('setMailbox', $hod->ulid, false);

    expect($hod->refresh()->mailbox_enabled)->toBeFalse();
});

test('a tampered request cannot enable the mailbox of an admin officer', function () {
    $admin = createAdminOfficer();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('setMailbox', $admin->ulid, true)
        ->assertNotFound();

    expect($admin->refresh()->mailbox_enabled)->toBeFalse();
});

test('turning the mailbox off revokes the token at Google and deletes it', function () {
    fakeGmailApi();
    $hod = enableMailbox(createHod());
    $account = connectGmail($hod);

    app(SetMailboxAccess::class)->handle(createSuperAdmin(), $hod, false);

    Http::assertSent(fn (Request $request) => $request->url() === GmailSender::REVOKE_URL
        && $request['token'] === $account->refresh_token);
    expect(GoogleAccount::query()->count())->toBe(0)
        ->and($hod->refresh()->mailbox_enabled)->toBeFalse();
});

test('a token with the mailbox scope cannot be created for a user without the mailbox', function () {
    $hod = createHod();
    $scopes = 'openid email profile '.GoogleAccount::GMAIL_MODIFY_SCOPE;

    expect(fn () => GoogleAccount::factory()->create(['user_id' => $hod->id, 'scopes' => $scopes]))
        ->toThrow(LogicException::class);

    enableMailbox($hod);

    expect(GoogleAccount::factory()->create(['user_id' => $hod->id, 'scopes' => $scopes])->exists)->toBeTrue();
});

test('the OAuth callback refuses the mailbox scope for an admin officer', function () {
    $admin = createAdminOfficer();
    Socialite::fake('google', GoogleUser::fake([
        'id' => 'google-123',
        'name' => 'Staff',
        'email' => $admin->email,
        'token' => 'access-token',
        'refreshToken' => 'refresh-token',
        'expiresIn' => 3599,
        'approvedScopes' => ['openid', 'email', 'profile', GoogleAccount::GMAIL_SEND_SCOPE, GoogleAccount::GMAIL_MODIFY_SCOPE],
    ]));

    $this->actingAs($admin)
        ->withSession(['google_oauth_intent' => 'connect'])
        ->get(route('google.callback'))
        ->assertSessionHas('gmail_error');

    expect($admin->googleAccount()->exists())->toBeFalse();
});

test('suspending a user with the mailbox on switches it off and revokes the token', function () {
    fakeGmailApi();
    $hod = enableMailbox(createHod());
    $account = connectGmail($hod);

    Livewire::actingAs(createSuperAdmin())->test(Index::class)->call('suspend', $hod->ulid);

    Http::assertSent(fn (Request $request) => $request->url() === GmailSender::REVOKE_URL
        && $request['token'] === $account->refresh_token);
    expect($hod->refresh()->mailbox_enabled)->toBeFalse()
        ->and(GoogleAccount::query()->count())->toBe(0);
});

test('changing an HOD to a Dean switches the mailbox off and revokes the token', function () {
    fakeGmailApi();
    $hod = enableMailbox(createHod());
    $hod->forceFill(['email' => 'hod.change@superior.edu.pk'])->save();
    connectGmail($hod);
    $faculty = Faculty::factory()->create();

    Livewire::actingAs(createSuperAdmin())
        ->test(Index::class)
        ->call('startEdit', $hod->ulid)
        ->set('role', 'dean')
        ->set('faculty_id', (string) $faculty->id)
        ->call('save')
        ->assertHasNoErrors();

    expect($hod->refresh()->hasRole('dean'))->toBeTrue()
        ->and($hod->mailbox_enabled)->toBeFalse()
        ->and(GoogleAccount::query()->count())->toBe(0);
    Http::assertSent(fn (Request $request) => $request->url() === GmailSender::REVOKE_URL);
});

test('a modify-scope token of a suspended owner can still be updated', function () {
    $hod = enableMailbox(createHod());
    $account = GoogleAccount::factory()->create([
        'user_id' => $hod->id,
        'scopes' => 'openid email profile '.GoogleAccount::GMAIL_MODIFY_SCOPE,
    ]);
    $hod->forceFill(['status' => UserStatus::Suspended])->save();

    $account->update(['needs_reconnect' => true]);

    expect($account->refresh()->needs_reconnect)->toBeTrue();
});

test('the kill switch still works for a flagged user who is no longer an HOD or Dean', function () {
    fakeGmailApi();
    $hod = enableMailbox(createHod());
    connectGmail($hod);
    $hod->syncRoles(['student']);

    Livewire::actingAs(createSuperAdmin())->test(Index::class)->call('setMailbox', $hod->ulid, false);

    expect($hod->refresh()->mailbox_enabled)->toBeFalse()
        ->and(GoogleAccount::query()->count())->toBe(0);
});

test('a failed revoke at Google still deletes the token and is reported', function () {
    Http::preventStrayRequests();
    Http::fake(['oauth2.googleapis.com/revoke' => Http::response([], 400)]);
    $hod = enableMailbox(createHod());
    connectGmail($hod);

    $revoked = app(SetMailboxAccess::class)->handle(createSuperAdmin(), $hod, false);

    expect($revoked)->toBeFalse()
        ->and($hod->refresh()->mailbox_enabled)->toBeFalse()
        ->and(GoogleAccount::query()->count())->toBe(0);
});

test('a rejected mailbox-scope grant is revoked at Google', function () {
    fakeGmailApi();
    $admin = createAdminOfficer();
    Socialite::fake('google', GoogleUser::fake([
        'id' => 'google-123',
        'name' => 'Staff',
        'email' => $admin->email,
        'token' => 'access-token',
        'refreshToken' => 'rejected-refresh-token',
        'expiresIn' => 3599,
        'approvedScopes' => ['openid', 'email', 'profile', GoogleAccount::GMAIL_SEND_SCOPE, GoogleAccount::GMAIL_MODIFY_SCOPE],
    ]));

    $this->actingAs($admin)
        ->withSession(['google_oauth_intent' => 'connect'])
        ->get(route('google.callback'))
        ->assertSessionHas('gmail_error');

    Http::assertSent(fn (Request $request) => $request->url() === GmailSender::REVOKE_URL
        && $request['token'] === 'rejected-refresh-token');
});
