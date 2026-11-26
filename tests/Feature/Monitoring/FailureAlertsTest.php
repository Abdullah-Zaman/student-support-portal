<?php

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Jobs\DeliverStudentEmail;
use App\Jobs\SendCorrespondenceEmail;
use App\Jobs\SyncGmailRepliesForAccount;
use App\Models\SystemAlert;
use App\Support\Monitoring\ServerErrorReporter;
use Illuminate\Contracts\Queue\Job;
use Illuminate\Queue\Events\JobFailed;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;

function failJob(string $class): void
{
    $job = Mockery::mock(Job::class);
    $job->shouldReceive('resolveName')->andReturn($class);

    Event::dispatch(new JobFailed('database', $job, new RuntimeException('secret ali@superior.edu.pk')));
}

beforeEach(function () {
    Cache::flush();
});

test('an unhandled exception is recorded without its message', function () {
    Route::get('/boom', fn () => throw new RuntimeException('secret ali@superior.edu.pk'))->name('boom');

    $this->get('/boom')->assertServerError();

    $alert = SystemAlert::sole();

    expect($alert->type)->toBe(AlertType::ServerError)
        ->and($alert->severity)->toBe(AlertSeverity::Critical)
        ->and($alert->summary)->toContain('RuntimeException')->not->toContain('secret')->not->toContain('ali@');
});

test('an exception in a scheduled command names the command and its options, not "unknown route"', function () {
    $exception = new RuntimeException('secret');
    $originalArgv = $_SERVER['argv'];
    $_SERVER['argv'] = ['artisan', 'monitoring:notify', '--summary', 'ali@superior.edu.pk'];

    try {
        ServerErrorReporter::report($exception);
    } finally {
        $_SERVER['argv'] = $originalArgv;
    }

    expect(SystemAlert::sole()->summary)
        ->toBe("RuntimeException at FailureAlertsTest.php:{$exception->getLine()} on command monitoring:notify --summary.");
});

test('a failed staff Gmail send is critical straight away', function () {
    failJob(SendCorrespondenceEmail::class);

    expect(SystemAlert::sole())
        ->type->toBe(AlertType::StaffGmailSendFailed)
        ->severity->toBe(AlertSeverity::Critical);
});

test('student emails turn critical only at five failures within ten minutes', function () {
    foreach (range(1, 4) as $ignored) {
        failJob(DeliverStudentEmail::class);
    }

    expect(SystemAlert::where('type', AlertType::EmailFailures->value)->exists())->toBeFalse()
        ->and(SystemAlert::sole()->type)->toBe(AlertType::FailedJob);

    failJob(DeliverStudentEmail::class);

    expect(SystemAlert::where('type', AlertType::EmailFailures->value)->sole()->severity)->toBe(AlertSeverity::Critical);
});

test('any other failed job is a warning', function () {
    failJob(SyncGmailRepliesForAccount::class);

    expect(SystemAlert::sole()->severity)->toBe(AlertSeverity::Warning);
});
