<?php

use App\Enums\AlertType;
use App\Enums\UserStatus;
use App\Livewire\Auth\Register;
use App\Models\SystemAlert;
use App\Models\User;
use App\Notifications\SystemAlertEmail;
use App\Support\Mail\MailFailure;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Database\QueryException;
use Illuminate\Notifications\Notification as BaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Livewire\Livewire;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

/**
 * Points the default mailer at an SMTP server that rejects every message,
 * the way production's unauthenticated Mailtrap account did (530).
 */
function rejectingMailServer(): void
{
    Mail::extend('rejecting-smtp', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('Expected response code "250" but got code "530", with message "530 5.7.1 Authentication required".');
        }

        public function __toString(): string
        {
            return 'rejecting-smtp://';
        }
    });

    config([
        'mail.mailers.rejecting-smtp' => ['transport' => 'rejecting-smtp'],
        'mail.default' => 'rejecting-smtp',
    ]);
}

function assertMailFailureLogged(string $context): void
{
    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $data = []) => $message === "Email could not be sent ({$context})."
            && $data['exception'] === TransportException::class)
        ->once();
}

beforeEach(function () {
    createRoles();
});

test('a student still registers when the mail server rejects the verification email', function () {
    seedAcademicStructure();
    rejectingMailServer();
    Log::spy();

    Livewire::test(Register::class)
        ->set('name', 'Ayesha Khan')
        ->set('program', 'BSSE')
        ->set('registration_no', 'SU92-BSSEM-F22-171')
        ->set('email', 'su92-bssem-f22-171@superior.edu.pk')
        ->set('password', 'quiet-river-42')
        ->set('password_confirmation', 'quiet-river-42')
        ->call('register')
        ->assertHasNoErrors()
        ->assertRedirect(route('dashboard', absolute: false));

    $user = User::query()->where('email', 'su92-bssem-f22-171@superior.edu.pk')->firstOrFail();
    expect($user->status)->toBe(UserStatus::PendingVerification);
    $this->assertAuthenticatedAs($user);
    assertMailFailureLogged('email verification');
});

test('resending the verification email still succeeds when the mail server rejects it', function () {
    $user = User::factory()->unverified()->create();
    rejectingMailServer();
    Log::spy();

    $this->actingAs($user)->post(route('verification.send'))
        ->assertRedirect()
        ->assertSessionHas('status', 'verification-link-sent');

    assertMailFailureLogged('email verification');
});

test('requesting a password reset still succeeds when the mail server rejects it', function () {
    $user = User::factory()->create();
    rejectingMailServer();
    Log::spy();

    $this->post(route('password.email'), ['email' => $user->email])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('password_reset_tokens', ['email' => $user->email]);
    assertMailFailureLogged('password reset');
});

test('the scheduled monitoring emails still succeed when the mail server rejects them', function (string $command, string $context) {
    createSuperAdmin();
    $alert = SystemAlert::factory()->critical()->create(['type' => AlertType::QueueAge]);
    rejectingMailServer();
    Log::spy();

    $this->artisan($command)->assertSuccessful();

    expect($alert->refresh()->last_emailed_at)->toBeNull();
    assertMailFailureLogged($context);
})->with([
    'due alerts' => ['monitoring:notify', 'urgent monitoring alert'],
    'daily summary' => ['monitoring:notify --summary', 'monitoring daily summary'],
]);

test('the same mail failure is logged at most once an hour', function () {
    $exception = new TransportException('530 5.7.1 Authentication required');
    Log::spy();

    MailFailure::report('password reset', $exception);
    MailFailure::report('password reset', $exception);
    MailFailure::report('email verification', $exception);
    $this->travel(MailFailure::LOG_COOLDOWN_MINUTES + 1)->minutes();
    MailFailure::report('password reset', $exception);

    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => $message === 'Email could not be sent (password reset).')->twice();
    Log::shouldHaveReceived('warning')->withArgs(fn (string $message) => $message === 'Email could not be sent (email verification).')->once();
});

test('a queued password reset never stores the plain reset token in the jobs table', function () {
    config(['queue.default' => 'database']);
    $user = User::factory()->create();

    $user->sendPasswordResetNotification('plain-reset-token-4f9a');

    expect(DB::table('jobs')->count())->toBe(1)
        ->and(DB::table('jobs')->value('payload'))->not->toContain('plain-reset-token-4f9a');
});

test('a database error is logged without its SQL, which can hold the queued reset token', function () {
    Log::spy();
    $exception = new QueryException('mysql', 'insert into jobs (payload) values (?)', ['plain-reset-token-4f9a'], new PDOException('SQLSTATE[HY000]: General error'));

    MailFailure::report('password reset', $exception);

    Log::shouldHaveReceived('warning')
        ->withArgs(fn (string $message, array $data) => ! str_contains($data['error'], 'plain-reset-token-4f9a')
            && ! str_contains($data['error'], 'insert into'))
        ->once();
});

test('every notification that can send email is queued, so a request never waits on the mail server', function () {
    $sentInsideTryCatch = [SystemAlertEmail::class];

    $emailingButNotQueued = collect(glob(app_path('Notifications/*.php')))
        ->map(fn (string $path) => 'App\\Notifications\\'.Str::before(basename($path), '.php'))
        ->filter(fn (string $class) => is_subclass_of($class, BaseNotification::class) && method_exists($class, 'toMail'))
        ->reject(fn (string $class) => is_subclass_of($class, ShouldQueue::class) || in_array($class, $sentInsideTryCatch, true))
        ->values()
        ->all();

    expect($emailingButNotQueued)->toBe([]);
});
