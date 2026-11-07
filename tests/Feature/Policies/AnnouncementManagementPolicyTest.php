<?php

use App\Models\Announcement;
use App\Models\Department;
use App\Models\Faculty;

beforeEach(function () {
    createRoles();
});

test('admin officer, hod and dean can create announcements but a super admin and a student cannot', function () {
    $department = Department::factory()->create();

    expect(createAdminOfficer($department)->can('create', Announcement::class))->toBeTrue();
    expect(createHod($department)->can('create', Announcement::class))->toBeTrue();
    expect(createDean()->can('create', Announcement::class))->toBeTrue();
    expect(createSuperAdmin()->can('create', Announcement::class))->toBeFalse();
    expect(createStudentUser($department)->can('create', Announcement::class))->toBeFalse();
});

test('a hod edits only their own announcements in their own department', function () {
    $own = Department::factory()->create();
    $other = Department::factory()->create();
    $hod = createHod($own);
    $colleague = createAdminOfficer($own);

    expect($hod->can('update', Announcement::factory()->create(['department_id' => $own->id, 'created_by' => $hod->id])))->toBeTrue();
    expect($hod->can('update', Announcement::factory()->create(['department_id' => $own->id, 'created_by' => $colleague->id])))->toBeFalse();
    expect($hod->can('update', Announcement::factory()->create(['department_id' => $other->id, 'created_by' => $hod->id])))->toBeFalse();
    expect(createSuperAdmin()->can('update', Announcement::factory()->create(['department_id' => $other->id])))->toBeFalse();
});

test('a dean sees announcements of their faculty and edits only their own', function () {
    $faculty = Faculty::factory()->create();
    $inside = Department::factory()->create(['faculty_id' => $faculty->id]);
    $outside = Department::factory()->create();
    $dean = createDean($faculty);
    $hod = createHod($inside);

    $byHod = Announcement::factory()->create(['department_id' => $inside->id, 'created_by' => $hod->id]);
    $byDean = Announcement::factory()->create(['department_id' => $inside->id, 'created_by' => $dean->id]);
    $elsewhere = Announcement::factory()->create(['department_id' => $outside->id, 'created_by' => $dean->id]);

    expect($dean->can('create', Announcement::class))->toBeTrue();
    expect($dean->can('view', $byHod))->toBeTrue();
    expect($dean->can('update', $byHod))->toBeFalse();
    expect($dean->can('update', $byDean))->toBeTrue();
    expect($dean->can('view', $elsewhere))->toBeFalse();
    expect($dean->can('update', $elsewhere))->toBeFalse();
});

test('a student cannot update an announcement', function () {
    $department = Department::factory()->create();
    $announcement = Announcement::factory()->create(['department_id' => $department->id]);

    expect(createStudentUser($department)->can('update', $announcement))->toBeFalse();
});
