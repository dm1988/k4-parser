<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Redirect;

class EmailPreferenceController extends Controller
{
    /**
     * Turns product update emails on or off for the signed-in user.
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'marketing_emails' => ['required', 'boolean'],
        ]);
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        if ((bool) $validated['marketing_emails']) {
            $user->optInToMarketingEmails();
        } else {
            $user->optOutOfMarketingEmails();
        }

        return Redirect::to(route('profile.edit').'#email-preferences')->with('status', 'email-preferences-updated');
    }
}
