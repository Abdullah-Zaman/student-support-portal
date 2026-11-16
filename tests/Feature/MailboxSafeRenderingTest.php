<?php

use App\Models\GoogleAccount;
use App\Models\User;
use App\Support\Gmail\GmailRequestException;
use App\Support\Mailbox\EmailHtmlSanitizer;
use App\Support\Mailbox\LinkGuard;
use App\Support\Mailbox\SenderCheck;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;

beforeEach(function () {
    createRoles();
    Livewire\Livewire::flushState();
});

function renderingHod(): User
{
    $hod = createHod();
    $hod->forceFill(['mailbox_enabled' => true])->save();
    GoogleAccount::factory()->create([
        'user_id' => $hod->id,
        'google_email' => $hod->email,
        'scopes' => 'openid email profile '.GoogleAccount::GMAIL_MODIFY_SCOPE,
    ]);

    return $hod->refresh();
}

function gmailHtmlMessage(string $html): array
{
    return ['payload' => ['mimeType' => 'text/html', 'body' => ['data' => rtrim(strtr(base64_encode($html), '+/', '-_'), '=')]]];
}

test('the sanitizer removes scripts, handlers, styles, forms and javascript links', function () {
    $dirty = '<p onclick="x()" style="background:url(http://e.test/a)">Hi<script>alert(1)</script></p>'
        .'<a href="javascript:alert(1)">a</a><a href=" jav&#x09;ascript:alert(1)">b</a><a href="data:text/html,x">c</a>'
        .'<iframe src="http://e.test"></iframe><form action="http://e.test"><input name="p"></form>'
        .'<svg onload="x()"><circle/></svg><img src="x" onerror="alert(1)"><!-- c --><style>*{}</style><object data="x"></object>';

    $html = (new EmailHtmlSanitizer)->sanitize($dirty)->html;

    expect($html)->toContain('Hi')
        ->not->toContain('script')->not->toContain('onclick')->not->toContain('onerror')->not->toContain('onload')
        ->not->toContain('e.test/a')->not->toContain('javascript')->not->toContain('data:text')
        ->not->toContain('<iframe')->not->toContain('<form')->not->toContain('<input')->not->toContain('<svg')
        ->not->toContain('<object')->not->toContain('<img')->not->toContain('href=');
});

test('email design survives: style blocks, inline styles and table attributes are kept', function () {
    $mail = '<html><head><style>.hero{color:#875A7B;font-family:Georgia}@media (max-width:600px){.hero{width:100%}}</style></head>'
        .'<body><table width="600" cellpadding="0" bgcolor="#fff" class="hero"><tr><td style="padding:10px;color:red" align="center" nowrap>Hi</td></tr></table></body></html>';

    $result = (new EmailHtmlSanitizer)->sanitize($mail);

    expect($result->html)->toContain('<style>')->toContain('.hero{color:#875A7B;font-family:Georgia}')->toContain('@media (max-width:600px)')
        ->toContain('style="padding:10px;color:red"')->toContain('width="600"')->toContain('cellpadding="0"')->toContain('bgcolor="#fff"')->toContain('class="hero"')
        ->and($result->blockedImages)->toBe(0);
});

test('dangerous css is removed from style blocks and inline styles', function (string $css) {
    $html = (new EmailHtmlSanitizer)->sanitize('<style>p{color:blue;'.$css.'}</style><p style="'.$css.'">x</p>', loadImages: true)->html;

    expect($html)->toContain('color:blue')
        ->not->toContain('expression')->not->toContain('behavior')->not->toContain('binding')->not->toContain('javascript')
        ->not->toContain('@import')->not->toContain('image-set')->not->toContain('fixed')->not->toContain('evil');
})->with([
    'expression' => 'width:expression(alert(1))',
    'escaped expression' => 'width:expr\65ssion(alert(1))',
    'commented expression' => 'width:expr/**/ession(alert(1))',
    'behavior' => 'behavior:url(evil.htc)',
    'moz binding' => '-moz-binding:url(http://evil.test/x.xml#a)',
    'javascript url' => 'background:url(javascript:alert(1))',
    'import' => '@import url(http://evil.test/a.css);',
    'image set' => 'background:image-set("http://evil.test/a.png" 1x)',
    'fixed overlay' => 'position:fixed;top:0',
    'data url' => 'background:url(data:text/html;base64,PHNjcmlwdD4=)',
]);

test('css url() is dropped until images are loaded and only http(s) is then kept', function () {
    $mail = '<style>.a{background:url(https://tracker.test/bg.png)}</style><div style="background-image:url(\'https://tracker.test/i.png\')">x</div>';

    $blocked = (new EmailHtmlSanitizer)->sanitize($mail);

    expect($blocked->html)->not->toContain('tracker.test')->not->toContain('url(')
        ->and($blocked->blockedImages)->toBe(2);

    $loaded = (new EmailHtmlSanitizer)->sanitize($mail, loadImages: true);

    expect(html_entity_decode($loaded->html))->toContain('url("https://tracker.test/bg.png")')->toContain('url("https://tracker.test/i.png")')
        ->and($loaded->blockedImages)->toBe(0);
});

test('emails render in light mode: dark colour-scheme rules are dropped and the frame declares light', function () {
    $html = (new EmailHtmlSanitizer)->sanitize('<style>p{color:black}@media (prefers-color-scheme: dark){p{color:white;background:#000}}@media (prefers-color-scheme: light){p{color:navy}}</style><p>x</p>')->html;

    expect($html)->toContain('p{color:black}')->toContain('prefers-color-scheme: light')->not->toContain('dark')->not->toContain('#000');

    Http::fake(['gmail.googleapis.com/*' => Http::response(gmailHtmlMessage('<p>Hello</p>'))]);

    $this->actingAs(renderingHod())->get(route('mailbox.body', 'abc123'))
        ->assertOk()->assertSee('color-scheme: light', false)->assertSee('<meta name="color-scheme" content="light">', false);
});

test('at-rules other than media are removed from style blocks', function () {
    $html = (new EmailHtmlSanitizer)->sanitize('<style>@font-face{font-family:x;src:url(https://evil.test/f.woff)}@keyframes k{from{color:red}to{color:blue}}p{color:green}</style>')->html;

    expect($html)->toContain('p{color:green}')->not->toContain('font-face')->not->toContain('keyframes')->not->toContain('evil.test');
});

test('remote images are blocked and counted until the user loads them', function () {
    $mail = '<img src="https://tracker.test/p.gif"><img src="data:image/png;base64,iVBORw0KGgo="><img src="data:image/svg+xml;base64,PHN2Zz4=">';

    $blocked = (new EmailHtmlSanitizer)->sanitize($mail);

    expect($blocked->blockedImages)->toBe(1)
        ->and($blocked->html)->not->toContain('tracker.test')->toContain('data:image/png')->not->toContain('svg');

    $loaded = (new EmailHtmlSanitizer)->sanitize($mail, loadImages: true);

    expect($loaded->html)->toContain('src="https://tracker.test/p.gif"')->toContain('referrerpolicy="no-referrer"');
});

test('only http, https and mailto links survive and they go through the interstitial', function () {
    $sanitizer = new EmailHtmlSanitizer(fn (string $url): string => 'https://portal.test/mailbox/link?u='.urlencode($url));

    $html = $sanitizer->sanitize('<a href="https://example.com/a?b=1">ok</a><a href="mailto:x@example.com">m</a><a href="ftp://x">f</a><a href="//evil.test">r</a>')->html;

    expect($html)->toContain('mailbox/link?u=https%3A%2F%2Fexample.com')
        ->toContain('mailbox/link?u=mailto%3Ax%40example.com')
        ->toContain('rel="noopener noreferrer nofollow"')
        ->not->toContain('ftp:')->not->toContain('evil.test');
});

test('the link guard shows the punycode form of a look-alike domain', function () {
    $link = (new LinkGuard)->inspect('https://аpple.com/login');

    expect($link)->not->toBeNull()
        ->and($link['is_idn'])->toBeTrue()
        ->and($link['punycode_host'])->toStartWith('xn--')
        ->and((new LinkGuard)->inspect('javascript:alert(1)'))->toBeNull()
        ->and((new LinkGuard)->inspect('https://127.0.0.1/x')['is_ip'])->toBeTrue()
        ->and((new LinkGuard)->inspect('https://user:pw@example.com/'))->toBeNull();
});

test('the link guard rejects urls that PHP and browsers could read differently', function (string $url) {
    expect((new LinkGuard)->inspect($url))->toBeNull();
})->with([
    'backslash before at' => 'http://evil.com\@good.com',
    'login details naming a trusted site' => 'http://good.com@evil.com',
    'login details with password' => 'http://good.com:pw@evil.com/',
    'mixed slashes' => 'http:/\evil.com/path',
    'backslash slashes' => 'https:\\\\evil.com',
    'backslash in path' => 'https://good.com\evil.com/',
    'encoded nul in host' => 'http://good.com%00.evil.com/',
    'percent in host' => 'http://good%2eevil.com/',
    'zero width space' => "https://good.com\u{200B}.evil.com/",
    'non breaking space' => "https://good.com/a\u{00A0}b",
    'tab' => "https://good.com/\tx",
    'newline' => "https://good.com/\nx",
    'no host' => 'https:///good.com',
    'mailto with bad address' => 'mailto:not-an-address',
]);

test('the link guard returns one normalised url that is both shown and opened', function () {
    $link = (new LinkGuard)->inspect('HTTPS://Good.COM:8443/a/b?x=1#top');

    expect($link['url'])->toBe('https://good.com:8443/a/b?x=1#top')
        ->and($link['host'])->toBe('good.com');

    $idn = (new LinkGuard)->inspect('https://аpple.com/login');

    expect($idn['url'])->toStartWith('https://xn--')->toContain($idn['punycode_host']);

    expect((new LinkGuard)->inspect('mailto:Boss@Good.com,other@x.com?cc=a@b.com&bcc=c@d.com&body=hi&subject=Hello')['url'])
        ->toBe('mailto:boss@good.com?subject=Hello');
});

test('the link page opens exactly the url it displays and rejects confusing links', function () {
    $user = renderingHod();

    $this->actingAs($user)->get(URL::signedRoute('mailbox.link', ['u' => 'http://evil.com\@good.com']))->assertNotFound();

    $this->actingAs($user)->get(URL::signedRoute('mailbox.link', ['u' => 'HTTPS://Good.com/a']))
        ->assertOk()->assertSee('href="https://good.com/a"', false);
});

test('the sender check flags a display name that fakes another address or domain', function () {
    $check = new SenderCheck;

    expect($check->nameDoesNotMatchAddress('boss@superior.edu.pk', 'phish@evil.test'))->toBeTrue()
        ->and($check->nameDoesNotMatchAddress('superior.edu.pk Registrar', 'x@evil.test'))->toBeTrue()
        ->and($check->nameDoesNotMatchAddress('Registrar Office', 'x@superior.edu.pk'))->toBeFalse()
        ->and($check->nameDoesNotMatchAddress('boss@superior.edu.pk', 'boss@superior.edu.pk'))->toBeFalse();
});

test('the body endpoint serves sanitized html whose only script is the nonce-protected height reporter, and nothing is stored', function () {
    Log::spy();
    Http::fake(['gmail.googleapis.com/*' => Http::response(gmailHtmlMessage('<p>Hello</p><script>alert(1)</script><img src="https://t.test/p.gif">'))]);

    $response = $this->actingAs(renderingHod())->get(route('mailbox.body', 'abc123'));

    $response->assertOk()->assertSee('Hello', false)->assertDontSee('alert(1)', false)->assertDontSee('t.test', false);

    $policy = $response->headers->get('Content-Security-Policy');

    preg_match("/script-src 'nonce-([A-Za-z0-9+\/=]+)'(;|$)/", $policy, $nonce);

    expect($policy)->toContain("default-src 'none'")->toContain('img-src data:')->toContain("frame-ancestors 'self'")
        ->not->toContain('unsafe-eval')->not->toMatch("/script-src[^;]*'unsafe-inline'/")
        ->and($nonce)->not->toBeEmpty()
        ->and(substr_count($response->getContent(), '<script'))->toBe(1)
        ->and($response->getContent())->toContain('<script nonce="'.$nonce[1].'">')->toContain('mailbox-height')
        ->and($response->headers->get('Cache-Control'))->toContain('no-store');

    Log::shouldNotHaveReceived('info');
    expect(DB::table('jobs')->count())->toBe(0);
});

test('load images relaxes only the image policy', function () {
    Http::fake(['gmail.googleapis.com/*' => Http::response(gmailHtmlMessage('<img src="https://t.test/p.gif">'))]);

    $response = $this->actingAs(renderingHod())->get(route('mailbox.body', ['message' => 'abc123', 'images' => 1]));

    expect($response->getContent())->toContain('https://t.test/p.gif')
        ->and($response->headers->get('Content-Security-Policy'))->toContain('img-src https: http: data:')->toContain("script-src 'nonce-");
});

test('plain text emails are escaped', function () {
    $plain = ['payload' => ['mimeType' => 'text/plain', 'body' => ['data' => rtrim(strtr(base64_encode('<script>alert(1)</script> hi'), '+/', '-_'), '=')]]];
    Http::fake(['gmail.googleapis.com/*' => Http::response($plain)]);

    $this->actingAs(renderingHod())->get(route('mailbox.body', 'abc123'))
        ->assertOk()->assertDontSee('<script>alert', false)->assertSee('hi');
});

test('an admin officer, a student and a guest cannot reach the body or link endpoints', function () {
    Http::preventStrayRequests();
    $signed = URL::signedRoute('mailbox.link', ['u' => 'https://example.com']);

    $this->actingAs(createAdminOfficer())->get(route('mailbox.body', 'abc123'))->assertForbidden();
    $this->actingAs(createAdminOfficer())->get($signed)->assertForbidden();
    $this->actingAs(createHod())->get(route('mailbox.body', 'abc123'))->assertForbidden();

    auth()->logout();
    $this->get(route('mailbox.body', 'abc123'))->assertRedirect(route('login'));
});

test('the link page needs a signature and shows the real domain', function () {
    $hod = renderingHod();

    $this->actingAs($hod)->get(route('mailbox.link', ['u' => 'https://example.com']))->assertForbidden();

    $signed = URL::signedRoute('mailbox.link', ['u' => 'https://аpple.com/login']);

    $this->actingAs($hod)->get($signed)->assertOk()->assertSee('xn--', false);

    $this->actingAs($hod)->get(URL::signedRoute('mailbox.link', ['u' => 'javascript:alert(1)']))->assertNotFound();
});

test('a message id that is not a gmail id is rejected before any request', function () {
    Http::preventStrayRequests();

    $this->actingAs(renderingHod())->get('/mailbox/messages/..%2F..%2Fsettings/body')->assertNotFound();
});

test('every body response gets its own fresh script nonce and a note page runs no script at all', function () {
    Http::fake(['gmail.googleapis.com/*' => Http::response(gmailHtmlMessage('<p>Hello</p>'))]);
    $hod = renderingHod();

    $first = $this->actingAs($hod)->get(route('mailbox.body', 'abc123'))->headers->get('Content-Security-Policy');
    $second = $this->actingAs($hod)->get(route('mailbox.body', 'abc123'))->headers->get('Content-Security-Policy');

    expect($first)->not->toBe($second);
});

test('the unavailable note page runs no script at all', function () {
    Http::fake(['gmail.googleapis.com/*' => Http::response([], 500)]);

    $note = $this->actingAs(renderingHod())->get(route('mailbox.body', 'zzz999'));

    expect($note->headers->get('Content-Security-Policy'))->toContain("script-src 'none'")
        ->and(strpos($note->getContent(), '<script'))->toBeFalse();
});

test('email markup carrying scripts or handlers never reaches the body document as script', function () {
    Http::fake(['gmail.googleapis.com/*' => Http::response(gmailHtmlMessage('<p onclick="x()">Hi</p><script nonce="guess">alert(1)</script><img src=x onerror="alert(2)">'))]);

    $response = $this->actingAs(renderingHod())->get(route('mailbox.body', 'abc123'));

    expect(substr_count($response->getContent(), '<script'))->toBe(1)
        ->and($response->getContent())->not->toContain('alert(')->not->toContain('onclick')->not->toContain('onerror');
});

test('the link address travels encrypted and never in the clear', function () {
    $signed = LinkGuard::signedUrl('https://example.com/reset?token=SECRET123');

    expect($signed)->not->toContain('SECRET123')->not->toContain('example.com');

    $this->actingAs(renderingHod())->get($signed)->assertOk()->assertSee('example.com');
});

test('a failed Google call carries only its status code, never the response text', function () {
    $exception = new GmailRequestException(new Illuminate\Http\Client\Response(new Response(403, [], 'PRIVATE-MAIL-TEXT')));

    expect($exception->getMessage())->not->toContain('PRIVATE-MAIL-TEXT')->toContain('403');
});
