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
 * the mailbox lingers in a browser or proxy cache. Every other authenticated
 * response gets the same no-store, except responses a controller deliberately
 * marks as private with a max-age (profile photos). 'unsafe-eval' stays on
 * script-src only because Alpine's standard build needs it.
 */
class SecurityHeaders
{
    /**
     * The portal self-hosts its fonts (built by Vite into /build), so it
     * never loads Google Fonts itself. Browser extensions and translation
     * tools do inject Google Fonts stylesheets into pages, though, and each
     * blocked one was reported as a CSP violation. Google's stylesheet and
     * font hosts are allowed so those reports stop; they can serve only
     * fonts and font CSS, never script. They are left out of the mailbox
     * policy, which allows no remote loads, so an email open in the
     * mailbox never makes the reader's browser contact Google.
     */
    public const GOOGLE_FONTS_STYLES = 'https://fonts.googleapis.com';

    public const GOOGLE_FONTS_FILES = 'https://fonts.gstatic.com';

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = Vite::useCspNonce();

        $response = $next($request);

        $isMailbox = $this->isMailboxRequest($request);

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set('Content-Security-Policy', $isMailbox ? $this->mailboxPolicy($nonce) : $this->portalPolicy($nonce));
        }

        $response->headers->set('X-Content-Type-Options', 'nosniff');
        $response->headers->set('Referrer-Policy', 'no-referrer');
        $response->headers->set('Permissions-Policy', 'camera=(), microphone=(), geolocation=(), payment=(), usb=()');

        if (app()->isProduction() || $request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        $keepsPrivateCache = ! $isMailbox
            && $response->headers->hasCacheControlDirective('private')
            && $response->headers->hasCacheControlDirective('max-age');

        if (($isMailbox || $request->user() !== null) && ! $keepsPrivateCache) {
            $response->headers->set('Cache-Control', 'no-store, private');
            $response->headers->set('Pragma', 'no-cache');
        }

        return $response;
    }

    /**
     * In the local environment only, allow the Vite dev server on localhost
     * (browsers do not match IPv6 literals such as [::1] in a CSP) and its
     * websocket for hot reload. Styles need it too: the dev server serves
     * the stylesheet as a link. It never depends on public/hot, so the
     * allowance holds even while that file is briefly missing.
     */
    protected function withDevServer(string $directive, bool $websocket = false): string
    {
        if (! app()->isLocal()) {
            return $directive;
        }

        $sources = ['http://localhost:5173', 'http://localhost:5174'];

        if ($websocket) {
            $sources = [...$sources, 'ws://localhost:5173', 'ws://localhost:5174'];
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
            $this->withDevServer("style-src 'self' 'unsafe-inline' ".self::GOOGLE_FONTS_STYLES),
            "img-src 'self' data: blob:",
            $this->withDevServer("font-src 'self' ".self::GOOGLE_FONTS_FILES),
            $this->withDevServer("connect-src 'self'", websocket: true),
            "media-src 'self'",
            "object-src 'none'",
            "frame-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'self'",
            "form-action 'self'",
            'report-uri /monitoring/browser-report',
            ...$this->upgradeInsecureRequests(),
        ]);
    }

    /**
     * @return list<string>
     */
    protected function upgradeInsecureRequests(): array
    {
        return app()->isProduction() ? ['upgrade-insecure-requests'] : [];
    }

    protected function mailboxPolicy(string $nonce): string
    {
        return implode('; ', [
            "default-src 'none'",
            $this->withDevServer("script-src 'self' 'nonce-{$nonce}' 'unsafe-eval'"),
            $this->withDevServer("style-src 'self' 'unsafe-inline'"),
            "img-src 'self' data:",
            $this->withDevServer("font-src 'self'"),
            $this->withDevServer("connect-src 'self'", websocket: true),
            "object-src 'none'",
            "frame-src 'self'",
            "frame-ancestors 'none'",
            "base-uri 'none'",
            "form-action 'self'",
            'report-uri /monitoring/browser-report',
            ...$this->upgradeInsecureRequests(),
        ]);
    }
}
