<?php

namespace App\Http\Middleware;

use App\Support\OnboardingRequirements;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Keeps a student on the onboarding page until the requirements that are
 * switched on (ID card, profile photo, section) are met. Also a Livewire
 * persistent middleware, so direct update calls are blocked too.
 */
class RequireOnboarding
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user !== null && OnboardingRequirements::pendingFor($user) !== []) {
            return redirect()->route('student.onboarding');
        }

        return $next($request);
    }
}
