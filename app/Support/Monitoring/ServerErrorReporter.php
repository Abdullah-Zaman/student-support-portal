<?php

namespace App\Support\Monitoring;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use Illuminate\Support\Facades\Route;
use Throwable;

/**
 * Records an unhandled exception (a 500) as an alert. Only the exception
 * class, the file and line and the route name are stored: never the
 * message, which can contain a query or request data.
 */
class ServerErrorReporter
{
    public static function report(Throwable $exception): void
    {
        try {
            ErrorCounter::hit();

            $class = class_basename($exception);
            $location = basename($exception->getFile()).':'.$exception->getLine();
            $where = self::where();

            Alerts::raise(
                AlertType::ServerError,
                AlertSeverity::Critical,
                get_class($exception).'@'.$exception->getFile().':'.$exception->getLine(),
                "{$class} at {$location} on {$where}.",
            );
        } catch (Throwable) {
            // Never let monitoring break the error handler.
        }
    }

    /**
     * The route name for a web request, or the artisan command for console
     * work such as scheduled jobs, which never have a route. Only the
     * command name and its --options are kept, never argument values.
     */
    public static function where(): string
    {
        $route = Route::currentRouteName();

        if ($route !== null) {
            return $route;
        }

        if (! app()->runningInConsole()) {
            return 'an unnamed route';
        }

        $argv = $_SERVER['argv'] ?? [];
        $command = is_string($argv[1] ?? null) ? $argv[1] : null;

        if ($command === null || ! preg_match('/^[a-z][\w:-]*$/i', $command)) {
            return 'a console command';
        }

        $options = array_filter(
            array_slice($argv, 2),
            fn (mixed $part): bool => is_string($part) && preg_match('/^--[a-z][\w-]*$/i', $part) === 1,
        );

        return trim("command {$command} ".implode(' ', $options));
    }
}
