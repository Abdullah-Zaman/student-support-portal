<?php

use App\Http\Middleware\ConfirmPasswordWhenSet;
use App\Http\Middleware\RequireOnboarding;
use App\Livewire\Settings\Profile;
use App\Livewire\Settings\Security;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth', RequireOnboarding::class])->group(function () {
    Route::redirect('settings', 'settings/profile');

    Route::livewire('settings/profile', Profile::class)->name('profile.edit');
});

Route::middleware(['auth', 'verified', RequireOnboarding::class])->group(function () {
    Route::livewire('settings/security', Security::class)
        ->middleware([
            ConfirmPasswordWhenSet::class,
        ])
        ->name('security.edit');
});
