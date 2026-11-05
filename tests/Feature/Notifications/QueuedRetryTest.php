<?php

use App\Models\Application;
use App\Notifications\ApplicationSubmitted;
use Illuminate\Mail\MailManager;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Mailer\Exception\TransportException;
use Symfony\Component\Mailer\SentMessage;
use Symfony\Component\Mailer\Transport\AbstractTransport;

beforeEach(function () {
    createRoles();
});

test('a queued notification is released for retry after a transport exception', function () {
    app(MailManager::class)->extend('failing', fn () => new class extends AbstractTransport
    {
        protected function doSend(SentMessage $message): void
        {
            throw new TransportException('Connection timed out');
        }

        public function __toString(): string
        {
            return 'failing';
        }
    });

    config([
        'queue.default' => 'database',
        'mail.default' => 'failing',
        'mail.student_mailer' => 'failing',
        'mail.mailers.failing' => ['transport' => 'failing'],
    ]);

    $student = createStudentUser();
    $application = Application::factory()->create(['student_id' => $student->student->id]);

    $student->notify(new ApplicationSubmitted($application));

    // One job per channel: the database row succeeds, the mail one fails.
    $this->artisan('queue:work', ['--once' => true]);
    $this->artisan('queue:work', ['--once' => true]);

    $job = DB::table('jobs')->first();

    expect($job)->not->toBeNull()
        ->and($job->attempts)->toBe(1)
        ->and($job->available_at)->toBeGreaterThan(now()->timestamp);
    expect(DB::table('failed_jobs')->count())->toBe(0);
});
