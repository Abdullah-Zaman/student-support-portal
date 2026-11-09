<?php

use App\Enums\ApplicationStatus;
use App\Models\Application;
use App\Models\Department;
use App\Models\SupportRequest;
use App\Models\SupportRequestMessage;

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

    $request = SupportRequest::factory()->create(['reporter_id' => $admin->id]);
    SupportRequestMessage::factory()->create(['support_request_id' => $request->id, 'sender_id' => $admin->id]);

    $this->actingAs(createSuperAdmin())->get(route('super-admin.dashboard'))
        ->assertOk()
        ->assertSeeHtml('data-sidebar-count');
});

test('the admin dashboard banner shows a middle dot, not an escaped entity', function () {
    $admin = createAdminOfficer(Department::factory()->create(['name' => 'Software Engineering']));

    $this->actingAs($admin)->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Admin Officer · Software Engineering', false)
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

test('the admin Applications item shows a count of new applications and hides it at zero', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);

    $this->actingAs($admin)->get(route('admin.closed'))
        ->assertOk()
        ->assertDontSeeHtml('data-sidebar-count');

    Application::factory()->create([
        'department_id' => $department->id,
        'status' => ApplicationStatus::Submitted,
    ]);

    $this->actingAs($admin)->get(route('admin.closed'))
        ->assertOk()
        ->assertSeeHtml('data-sidebar-count');
});

test('the banner spells out Head of Department and the Dean faculty, and the HOD menu has no short pill', function () {
    $department = Department::factory()->create(['name' => 'Software Engineering']);
    $hod = createHod($department);

    $html = $this->actingAs($hod)->get(route('hod.dashboard'))->assertOk()
        ->assertSeeInOrder(['Head of Department', 'Software Engineering'])
        ->getContent();

    expect($html)->not->toContain('>HOD<');

    $dean = createDean();

    $this->actingAs($dean)->get(route('dean.dashboard'))->assertOk()
        ->assertSeeInOrder(['Dean', $dean->faculty->name]);
});

test('detail pages link back to their parent list while top-level pages do not', function () {
    $department = Department::factory()->create();
    $admin = createAdminOfficer($department);

    $this->actingAs($admin)->get(route('admin.applications.index'))->assertOk()
        ->assertDontSeeHtml('data-test="back-link"');

    $this->actingAs($admin)->get(route('support.create'))->assertOk()
        ->assertSee('Back to Help &amp; Support', false);
});
