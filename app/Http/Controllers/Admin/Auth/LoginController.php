<?php

namespace App\Http\Controllers\Admin\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class LoginController extends Controller
{
    public function show(): View
    {
        return view('admin.auth.login');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate(['email' => ['required', 'email'], 'password' => ['required', 'string']]);
        $db = fn ($sql, $v) => str_starts_with($sql, 'SELECT') ? DB::select($sql, $v) : DB::statement($sql, $v);
        $account = 'e:'.$credentials['email'];
        if (gk_login_blocked($db, $account, gk_client_ip())) {
            return back()->withInput($request->only('email'))->withErrors(['email' => GK_LOGIN_BLOCKED]);
        }
        $ok = Auth::attempt($credentials) && Auth::user()->isSuperAdmin();
        gk_login_note($db, $account, gk_client_ip(), $ok);
        if (! $ok) {
            Auth::logout();

            return back()->withInput($request->only('email'))->withErrors(['email' => 'Wrong email or password, or this account is not a platform administrator.']);
        }
        $request->session()->regenerate();

        return redirect()->intended(route('admin.dashboard'));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('admin.login');
    }
}
