<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\PasswordUpdateRequest;
use App\Http\Requests\Settings\PinUpdateRequest;
use App\Http\Requests\Settings\TwoFactorAuthenticationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

class SecurityController extends Controller
{
    /**
     * Show the user's security settings page.
     */
    public function edit(TwoFactorAuthenticationRequest $request): Response
    {
        $props = [
            'passwordRules' => Password::defaults()->toPasswordRulesString(),
            'hasPin' => $request->user()->pin_hash !== null,
        ];

        return Inertia::render('settings/Security', $props);
    }

    /**
     * Update the user's password.
     */
    public function update(PasswordUpdateRequest $request): RedirectResponse
    {
        $request->user()->update([
            'password' => $request->password,
        ]);

        Inertia::flash('toast', ['type' => 'success', 'message' => __('settings.password_updated')]);

        return back();
    }

    /**
     * Set the user's register PIN (used to sign in on the desktop register offline).
     */
    public function updatePin(PinUpdateRequest $request): RedirectResponse
    {
        $user = $request->user();
        $user->pin_hash = Hash::make($request->validated('pin'));
        $user->save();

        Inertia::flash('toast', ['type' => 'success', 'message' => __('pin.updated')]);

        return back();
    }
}
