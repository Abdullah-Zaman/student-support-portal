<?php

namespace App\Http\Controllers;

use App\Enums\AlertSeverity;
use App\Enums\AlertType;
use App\Support\Monitoring\Alerts;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Cache;

/**
 * Receives browser-side problem reports: CSP violation reports (legacy
 * report-uri and Reporting API), uncaught JavaScript errors and failed
 * Livewire requests. It answers 204 to everything so it tells a caller
 * nothing. Reports caused by browser extensions are dropped, bodies are
 * size-capped, and only paths (never query strings) and short sanitized
 * messages are kept. The route is rate limited per IP and globally.
 */
class BrowserReportController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $raw = $request->getContent();

        if (strlen($raw) === 0 || strlen($raw) > (int) config('monitoring.browser_reports.max_body_bytes')) {
            return response()->noContent();
        }

        $data = json_decode($raw, true);

        if (! is_array($data) || $this->isFromExtension($raw)) {
            return response()->noContent();
        }

        foreach ($this->reportsIn($data) as $report) {
            $this->record($report);
        }

        return response()->noContent();
    }

    /**
     * @param  array<mixed>  $data
     * @return list<array{type: AlertType, key: string, summary: string}>
     */
    private function reportsIn(array $data): array
    {
        if (isset($data['csp-report']) && is_array($data['csp-report'])) {
            return array_filter([$this->cspReport($data['csp-report'])]);
        }

        if (array_is_list($data)) {
            return array_values(array_filter(array_map(
                fn ($item) => is_array($item) && ($item['type'] ?? null) === 'csp-violation' && is_array($item['body'] ?? null)
                    ? $this->cspReport([
                        'effective-directive' => $item['body']['effectiveDirective'] ?? '',
                        'blocked-uri' => $item['body']['blockedURL'] ?? '',
                        'document-uri' => $item['body']['documentURL'] ?? '',
                    ])
                    : null,
                array_slice($data, 0, 5),
            )));
        }

        return array_filter([$this->clientReport($data)]);
    }

    /**
     * @param  array<mixed>  $report
     * @return array{type: AlertType, key: string, summary: string}|null
     */
    private function cspReport(array $report): ?array
    {
        $directive = $this->short($report['effective-directive'] ?? $report['violated-directive'] ?? '', 40);
        $blocked = $this->origin((string) ($report['blocked-uri'] ?? $report['blocked-url'] ?? ''));
        $page = $this->path((string) ($report['document-uri'] ?? $report['document-url'] ?? ''));

        if ($directive === '') {
            return null;
        }

        return [
            'type' => AlertType::CspViolation,
            'key' => "{$directive}|{$blocked}|{$page}",
            'summary' => "Blocked {$directive} from {$blocked} on {$page}.",
        ];
    }

    /**
     * @param  array<mixed>  $report
     * @return array{type: AlertType, key: string, summary: string}|null
     */
    private function clientReport(array $report): ?array
    {
        $page = $this->path((string) ($report['page'] ?? ''));
        $kind = $report['kind'] ?? null;

        if ($kind === 'livewire') {
            $status = (int) ($report['status'] ?? 0);

            return [
                'type' => AlertType::LivewireError,
                'key' => "{$status}|{$page}",
                'summary' => "A Livewire request failed with status {$status} on {$page}.",
            ];
        }

        if ($kind === 'js') {
            $message = $this->short((string) ($report['message'] ?? ''), 120);
            $source = $this->path((string) ($report['source'] ?? ''));

            if ($message === '') {
                return null;
            }

            return [
                'type' => AlertType::JsError,
                'key' => "{$message}|{$source}",
                'summary' => "JavaScript error on {$page}: {$message}",
            ];
        }

        return null;
    }

    /**
     * @param  array{type: AlertType, key: string, summary: string}  $report
     */
    private function record(array $report): void
    {
        $fingerprint = Alerts::fingerprint($report['type'], $report['key']);

        if (! Cache::add('monitoring:browser:'.$fingerprint, 1, 60)) {
            return;
        }

        Alerts::raise($report['type'], AlertSeverity::Warning, $report['key'], $report['summary']);
    }

    private function isFromExtension(string $raw): bool
    {
        $needle = strtolower(str_replace('\\/', '/', $raw));

        foreach ((array) config('monitoring.browser_reports.ignored_schemes') as $scheme) {
            if (str_contains($needle, $scheme.':')) {
                return true;
            }
        }

        return false;
    }

    private function short(mixed $value, int $length): string
    {
        return mb_substr(Alerts::sanitize(is_scalar($value) ? (string) $value : ''), 0, $length);
    }

    private function path(string $url): string
    {
        $path = parse_url($url, PHP_URL_PATH);

        return $this->short(is_string($path) && $path !== '' ? $path : '/', 80);
    }

    private function origin(string $uri): string
    {
        if ($uri === '' || ! str_contains($uri, '://')) {
            return $this->short($uri === '' ? 'unknown' : $uri, 30);
        }

        $host = parse_url($uri, PHP_URL_HOST);

        return $this->short(is_string($host) ? $host : 'unknown', 60);
    }
}
