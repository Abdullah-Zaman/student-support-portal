<?php

namespace App\Http\Controllers;

use App\Models\StudentVerification;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

class StudentVerificationCardController extends Controller
{
    public function show(StudentVerification $verification): StreamedResponse
    {
        Gate::authorize('viewCard', $verification);

        abort_unless($verification->hasCardFile(), 404);

        return Storage::disk('local')->response($verification->card_path, null, [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}
