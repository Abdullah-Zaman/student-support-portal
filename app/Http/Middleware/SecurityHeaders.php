<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adds the browser security headers to every web response.
 *
 * Two tiers: the whole portal gets a nonce-based CSP, and mailbox pages get
 * a stricter one on top of it plus Cache-Control: no-store so nothing from
 * the mailbox lingers in a browser or proxy cache. 'unsafe-eval' stays on
 * script-src only because Alpine's standard build needs it.
 */
class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $isMailbox = $this->isMailboxRequest($request);

        $response->headers->set('Content-Security-Policy', $isMailbox ? $this->mailboxPolicy($nonce) : $this->portalPolicy($nonce));
        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=(), interest-cohort=()');

        if (app()->isProduction() || $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        if ($isMailbox) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }

    protected string $fontHost = 'https://fonts.bunny.net';

    /**
     * In the local environment only, allow the Vite dev server (read from
     * public/hot) as a source, plus its websocket for hot reload.
     */
    protected function withDevServer(string $directive, bool $websocket = false): string
    {
        if (! app()->isLocal() || ! is_file(public_path('hot'))) {
            return $directive;
        }

        $origin = trim((string) file_get_contents(public_path('hot')));
        $parts = parse_url($origin);

        if (! isset($parts['host'])) {
            return $directive;
        }

        $authority = $parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '');
        $sources = [$origin];

        if ($websocket) {
            $sources[] = 'ws://'.$authority;
            $sources[] = 'ws://localhost'.(isset($parts['port']) ? ':'.$parts['port'] : '');
        }

        return $directive.' '.implode(' ', $sources);
    }

    protected function isMailboxRequest(Request $request): bool
    {
        return $request->is('mailbox', 'mailbox/*');
    }

    protected function portalPolicy(string $nonce): string
    {
        return implode('; ', [
            "default-src 'self'",
            $this->withDevServer("script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'"),
            $this->withDevServer("style-src 'self' 'unsafe-inline' {$this->fontHost}"),
            $this->withDevServer("img-src 'self' data: blob:"),
            $this->withDevServer("font-src 'self' {$this->fontHost}"),
            $this->withDevServer("connect-src 'self'", websocket: true),
            "media-src 'self'",
            "object-src 'none'",
            "frame-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
        ]);
    }

    protected function mailboxPolicy(string $nonce): string
    {
        return implode('; ', [
            "default-src 'none'",
            $this->withDevServer("script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'"),
            $this->withDevServer("style-src 'self' 'unsafe-inline' {$this->fontHost}"),
            $this->withDevServer("img-src 'self' data:"),
            $this->withDevServer("font-src 'self' {$this->fontHost}"),
            $this->withDevServer("connect-src 'self'", websocket: true),
            "object-src 'none'",
            "frame-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'none'",
            "form-action 'self'",
        ]);
    }
}
