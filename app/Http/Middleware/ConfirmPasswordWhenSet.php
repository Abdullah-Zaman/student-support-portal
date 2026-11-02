<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Auth\Middleware\RequirePassword;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Asks for the password before sensitive settings, except for accounts
 * that never set one (students who registered with Google).
 */
class ConfirmPasswordWhenSet
{
    public function __construct(private RequirePassword $requirePassword) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ! $user->has_password) {
            return $next($request);
        }

        return $this->requirePassword->handle($request, $next);
    }
}
