<?php

namespace App\Livewire\Attributes;

use Attribute;
use Closure;
use Flux\Flux;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Livewire\Features\SupportAttributes\Attribute as LivewireAttribute;

/**
 * Makes a write action safe to repeat. The component carries a per-form
 * submit token (see HasSubmitToken).
 *
 * When the action starts, an atomic lock is taken on the token, so a second
 * request with the same token while the first is still running is ignored.
 * Only when the action returns successfully (after its work and any
 * transaction have finished) is the token marked as used and replaced, so
 * the same request sent again later is ignored too. If the action throws,
 * fails validation or returns false, the lock is released and the token
 * stays usable, so Retry works.
 */
#[Attribute(Attribute::TARGET_METHOD)]
class IgnoreRepeatedSubmit extends LivewireAttribute
{
    private const REMEMBER_DAYS = 2;

    private const LOCK_SECONDS = 30;

    /**
     * Locks held by the actions running in this process, by component.
     *
     * @var array<int, Lock>
     */
    private static array $held = [];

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
            $returnEarly(false);
            Flux::toast(variant: 'warning', text: __('This was already submitted, so it was not sent again.'));

            return null;
        }

        $lock = Cache::lock($key.':running', self::LOCK_SECONDS);

        if (! $lock->get()) {
            $returnEarly(false);
            Flux::toast(variant: 'warning', text: __('This is already being submitted. Please wait a moment.'));

            return null;
        }

        self::$held[spl_object_id($component)] = $lock;

        return function (mixed $result = null) use ($key, $component, $lock): void {
            unset(self::$held[spl_object_id($component)]);

            if ($result !== false) {
                Cache::put($key, true, now()->addDays(self::REMEMBER_DAYS));
                $component->submitToken = (string) Str::uuid();
            }

            $lock->release();
        };
    }

    /**
     * Frees the lock of an action that threw, so the same token can be
     * submitted again.
     */
    public static function releaseFor(object $component): void
    {
        $id = spl_object_id($component);

        if (isset(self::$held[$id])) {
            self::$held[$id]->release();
            unset(self::$held[$id]);
        }
    }
}
