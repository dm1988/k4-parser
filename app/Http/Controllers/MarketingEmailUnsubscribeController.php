<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * The signed unsubscribe link in product update emails. Opening the link only asks for
 * confirmation, so mail scanners that prefetch links do not unsubscribe anyone. The POST
 * also serves one-click unsubscribe requests from mail providers (RFC 8058), which carry no
 * CSRF token.
 */
class MarketingEmailUnsubscribeController extends Controller
{
    public function show(Request $request, User $user): View
    {
        return view('email-preferences.unsubscribe', [
            'user' => $user,
            'unsubscribed' => ! $user->receivesMarketingEmails(),
            'confirmUrl' => $request->fullUrl(),
        ]);
    }

    public function store(User $user): View
    {
        $user->optOutOfMarketingEmails();

        return view('email-preferences.unsubscribe', [
            'user' => $user,
            'unsubscribed' => true,
            'confirmUrl' => null,
        ]);
    }
}
