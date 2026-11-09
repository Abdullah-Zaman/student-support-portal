<?php

use App\Models\User;
use Illuminate\Support\Facades\Route;

test('branded error pages show a next step and no technical details', function (int $status, string $text) {
    Route::get("/_test-error/{$status}", fn () => abort($status));

    $this->get("/_test-error/{$status}")
        ->assertStatus($status)
        ->assertSee($text)
        ->assertSee('Go to login')
        ->assertDontSee('Stack trace')
        ->assertDontSee('Exception');
})->with([
    [403, 'Access denied'],
    [404, 'Page not found'],
    [419, 'Page expired'],
    [429, 'Too many attempts'],
    [500, 'Something went wrong'],
    [503, 'Back soon'],
]);

test('logged in users are sent back to their dashboard from an error page', function () {
    $this->actingAs(User::factory()->create());

    $this->get('/missing-page-xyz')
        ->assertNotFound()
        ->assertSee('Go to my dashboard');
});
