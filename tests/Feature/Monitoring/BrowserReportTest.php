<?php

use App\Enums\AlertType;
use App\Models\SystemAlert;
use Illuminate\Support\Facades\Cache;

beforeEach(function () {
    Cache::flush();
});

function postReport(array|string $body, string $type = 'application/json')
{
    return test()->call('POST', '/monitoring/browser-report', [], [], [], [
        'CONTENT_TYPE' => $type,
    ], is_array($body) ? json_encode($body) : $body);
}

test('a CSP violation report is stored with a host, a directive and a path only', function () {
    postReport(['csp-report' => [
        'effective-directive' => 'script-src-elem',
        'blocked-uri' => 'https://evil.example/x.js?token=abc',
        'document-uri' => 'http://localhost/student/dashboard?email=ali@superior.edu.pk',
    ]], 'application/csp-report')->assertNoContent();

    $alert = SystemAlert::sole();

    expect($alert->type)->toBe(AlertType::CspViolation)
        ->and($alert->summary)->toContain('script-src-elem')->toContain('evil.example')->toContain('/student/dashboard')
        ->not->toContain('token')->not->toContain('ali@');
});

test('reports from browser extensions are dropped before recording', function () {
    postReport(['csp-report' => [
        'effective-directive' => 'script-src',
        'blocked-uri' => 'chrome-extension://abcdef/inject.js',
        'document-uri' => 'http://localhost/login',
    ]])->assertNoContent();

    postReport(['kind' => 'js', 'message' => 'x', 'source' => 'moz-extension://id/content.js', 'page' => '/login'])->assertNoContent();

    expect(SystemAlert::count())->toBe(0);
});

test('JavaScript and Livewire errors are recorded and the same one is not stored twice in a minute', function () {
    postReport(['kind' => 'js', 'message' => 'x is not defined', 'source' => 'http://localhost/build/app.js', 'page' => '/admin/dashboard'])->assertNoContent();
    postReport(['kind' => 'js', 'message' => 'x is not defined', 'source' => 'http://localhost/build/app.js', 'page' => '/admin/dashboard'])->assertNoContent();
    postReport(['kind' => 'livewire', 'status' => 500, 'page' => '/admin/dashboard'])->assertNoContent();

    expect(SystemAlert::count())->toBe(2)
        ->and(SystemAlert::where('type', AlertType::JsError->value)->sole()->occurrences)->toBe(1);
});

test('oversized and malformed bodies are ignored', function () {
    postReport(str_repeat('a', 9000))->assertNoContent();
    postReport('not json')->assertNoContent();

    expect(SystemAlert::count())->toBe(0);
});

test('the endpoint is rate limited per IP', function () {
    config(['monitoring.browser_reports.per_minute_per_ip' => 2]);

    postReport(['kind' => 'livewire', 'status' => 500, 'page' => '/a'])->assertNoContent();
    postReport(['kind' => 'livewire', 'status' => 500, 'page' => '/a'])->assertNoContent();
    postReport(['kind' => 'livewire', 'status' => 500, 'page' => '/a'])->assertStatus(429);
});

test('both content security policies point violation reports at the portal', function () {
    $this->get('/login')->assertHeader('Content-Security-Policy');

    expect($this->get('/login')->headers->get('Content-Security-Policy'))->toContain('report-uri /monitoring/browser-report');
});
