<?php

use App\Actions\Support\CreateSupportRequest;
use App\Enums\SupportRequestStatus;
use App\Livewire\Notifications\Bell;
use App\Livewire\SuperAdmin\Support\Show as AdminShow;
use App\Livewire\Support\ReplyPopup;
use App\Livewire\Support\Show as StaffShow;
use App\Livewire\Support\SidebarCount;
use App\Models\Department;
use App\Models\SupportRequest;
use App\Models\SupportRequestMessage;
use App\Notifications\SupportRequestCreated;
use App\Notifications\SupportRequestReplied;
use App\Notifications\SupportRequestUpdated;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

test('a Super Admin reply reaches the staff member as a bell entry, a sidebar badge and a dashboard popup', function () {
    $superAdmin = createSuperAdmin();
    $reporter = createAdminOfficer(Department::factory()->create());
    $request = SupportRequest::factory()->create(['reporter_id' => $reporter->id, 'subject' => 'Printer']);

    Livewire::actingAs($superAdmin)->test(AdminShow::class, ['supportRequest' => $request])
        ->set('reply', 'Try again now.')->call('sendReply');

    expect($reporter->unreadNotifications()->count())->toBe(1);
    Livewire::actingAs($reporter)->test(Bell::class)->assertSet('variant', 'dark')->assertSee('1');
    Livewire::actingAs($reporter)->test(SidebarCount::class, ['label' => 'Help & Support'])->assertSee('data-sidebar-count', false);
    $this->actingAs($reporter)->get(route('admin.dashboard'))->assertSeeLivewire(ReplyPopup::class);
    Livewire::actingAs($reporter)->test(ReplyPopup::class)->assertSee('Try again now.')->assertSee('Mark as read');
});

test('reply boxes are emptied after a send and keep the text when sending fails', function () {
    $superAdmin = createSuperAdmin();
    $reporter = createAdminOfficer(Department::factory()->create());
    $request = SupportRequest::factory()->create(['reporter_id' => $reporter->id]);

    Livewire::actingAs($superAdmin)->test(AdminShow::class, ['supportRequest' => $request])
        ->set('reply', 'On it.')->call('sendReply')->assertSet('reply', '')->assertSee('On it.');

    Livewire::actingAs($reporter)->test(StaffShow::class, ['supportRequest' => $request])
        ->set('reply', str_repeat('a', 2001))->call('sendReply')->assertHasErrors('reply')->assertSet('reply', str_repeat('a', 2001))
        ->set('reply', 'Thanks.')->call('sendReply')->assertSet('reply', '')->assertSee('Thanks.');
});

test('marking as read clears the badge and the bell and shows Seen to the sender', function () {
    $superAdmin = createSuperAdmin();
    $reporter = createHod(Department::factory()->create());
    $request = SupportRequest::factory()->create(['reporter_id' => $reporter->id]);
    Livewire::actingAs($superAdmin)->test(AdminShow::class, ['supportRequest' => $request])->set('reply', 'Hello')->call('sendReply');

    Livewire::actingAs($reporter)->test(ReplyPopup::class)->call('markAsRead')->assertDontSee('Mark as read');

    expect(SupportRequestMessage::query()->unreadFor($reporter)->count())->toBe(0)
        ->and($reporter->unreadNotifications()->count())->toBe(0);
    Livewire::actingAs($superAdmin)->test(AdminShow::class, ['supportRequest' => $request])->assertSee('Seen');
});

test('opening the request marks the replies as read', function () {
    $reporter = createHod(Department::factory()->create());
    $request = SupportRequest::factory()->create(['reporter_id' => $reporter->id]);
    SupportRequestMessage::factory()->create(['support_request_id' => $request->id, 'sender_id' => createSuperAdmin()->id]);

    Livewire::actingAs($reporter)->test(StaffShow::class, ['supportRequest' => $request]);

    expect(SupportRequestMessage::query()->unreadFor($reporter)->count())->toBe(0);
});

test('a staff reply from the popup reaches the Super Admin and marks the reply read', function () {
    $superAdmin = createSuperAdmin();
    $reporter = createDean(Department::factory()->create()->faculty);
    $request = SupportRequest::factory()->create(['reporter_id' => $reporter->id]);
    SupportRequestMessage::factory()->create(['support_request_id' => $request->id, 'sender_id' => $superAdmin->id]);

    Livewire::actingAs($reporter)->test(ReplyPopup::class)->set('reply', 'Thanks, done.')->call('sendReply')->assertDontSee('Thanks, done.');

    expect($request->messages()->where('sender_id', $reporter->id)->value('body'))->toBe('Thanks, done.')
        ->and($superAdmin->unreadNotifications()->where('type', SupportRequestReplied::class)->count())->toBe(1);
    Livewire::actingAs($superAdmin)->test(SidebarCount::class, ['label' => 'Support requests'])->assertSee('data-sidebar-count', false);
    Livewire::actingAs($superAdmin)->test(ReplyPopup::class)->assertSee('Thanks, done.');
});

test('a staff member never sees or marks another reporter\'s replies', function () {
    $other = createHod(Department::factory()->create());
    $stranger = createAdminOfficer(Department::factory()->create());
    $request = SupportRequest::factory()->create(['reporter_id' => $other->id]);
    SupportRequestMessage::factory()->create(['support_request_id' => $request->id, 'sender_id' => createSuperAdmin()->id]);

    Livewire::actingAs($stranger)->test(ReplyPopup::class)->assertDontSee('Mark as read');
    Livewire::actingAs($stranger)->test(StaffShow::class, ['supportRequest' => $request])->assertForbidden();
    expect(SupportRequestMessage::query()->unreadFor($other)->count())->toBe(1);
});

test('the new request email names no subject or message and the notification still reaches the bell', function () {
    Notification::fake();
    $superAdmin = createSuperAdmin();
    $reporter = createAdminOfficer(Department::factory()->create());

    app(CreateSupportRequest::class)->handle($reporter, ['category' => 'system_problem', 'subject' => 'Student SU92 fee', 'message' => 'Private detail']);

    Notification::assertSentTo($superAdmin, SupportRequestCreated::class, function (SupportRequestCreated $notification) use ($superAdmin) {
        $mail = $notification->toMail($superAdmin);
        $text = implode(' ', array_map('strval', $mail->introLines));

        return in_array('mail', $notification->via($superAdmin), true)
            && ! str_contains($text, 'SU92')
            && ! str_contains($text, 'Private detail');
    });
    expect(SupportRequestUpdated::REPLIED)->toBe('replied');
});

test('resolving a request that already has replies works with lazy loading prevented', function () {
    Model::preventLazyLoading();
    $superAdmin = createSuperAdmin();
    $reporter = createAdminOfficer(Department::factory()->create());
    $request = SupportRequest::factory()->create(['reporter_id' => $reporter->id]);
    $request->messages()->create(['sender_id' => $reporter->id, 'body' => 'Still broken.']);

    Livewire::actingAs($superAdmin)->test(AdminShow::class, ['supportRequest' => $request])
        ->call('markInProgress')
        ->set('resolutionNote', 'Fixed.')
        ->call('resolve')
        ->assertHasNoErrors()
        ->assertSee('Still broken.');

    expect($request->refresh()->status)->toBe(SupportRequestStatus::Resolved);
});
