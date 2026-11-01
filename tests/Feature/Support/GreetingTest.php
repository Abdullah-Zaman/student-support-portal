<?php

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
