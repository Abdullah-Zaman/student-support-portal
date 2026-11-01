<?php

use App\Livewire\Notifications\SidebarCount;
use App\Models\Department;
use App\Models\User;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    createRoles();
});

function giveUnreadNotifications(User $user, int $count): void
{
    foreach (range(1, $count) as $ignored) {
        $user->notifications()->create([
            'id' => (string) Str::uuid(),
            'type' => 'test',
            'data' => ['message' => 'Hello', 'url' => '/'],
        ]);
    }
}

test('the sidebar count shows only the unread notifications of the signed-in user', function () {
    $admin = createAdminOfficer(Department::factory()->create());
    $other = createStudentUser();

    giveUnreadNotifications($admin, 3);
    $admin->notifications()->first()->markAsRead();
    giveUnreadNotifications($other, 7);

    Livewire::actingAs($admin)->test(SidebarCount::class)
        ->assertSet('unreadCount', 2)
        ->assertSeeHtml('data-sidebar-count')
        ->assertSee('2');
});

test('the sidebar count is hidden when nothing is unread', function () {
    $admin = createAdminOfficer(Department::factory()->create());

    Livewire::actingAs($admin)->test(SidebarCount::class)
        ->assertSet('unreadCount', 0)
        ->assertDontSeeHtml('data-sidebar-count');
});

test('the sidebar count is capped at 99+', function () {
    $admin = createAdminOfficer(Department::factory()->create());
    giveUnreadNotifications($admin, 100);

    Livewire::actingAs($admin)->test(SidebarCount::class)
        ->assertSee('99+');
});

test('the sidebar count refreshes when notifications are marked as read', function () {
    $admin = createAdminOfficer(Department::factory()->create());
    giveUnreadNotifications($admin, 2);

    Livewire::actingAs($admin)->test(SidebarCount::class)
        ->assertSet('unreadCount', 2)
        ->tap(fn () => $admin->unreadNotifications->markAsRead())
        ->dispatch('notifications-updated')
        ->assertSet('unreadCount', 0);
});
