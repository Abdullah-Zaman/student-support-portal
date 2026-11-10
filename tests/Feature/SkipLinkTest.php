<?php

use App\Models\Department;

beforeEach(function () {
    createRoles();
});

it('offers a skip link that targets the main content on guest pages', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Skip to main content')
        ->assertSeeHtml('href="#main-content"')
        ->assertSeeHtml('id="main-content"');
});

it('offers a skip link on the student layout', function () {
    $this->actingAs(createStudentUser())
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertSee('Skip to main content')
        ->assertSeeHtml('id="main-content"');
});

it('offers a skip link on the staff layout', function () {
    $this->actingAs(createAdminOfficer(Department::factory()->create()))
        ->get(route('admin.dashboard'))
        ->assertOk()
        ->assertSee('Skip to main content')
        ->assertSeeHtml('id="main-content"');
});
