<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Auth\EmailVerificationRequest;
use Illuminate\Http\RedirectResponse;

class VerifyEmailController extends Controller
{
    /**
     * Mark the authenticated user's email address as verified.
     */
    public function __invoke(EmailVerificationRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->getConnection()->transaction(function () use ($user) {
            $current = $user->newQuery()->lockForUpdate()->findOrFail($user->id);
            abort_unless($current->email === $user->email, 403);
            if (!$current->hasVerifiedEmail() && $current->markEmailAsVerified()) {
                $current->getConnection()->afterCommit(fn () => event(new Verified($current)));
            }
        });

        return redirect()->route('account.index')->with('success', 'Adresa de email a fost confirmată.');
    }
}
