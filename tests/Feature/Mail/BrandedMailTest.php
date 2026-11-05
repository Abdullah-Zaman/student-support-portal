<?php

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;

test('the verification email carries the Superior branding and no Reply-To', function () {
    $user = User::factory()->create();

    $message = (new VerifyEmail)->toMail($user);

    expect($message->subject)->toBe('[SE Student Support] Verify your email');
    expect($message->replyTo)->toBeEmpty();
    expect($message->outroLines)->toContain('Superior University, SE Department. This is an automated email, please do not reply. For any query, log in to the portal.');
});

test('the password reset email carries the Superior branding and no Reply-To', function () {
    $user = User::factory()->create();

    $message = (new ResetPassword('test-token'))->toMail($user);

    expect($message->subject)->toBe('[SE Student Support] Reset your password');
    expect($message->replyTo)->toBeEmpty();
    expect($message->outroLines)->toContain('Superior University, SE Department. This is an automated email, please do not reply. For any query, log in to the portal.');
});
