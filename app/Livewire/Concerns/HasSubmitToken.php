<?php

namespace App\Livewire\Concerns;

use Illuminate\Support\Str;

/**
 * Gives a component the submit token that the IgnoreRepeatedSubmit
 * attribute checks on its write actions.
 */
trait HasSubmitToken
{
    public string $submitToken = '';

    public function mountHasSubmitToken(): void
    {
        $this->submitToken = (string) Str::uuid();
    }
}
