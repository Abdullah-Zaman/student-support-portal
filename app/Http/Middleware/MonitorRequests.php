<?php

namespace App\Http\Middleware;

use App\Support\Monitoring\Checks;
use App\Support\Monitoring\SlowPageSampler;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * Cheap request-level monitoring, all of it done after the response has
 * been sent: a small random sample of page durations for the slow-page
 * check, and a once-a-minute look at the scheduler heartbeat so a stopped
 * scheduler is noticed even though the scheduler itself cannot report it.
 */
class MonitorRequests
{
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        try {
            if ($request->is('up', 'monitoring/*')) {
                return;
            }

            if ($response->getStatusCode() < 400 && SlowPageSampler::shouldSample()) {
                $started = (float) $request->server('REQUEST_TIME_FLOAT', microtime(true));

                SlowPageSampler::record((int) round((microtime(true) - $started) * 1000));
            }

            if (Cache::add('monitoring:scheduler:looked', 1, 60)) {
                Checks::scheduler();
            }
        } catch (Throwable) {
            // Never let monitoring break a request.
        }
    }
}
