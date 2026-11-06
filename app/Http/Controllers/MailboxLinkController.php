<?php

namespace App\Http\Controllers;

use App\Support\Mailbox\LinkGuard;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The page every link in an email goes through, so the user sees the real
 * (punycode-decoded) domain before leaving the portal. Only http, https and
 * mailto links are ever shown; the link itself is never fetched.
 */
class MailboxLinkController extends Controller
{
    public function show(Request $request, LinkGuard $guard): View
    {
        Gate::authorize('use-mailbox');

        $link = $guard->inspect(LinkGuard::target((string) $request->query('u', '')));

        abort_if($link === null, 404);

        return view('mailbox.link', ['link' => $link]);
    }
}
