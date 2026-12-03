<?php

namespace App\Http\Responses;

use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class AuthResponse extends WebResponse
{
    public function loginForm(): View
    {
        return $this->view('auth.login');
    }

    public function loggedIn(): RedirectResponse
    {
        return redirect()->intended(route('dashboard'));
    }

    public function loggedOut(): RedirectResponse
    {
        return redirect()->route('login');
    }
}
