<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationNotificationController extends Controller
{
    /**
     * Send a new email verification notification.
     */
    public function store(Request $request): RedirectResponse
    {
        if ($request->user()->hasVerifiedEmail()) {
            return redirect()->intended(route('dashboard', absolute: false));
        }

        if (!$request->user()->sendEmailVerificationNotification()) {
            return back()->with('error', 'Nu am putut retrimite acum. Verifică mesajele primite sau încearcă din nou peste un minut.');
        }

        return back()->with('success', 'Verifică emailul, inclusiv dosarul Spam, pentru linkul de confirmare.');
    }
}
