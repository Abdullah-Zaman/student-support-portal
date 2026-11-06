<?php

use App\Livewire\Mailbox\Compose;
use App\Livewire\Mailbox\Index;
use App\Models\GoogleAccount;
use App\Models\User;
use App\Support\Mailbox\AttachmentGuard;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    Livewire::flushState();
    config(['mail.always_to' => null, 'mail.students_to' => null]);
});

function attachmentHod(): User
{
    $hod = createHod();
    $hod->forceFill(['mailbox_enabled' => true])->save();
    GoogleAccount::factory()->create([
        'user_id' => $hod->id,
        'google_email' => $hod->email,
        'scopes' => 'openid email profile '.GoogleAccount::GMAIL_MODIFY_SCOPE,
    ]);

    return $hod->refresh();
}

function b64url(string $bytes): string
{
    return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
}

function fakeAttachmentMessage(string $filename, string $bytes): void
{
    Http::preventStrayRequests();
    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/messages/m1/attachments/*' => Http::response(['data' => b64url($bytes)]),
        'gmail.googleapis.com/gmail/v1/users/me/messages/m1*' => Http::response(['id' => 'm1', 'payload' => [
            'mimeType' => 'multipart/mixed',
            'parts' => [
                ['partId' => '0', 'mimeType' => 'text/plain', 'filename' => '', 'body' => ['data' => b64url('hi')]],
                ['partId' => '1', 'mimeType' => 'text/html', 'filename' => $filename, 'body' => ['attachmentId' => 'att1', 'size' => strlen($bytes)]],
            ],
        ]]),
    ]);
}

function zipWith(string $entry): string
{
    $path = tempnam(sys_get_temp_dir(), 'z');
    $zip = new ZipArchive;
    $zip->open($path, ZipArchive::OVERWRITE);
    $zip->addFromString($entry, 'content');
    $zip->close();
    $bytes = (string) file_get_contents($path);
    unlink($path);

    return $bytes;
}

test('a safe attachment downloads as a generic attachment with nosniff', function () {
    fakeAttachmentMessage('plan.pdf', "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF");

    $response = $this->actingAs(attachmentHod())->get(route('mailbox.attachment', ['message' => 'm1', 'part' => '1']));

    $response->assertOk();
    expect($response->headers->get('Content-Type'))->toBe('application/octet-stream')
        ->and($response->headers->get('Content-Disposition'))->toContain('attachment')->toContain('plan.pdf')
        ->and($response->headers->get('X-Content-Type-Options'))->toBe('nosniff')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');
});

test('dangerous attachments are refused', function (string $filename, string $bytes) {
    fakeAttachmentMessage($filename, $bytes);

    $this->actingAs(attachmentHod())->get(route('mailbox.attachment', ['message' => 'm1', 'part' => '1']))->assertForbidden();
})->with([
    'exe' => ['setup.exe', 'MZ'.str_repeat('0', 50)],
    'double extension' => ['invoice.pdf.exe', 'x'],
    'html' => ['page.html', '<script>alert(1)</script>'],
    'svg' => ['logo.svg', '<svg onload="x()"></svg>'],
    'hta' => ['run.hta', 'x'],
    'lnk' => ['open.lnk', 'x'],
    'iso' => ['disk.iso', 'x'],
    'macro word' => ['report.docm', 'PK'],
    'macro excel' => ['sheet.xlsm', 'PK'],
    'script renamed to pdf' => ['report.pdf', '<html><script>alert(1)</script></html>'],
    'zip holding an exe' => ['files.zip', zipWith('tool.exe')],
    'zip holding a macro project' => ['files.zip', zipWith('word/vbaProject.bin')],
]);

test('a harmless zip is allowed', function () {
    fakeAttachmentMessage('files.zip', zipWith('notes.txt'));

    $this->actingAs(attachmentHod())->get(route('mailbox.attachment', ['message' => 'm1', 'part' => '1']))->assertOk();
});

test('an archive with too many entries or too big when unpacked is refused', function () {
    config(['mailbox.attachments.max_archive_entries' => 0]);

    expect(app(AttachmentGuard::class)->problem('files.zip', zipWith('notes.txt')))->not->toBeNull();

    config(['mailbox.attachments.max_archive_entries' => 10, 'mailbox.attachments.max_unpacked_kb' => 0]);

    expect(app(AttachmentGuard::class)->problem('files.zip', zipWith('notes.txt')))->not->toBeNull();
});

test('a file over the size limit is refused', function () {
    config(['mailbox.attachments.max_kb' => 1]);
    fakeAttachmentMessage('big.pdf', str_repeat('a', 5000));

    $this->actingAs(attachmentHod())->get(route('mailbox.attachment', ['message' => 'm1', 'part' => '1']))->assertForbidden();
});

test('the admin officer cannot download attachments and guests are sent to login', function () {
    fakeAttachmentMessage('plan.pdf', '%PDF-1.4');

    $this->actingAs(createAdminOfficer())->get(route('mailbox.attachment', ['message' => 'm1', 'part' => '1']))->assertForbidden();

    Http::assertNothingSent();
});

test('a guest is redirected', function () {
    $this->get(route('mailbox.attachment', ['message' => 'm1', 'part' => '1']))->assertRedirect();
});

test('a tampered attachment path is rejected before Gmail is called', function () {
    Http::preventStrayRequests();

    $this->actingAs(attachmentHod())->get('/mailbox/messages/m1/attachments/..%2F1')->assertNotFound();
    Http::assertNothingSent();
});

test('the thread view lists attachments and marks blocked ones without a link', function () {
    Http::preventStrayRequests();
    Http::fake([
        'gmail.googleapis.com/gmail/v1/users/me/threads/t1*' => Http::response(['id' => 't1', 'messages' => [[
            'id' => 'm1',
            'labelIds' => [],
            'internalDate' => (string) (now()->getTimestamp() * 1000),
            'payload' => [
                'mimeType' => 'multipart/mixed',
                'headers' => [['name' => 'From', 'value' => 'Ali <ali@example.test>'], ['name' => 'Subject', 'value' => 'Files']],
                'parts' => [
                    ['partId' => '0', 'mimeType' => 'text/plain', 'filename' => '', 'body' => ['data' => b64url('hello')]],
                    ['partId' => '1', 'mimeType' => 'application/pdf', 'filename' => 'plan.pdf', 'body' => ['attachmentId' => 'a1', 'size' => 2048]],
                    ['partId' => '2', 'mimeType' => 'application/x-msdownload', 'filename' => 'tool.exe', 'body' => ['attachmentId' => 'a2', 'size' => 10]],
                ],
            ],
        ]]]),
    ]);

    Livewire::actingAs(attachmentHod())->test(Index::class)
        ->call('openThread', 't1')
        ->assertSee('plan.pdf')
        ->assertSee(route('mailbox.attachment', ['message' => 'm1', 'part' => '1']), false)
        ->assertDontSee(route('mailbox.attachment', ['message' => 'm1', 'part' => '2']), false)
        ->assertSee('This file type is blocked for safety.');
});

test('uploads are checked with the same rules', function (string $name, string $content) {
    Http::preventStrayRequests();

    Livewire::actingAs(attachmentHod())->test(Compose::class)
        ->set('to', 'sara@example.test')
        ->set('subject', 'Files')
        ->set('body', 'See attached.')
        ->set('files', [UploadedFile::fake()->createWithContent($name, $content)])
        ->call('send')
        ->assertHasErrors(['files']);

    Http::assertNothingSent();
})->with([
    'exe' => ['setup.exe', 'MZ'],
    'macro document' => ['sheet.xlsm', 'PK'],
    'html' => ['page.html', '<b>x</b>'],
    'renamed script' => ['report.pdf', '<html><script>x</script></html>'],
    'zip holding an exe' => ['files.zip', zipWith('tool.exe')],
]);

test('names hiding a blocked type behind a stream suffix, a leading dot or the extra extensions are refused', function (string $name) {
    expect(app(AttachmentGuard::class)->nameProblem($name))->not->toBeNull();
})->with(['report.exe:stream', 'a.exe::$DATA', '.exe', 'tool.ps1xml', 'x.msc', 'run.py']);

test('rar, 7z and tar, nested archives are refused for download but still sendable, and the listing offers Gmail', function () {
    $guard = app(AttachmentGuard::class);

    expect($guard->listingProblem('pack.rar', 100))->not->toBeNull()
        ->and($guard->listingProblem('pack.7z', 100))->not->toBeNull()
        ->and($guard->listingProblem('pack.tar', 100))->not->toBeNull()
        ->and($guard->problem('files.zip', zipWith('inner.zip'), forDownload: true))->not->toBeNull()
        ->and($guard->problem('files.zip', zipWith('inner.zip')))->toBeNull()
        ->and($guard->problem('files.zip', zipWith('notes.txt'), forDownload: true))->toBeNull();
});
