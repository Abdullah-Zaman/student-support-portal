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
            $route = Route::currentRouteName() ?? 'unknown route';

            Alerts::raise(
                AlertType::ServerError,
                AlertSeverity::Critical,
                get_class($exception).'@'.$exception->getFile().':'.$exception->getLine(),
                "{$class} at {$location} on {$route}.",
            );
        } catch (Throwable) {
            // Never let monitoring break the error handler.
        }
    }
}
