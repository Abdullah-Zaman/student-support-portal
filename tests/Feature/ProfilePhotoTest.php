<?php

use App\Actions\Profile\UpdateProfilePhoto;
use App\Livewire\Settings\ProfilePhoto;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
    Storage::fake('local');
});

function storePhotoFor(User $user): User
{
    app(UpdateProfilePhoto::class)->store($user, UploadedFile::fake()->image('me.png', 600, 400));

    return $user->refresh();
}

/**
 * A real JPEG padded past the 2 MB limit.
 */
function oversizedJpeg(): UploadedFile
{
    ob_start();
    imagejpeg(imagecreatetruecolor(200, 200));

    return UploadedFile::fake()->createWithContent('big.jpg', ob_get_clean().str_repeat("\0", 2 * 1024 * 1024 + 1));
}

test('a valid upload is stored as a 256x256 jpeg under a random name', function () {
    $user = createStudentUser();

    Livewire::actingAs($user)->test(ProfilePhoto::class)
        ->set('photo', UploadedFile::fake()->image('holiday.png', 600, 400))
        ->call('save')
        ->assertHasNoErrors();

    $user->refresh();
    expect($user->avatar_path)->toStartWith('avatars/')->not->toContain('holiday');

    $info = getimagesizefromstring(Storage::disk('local')->get($user->avatar_path));
    expect($info[0])->toBe(256)
        ->and($info[1])->toBe(256)
        ->and($info[2])->toBe(IMAGETYPE_JPEG);

    $this->assertDatabaseHas('activity_log', ['description' => 'profile photo uploaded', 'causer_id' => $user->id]);
});

test('the photo is saved as soon as the upload finishes, without a second click', function () {
    Livewire::actingAs(createStudentUser())->test(ProfilePhoto::class)
        ->assertSeeHtml('x-on:livewire-upload-finish="uploading = false; $wire.save()"')
        ->assertDontSeeHtml('data-test="profile-photo-save"');
});

test('the card checks the size in the browser and explains failed uploads', function () {
    Livewire::actingAs(createStudentUser())->test(ProfilePhoto::class)
        ->assertSeeHtml('maxBytes: '.(ProfilePhoto::MAX_KILOBYTES * 1024))
        ->assertSee('The photo must not be larger than 2 MB.')
        ->assertSee('The photo could not be uploaded. It may be too large, or the connection was lost. Try a smaller image.')
        ->assertSeeHtml('data-test="profile-photo-client-error"');
});

test('the server error for a photo that is too large is shown on the card', function () {
    Livewire::actingAs(createStudentUser())->test(ProfilePhoto::class)
        ->set('photo', oversizedJpeg())
        ->call('save')
        ->assertSee('The photo must not be larger than 2 MB.')
        ->assertSeeHtml('data-test="profile-photo-error"');
});

test('a non-image file with an image extension is refused', function () {
    $user = createStudentUser();

    Livewire::actingAs($user)->test(ProfilePhoto::class)
        ->set('photo', UploadedFile::fake()->createWithContent('photo.jpg', 'this is plain text, not an image'))
        ->call('save')
        ->assertHasErrors('photo');

    expect($user->refresh()->avatar_path)->toBeNull();
});

test('a photo over 2 MB is refused', function () {
    $user = createStudentUser();

    Livewire::actingAs($user)->test(ProfilePhoto::class)
        ->set('photo', oversizedJpeg())
        ->call('save')
        ->assertHasErrors('photo');

    expect($user->refresh()->avatar_path)->toBeNull();
});

test('replacing a photo deletes the old file', function () {
    $user = storePhotoFor(createStudentUser());
    $oldPath = $user->avatar_path;

    Livewire::actingAs($user)->test(ProfilePhoto::class)
        ->set('photo', UploadedFile::fake()->image('new.jpg', 300, 300))
        ->call('save')
        ->assertHasNoErrors();

    $user->refresh();
    expect($user->avatar_path)->not->toBe($oldPath);
    Storage::disk('local')->assertMissing($oldPath);
    Storage::disk('local')->assertExists($user->avatar_path);
});

test('removing a photo deletes the file and goes back to initials', function () {
    $user = storePhotoFor(createStudentUser());
    $path = $user->avatar_path;

    Livewire::actingAs($user)->test(ProfilePhoto::class)->call('remove');

    $user->refresh();
    expect($user->avatar_path)->toBeNull()->and($user->avatarUrl())->toBeNull();
    Storage::disk('local')->assertMissing($path);
    $this->assertDatabaseHas('activity_log', ['description' => 'profile photo removed', 'causer_id' => $user->id]);
});

test('photo uploads are rate limited per user', function () {
    $user = createStudentUser();

    foreach (range(1, 10) as $attempt) {
        RateLimiter::hit('profile-photo:'.$user->id, 3600);
    }

    Livewire::actingAs($user)->test(ProfilePhoto::class)
        ->set('photo', UploadedFile::fake()->image('me.png'))
        ->call('save')
        ->assertHasErrors('photo');

    expect($user->refresh()->avatar_path)->toBeNull();
});

test('students can load their own photo', function () {
    $student = storePhotoFor(createStudentUser());

    $this->actingAs($student)->get($student->avatarUrl())
        ->assertOk()
        ->assertHeader('content-type', 'image/jpeg')
        ->assertHeader('cache-control', 'max-age=86400, private');
});

test('another student cannot load a student photo', function () {
    $owner = storePhotoFor(createStudentUser());

    $this->actingAs(createStudentUser($owner->department))->get($owner->avatarUrl())
        ->assertForbidden();
});

test('staff of another department cannot load a student photo', function () {
    $owner = storePhotoFor(createStudentUser());

    $this->actingAs(createAdminOfficer())->get($owner->avatarUrl())
        ->assertForbidden();
});

test('an hod without a forwarded application cannot load a student photo', function () {
    $owner = storePhotoFor(createStudentUser());

    $this->actingAs(createHod($owner->department))->get($owner->avatarUrl())
        ->assertForbidden();
});

test('staff of the same department and the super admin can load a student photo', function () {
    $owner = storePhotoFor(createStudentUser());

    $this->actingAs(createAdminOfficer($owner->department))->get($owner->avatarUrl())->assertOk();
    $this->actingAs(createSuperAdmin())->get($owner->avatarUrl())->assertOk();
});

test('any logged-in user can load a staff photo', function () {
    $admin = storePhotoFor(createAdminOfficer());

    $this->actingAs(createStudentUser())->get($admin->avatarUrl())->assertOk();
    $this->actingAs(createAdminOfficer())->get($admin->avatarUrl())->assertOk();
});

test('guests cannot load any photo', function () {
    $student = storePhotoFor(createStudentUser());
    $admin = storePhotoFor(createAdminOfficer());

    $this->get($student->avatarUrl())->assertRedirect(route('login'));
    $this->get($admin->avatarUrl())->assertRedirect(route('login'));
});
