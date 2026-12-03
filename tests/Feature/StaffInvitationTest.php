<?php

use App\Actions\Staff\InviteStaff;
use App\Livewire\SuperAdmin\AdminOfficers\Index as AdminOfficersIndex;
use App\Livewire\SuperAdmin\Reviewers\Index as ReviewersIndex;
use App\Models\Department;
use App\Models\User;
use App\Notifications\StaffInvitation;
use Illuminate\Support\Facades\Notification;
use Laravel\Socialite\Socialite;
use Laravel\Socialite\Two\User as GoogleUser;
use Spatie\Activitylog\Models\Activity;

beforeEach(function () {
    createRoles();
});

/**
 * Create an Admin Officer through the Super Admin form and return the
 * account with the plain token that was emailed.
 *
 * @return array{0: User, 1: string}
 */
function inviteAdminOfficer(): array
{
    $department = Department::factory()->create();

    Livewire\Livewire::actingAs(createSuperAdmin())
        ->test(AdminOfficersIndex::class)
        ->call('startCreate')
        ->set('name', 'New Officer')
        ->set('email', 'new.officer@superior.edu.pk')
        ->set('department_id', (string) $department->id)
        ->call('save')
        ->assertHasNoErrors();

    $officer = User::query()->where('email', 'new.officer@superior.edu.pk')->firstOrFail();
    $token = null;
    Notification::assertSentTo($officer, StaffInvitation::class, function (StaffInvitation $notification) use (&$token) {
        $token = $notification->token;

        return true;
    });

    auth()->logout();

    return [$officer, $token];
}

test('creating an admin officer sends an invitation with no password and logs it', function () {
    Notification::fake();

    [$officer, $token] = inviteAdminOfficer();

    expect($officer->invitationStatus())->toBe('invited')
        ->and($officer->has_password)->toBeFalse()
        ->and($officer->invitation_token_hash)->toBe(hash('sha256', $token))
        ->and($officer->invitation_expires_at->between(now()->addHours(71), now()->addHours(73)))->toBeTrue();

    $mail = (new StaffInvitation($token))->toMail($officer);
    expect(implode(' ', $mail->introLines))->not->toContain('Password123');
    expect(Activity::query()->where('description', 'staff invitation sent')->exists())->toBeTrue();
});

test('creating an HOD sends an invitation too', function () {
    Notification::fake();
    $department = Department::factory()->create();

    Livewire\Livewire::actingAs(createSuperAdmin())
        ->test(ReviewersIndex::class)
        ->call('startCreate')
        ->set('role', 'hod')
        ->set('name', 'Dr. Hamza')
        ->set('email', 'hod.new@superior.edu.pk')
        ->set('department_id', (string) $department->id)
        ->call('save')
        ->assertHasNoErrors();

    $hod = User::query()->where('email', 'hod.new@superior.edu.pk')->firstOrFail();
    Notification::assertSentTo($hod, StaffInvitation::class);
    expect($hod->invitationStatus())->toBe('invited');
});

test('the emailed link lets them set a password, logs them in and works only once', function () {
    Notification::fake();
    [$officer, $token] = inviteAdminOfficer();

    $this->get(route('staff-invitation.show', $token))->assertOk()->assertSee('Set your password');

    $this->post(route('staff-invitation.store', $token), [
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ])->assertRedirect(route('dashboard'));

    $this->assertAuthenticatedAs($officer);
    $officer->refresh();
    expect($officer->invitationStatus())->toBeNull()
        ->and($officer->has_password)->toBeTrue()
        ->and($officer->email_verified_at)->not->toBeNull()
        ->and($officer->invitation_token_hash)->toBeNull();
    expect(Activity::query()->where('description', 'staff invitation accepted')->exists())->toBeTrue();

    auth()->logout();
    $this->get(route('staff-invitation.show', $token))->assertOk()->assertSee('Invitation link not valid');
});

test('a weak or unconfirmed password is rejected and the link stays valid', function () {
    Notification::fake();
    [$officer, $token] = inviteAdminOfficer();

    $this->post(route('staff-invitation.store', $token), [
        'password' => 'short',
        'password_confirmation' => 'other',
    ])->assertSessionHasErrors('password');

    $this->assertGuest();
    expect($officer->refresh()->invitationStatus())->toBe('invited');
});

test('an expired link is refused and the account shows Invite expired', function () {
    Notification::fake();
    [$officer, $token] = inviteAdminOfficer();

    $this->travel(73)->hours();

    expect($officer->refresh()->invitationStatus())->toBe('expired');

    $this->post(route('staff-invitation.store', $token), [
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ]);

    $this->assertGuest();
    expect($officer->refresh()->has_password)->toBeFalse();
});

test('resending cancels the old link and logs it', function () {
    Notification::fake();
    [$officer, $oldToken] = inviteAdminOfficer();

    Livewire\Livewire::actingAs(createSuperAdmin())
        ->test(AdminOfficersIndex::class)
        ->call('resendInvitation', $officer->ulid)
        ->assertHasNoErrors();

    $newToken = null;
    Notification::assertSentToTimes($officer, StaffInvitation::class, 2);
    Notification::assertSentTo($officer, StaffInvitation::class, function (StaffInvitation $notification) use (&$newToken, $oldToken) {
        if ($notification->token !== $oldToken) {
            $newToken = $notification->token;
        }

        return true;
    });

    auth()->logout();

    $this->post(route('staff-invitation.store', $oldToken), [
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ]);
    $this->assertGuest();

    $this->post(route('staff-invitation.store', $newToken), [
        'password' => 'Password123!',
        'password_confirmation' => 'Password123!',
    ]);
    $this->assertAuthenticatedAs($officer);
    expect(Activity::query()->where('description', 'staff invitation resent')->exists())->toBeTrue();
});

test('resending is not possible for existing accounts that were never invited, and only a super admin can resend', function () {
    Notification::fake();
    $existing = createAdminOfficer();

    Livewire\Livewire::actingAs(createSuperAdmin())
        ->test(AdminOfficersIndex::class)
        ->call('resendInvitation', $existing->ulid);

    Notification::assertNothingSent();
    expect($existing->refresh()->invitationStatus())->toBeNull();

    Livewire\Livewire::actingAs(createAdminOfficer())
        ->test(AdminOfficersIndex::class)
        ->assertForbidden();
});

test('an invited staff member can also sign in with Google, which accepts the invitation', function () {
    Notification::fake();
    [$officer, $token] = inviteAdminOfficer();

    Socialite::fake('google', GoogleUser::fake(['id' => 'g-1', 'name' => 'New Officer', 'email' => $officer->email]));
    $this->withSession(['google_oauth_intent' => 'login'])
        ->get(route('google.callback'))
        ->assertRedirect();

    $this->assertAuthenticatedAs($officer);
    expect($officer->refresh()->invitationStatus())->toBeNull();

    auth()->logout();
    $this->get(route('staff-invitation.show', $token))->assertSee('Invitation link not valid');
});

test('the invite action replaces the stored hash on every send', function () {
    Notification::fake();
    $officer = createAdminOfficer();
    $actor = createSuperAdmin();

    app(InviteStaff::class)->handle($actor, $officer);
    $first = $officer->refresh()->invitation_token_hash;
    app(InviteStaff::class)->handle($actor, $officer, resend: true);

    expect($officer->refresh()->invitation_token_hash)->not->toBe($first);
});

test('both invitation emails are short and welcoming', function () {
    $officer = createAdminOfficer(Department::factory()->create());
    $officer->forceFill(['name' => 'Zeeshan Ahmed'])->save();

    $withLink = (new StaffInvitation('tok123'))->toMail($officer);
    expect($withLink->subject)->toBe('Welcome to SE Student Support Portal')
        ->and($withLink->greeting)->toBe('Hi Zeeshan,')
        ->and($withLink->introLines)->toBe(['Your account has been created on the SE Student Support Portal.', 'Set your password to get started.'])
        ->and($withLink->actionText)->toBe('Set Password')
        ->and($withLink->actionUrl)->toBe(route('staff-invitation.show', ['token' => 'tok123']))
        ->and($withLink->outroLines)->toBe([])
        ->and($withLink->salutation)->toBe('Superior University — Software Engineering Department');

    $withPassword = (new StaffInvitation(null))->toMail($officer);
    expect($withPassword->introLines)->toBe(['Your account has been created on the SE Student Support Portal.', 'Sign in with your email and the password shared by your administrator.'])
        ->and($withPassword->actionText)->toBe('Sign in')
        ->and($withPassword->actionUrl)->toBe(route('login'))
        ->and($withPassword->outroLines)->toBe([]);
});

test('the invitation email renders without the link fallback or Google text', function () {
    $officer = createAdminOfficer(Department::factory()->create());

    foreach (['tok123', null] as $token) {
        $html = (string) (new StaffInvitation($token))->toMail($officer)->render();

        expect($html)->toContain('Superior University — Software Engineering Department')
            ->not->toContain('copy and paste the URL')
            ->not->toContain('Continue with Google');
    }
});
