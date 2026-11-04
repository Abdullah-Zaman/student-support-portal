<?php

namespace App\Concerns;

use App\Actions\Forwarding\ForwardApplication;
use App\Enums\ForwardTarget;
use App\Models\Office;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Computed;

/**
 * What the recipient picker offers the signed-in staff member on the
 * component's application (a public Application $application property).
 */
trait ProvidesRecipientChoices
{
    /**
     * Each target this user may forward to, with the reason it is
     * unavailable right now (no active HOD/Dean, no Registrar email) or
     * null when it is available.
     *
     * @return array<string, string|null>
     */
    #[Computed]
    public function forwardOptions(): array
    {
        $user = Auth::user();
        $role = $user->staffRole();

        if ($role === null) {
            return [];
        }

        $forwardApplication = app(ForwardApplication::class);
        $options = [];

        foreach (ForwardTarget::allowedFrom($role) as $target) {
            if ($user->can('forward', [$this->application, $target])) {
                $options[$target->value] = $forwardApplication->unavailableReason($this->application, $target, $user);
            }
        }

        return $options;
    }

    /**
     * Active offices this user may see, with their active contacts; an
     * office without contacts is still listed but cannot be chosen.
     *
     * @return Collection<int, Office>
     */
    #[Computed]
    public function forwardOffices(): Collection
    {
        return Office::query()
            ->selectableBy(Auth::user(), $this->application->department_id)
            ->with(['contacts' => fn ($query) => $query->where('is_active', true)->orderBy('name')])
            ->orderBy('name')
            ->get();
    }
}
