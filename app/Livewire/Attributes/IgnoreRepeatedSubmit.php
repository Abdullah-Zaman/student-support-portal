<?php

namespace App\Livewire\Attributes;

use Attribute;
use Closure;
use Flux\Flux;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Features\SupportAttributes\Attribute as LivewireAttribute;

/**
 * Makes a write action safe to repeat. The component carries a per-form
 * submit token (see HasSubmitToken). Once the action has finished
 * successfully the token is used up and replaced, so the same request sent
 * again (a double click, or Retry after a lost response) is ignored
 * instead of writing, notifying or emailing a second time. A request that
 * failed validation or threw an error does not use the token up, so it can
 * still be retried.
 */
#[Attribute(Attribute::TARGET_METHOD)]
class IgnoreRepeatedSubmit extends LivewireAttribute
{
    private const REMEMBER_DAYS = 2;

    /**
     * @param  array<int, mixed>  $parameters
     */
    public function call(array $parameters, Closure $returnEarly): ?Closure
    {
        $component = $this->component;
        $token = $component->submitToken ?? '';

        if (! is_string($token) || $token === '') {
            return null;
        }

        $key = 'submitted:'.Auth::id().':'.$token;

        if (Cache::has($key)) {
            $component->submitToken = (string) Str::uuid();
            $returnEarly();
            Flux::toast(variant: 'warning', text: __('This was already submitted, so it was not sent again.'));

            return null;
        }

        return function () use ($key, $component): void {
            Cache::put($key, true, now()->addDays(self::REMEMBER_DAYS));
            $component->submitToken = (string) Str::uuid();
        };
    }
}
