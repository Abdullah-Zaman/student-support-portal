<?php

use Illuminate\Support\Facades\DB;

test('perf seed refuses to run in production', function () {
    app()->detectEnvironment(fn () => 'production');

    $this->artisan('perf:seed')
        ->expectsOutputToContain('refuses to run in production')
        ->assertFailed();
});

test('perf seed refuses a connection that is not MySQL, before touching any database', function () {
    $tablesBefore = DB::select("select name from sqlite_master where type = 'table'");

    $this->artisan('perf:seed')
        ->expectsOutputToContain('needs the MySQL connection')
        ->assertFailed();

    expect(DB::select("select name from sqlite_master where type = 'table'"))->toEqual($tablesBefore);
});

test('perf seed refuses when the main connection already points at the perf database', function () {
    config([
        'database.connections.'.config('database.default').'.driver' => 'mysql',
        'database.connections.'.config('database.default').'.database' => 'student_support_portal_perf',
    ]);

    $this->artisan('perf:seed')
        ->expectsOutputToContain('already points at the perf database')
        ->assertFailed();
});
