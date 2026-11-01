<?php

namespace App\Support;

use Carbon\CarbonInterface;

class Greeting
{
    /**
     * Time-of-day greeting for the given moment (defaults to now in the app timezone).
     */
    public static function for(?CarbonInterface $moment = null): string
    {
        $hour = ($moment ?? now())->hour;

        return match (true) {
            $hour >= 5 && $hour < 12 => __('Good morning'),
            $hour >= 12 && $hour < 17 => __('Good afternoon'),
            $hour >= 17 && $hour < 21 => __('Good evening'),
            default => __('Hello'),
        };
    }
}
