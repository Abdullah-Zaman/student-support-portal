<?php

namespace App\Http\Controllers\Student;

use App\Actions\Applications\ReopenApplication;
use App\Http\Controllers\Controller;
use App\Http\Requests\ReopenApplicationRequest;
use App\Models\Application;
use Illuminate\Http\RedirectResponse;

class ReopenApplicationController extends Controller
{
    public function __invoke(ReopenApplicationRequest $request, Application $application, ReopenApplication $reopenApplication): RedirectResponse
    {
        $reopenApplication->handle($application, $request->user(), null, trim((string) $request->validated('message')));

        return redirect()
            ->route('student.applications.show', $application)
            ->with('status', __('Your application was reopened and is under review again.'));
    }
}
