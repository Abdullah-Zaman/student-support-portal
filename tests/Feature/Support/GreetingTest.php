<?php

use App\Models\User;
use App\Support\Greeting;
use Illuminate\Support\Carbon;

it('picks the greeting by hour of day', function (string $time, string $expected) {
    expect(Greeting::for(Carbon::parse("2026-11-02 {$time}", 'Asia/Karachi')))->toBe($expected);
})->with([
    ['00:46', 'Hello'],
    ['04:59', 'Hello'],
    ['05:00', 'Good morning'],
    ['11:59', 'Good morning'],
    ['12:00', 'Good afternoon'],
    ['16:59', 'Good afternoon'],
    ['17:00', 'Good evening'],
    ['20:59', 'Good evening'],
    ['21:00', 'Hello'],
]);

beforeEach(function () {
    createRoles();
});

it('greets by first name or falls back to the role label', function (string $name, string $role, string $expected) {
    $user = User::factory()->create(['name' => $name]);
    $user->assignRole($role);

    expect(Greeting::displayName($user))->toBe($expected);
})->with([
    'real name' => ['Zeeshan Ahmed', 'admin_officer', 'Zeeshan'],
    'doctor title' => ['Dr. Aqeel Ahmed Khan', 'hod', 'Dr. Khan'],
    'professor title' => ['Prof Sara Malik', 'dean', 'Prof Malik'],
    'empty name' => ['', 'admin_officer', 'Admin Officer'],
    'role word in name' => ['SE Admin Officer', 'admin_officer', 'Admin Officer'],
    'dean' => ['Dean', 'dean', 'Dean'],
    'head of department' => ['Head of Department', 'hod', 'HOD'],
    'super admin' => ['Super Admin', 'super_admin', 'Super Admin'],
]);

it('builds the full greeting line for a staff member', function () {
    $user = User::factory()->create(['name' => 'Zeeshan Ahmed']);
    $user->assignRole('admin_officer');

    expect(Greeting::forUser($user, Carbon::parse('2026-11-02 18:00', 'Asia/Karachi')))->toBe('Good evening, Zeeshan');
});

it('uses the greet me as name when it is set', function () {
    $user = User::factory()->create(['name' => 'Aqeel Ahmed Khan', 'greet_as' => 'Dr. Aqeel']);
    $user->assignRole('hod');

    expect(Greeting::displayName($user))->toBe('Dr. Aqeel');
});
