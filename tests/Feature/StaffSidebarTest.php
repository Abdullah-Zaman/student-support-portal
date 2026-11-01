<?php

use App\Models\Department;
use App\Models\SupportRequest;

beforeEach(function () {
    createRoles();
});

test('every staff role renders the shared count badge and no red badge in the sidebar', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);
    $hod = createHod($department);
    $dean = createDean();

    foreach ([
        [$admin, 'admin.dashboard'],
        [$hod, 'hod.dashboard'],
        [$dean, 'dean.dashboard'],
    ] as [$user, $route]) {
        $html = $this->actingAs($user)->get(route($route))->assertOk()->getContent();

        expect(str($html)->between('<ui-sidebar', '</ui-sidebar>')->toString())->not->toContain('bg-red-600');
    }

    SupportRequest::factory()->create(['reporter_id' => $admin->id]);

    $this->actingAs(createSuperAdmin())->get(route('super-admin.dashboard'))
        ->assertOk()
        ->assertSeeHtml('data-sidebar-count');
});

test('the admin dashboard subtitle shows a middle dot, not an escaped entity', function () {
    $admin = createAdminOfficer(Department::factory()->create(['name' => 'Software Engineering']));

    $this->actingAs($admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Software Engineering · '.now()->format('l, j F Y'), false)
        ->assertDontSee('&amp;middot;', false);
});

test('the user menu has the role, profile link and a working sign out form', function () {
    $hod = createHod();

    $this->actingAs($hod)->get(route('hod.dashboard'))
        ->assertOk()
        ->assertSeeHtml('aria-haspopup="menu"')
        ->assertSeeHtml('action="'.route('logout').'"')
        ->assertSeeHtml('data-test="logout-button"')
        ->assertSee('Sign out')
        ->assertSeeHtml(route('profile.edit'));

    $this->post(route('logout'))->assertRedirect();
    $this->assertGuest();
});
