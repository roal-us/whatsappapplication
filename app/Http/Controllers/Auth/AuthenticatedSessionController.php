<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Services\CaptchaVerifier;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(CaptchaVerifier $captcha): View
    {
        return view('auth.login', ['captcha' => $captcha->widget()]);
    }

    public function store(LoginRequest $request): RedirectResponse|JsonResponse
    {
        $request->authenticate();
        $request->session()->regenerate();
        $request->user()->forceFill(['last_login_at' => now()])->save();
        if ($companyId = $request->user()->activeCompanyId()) {
            $request->session()->put('company_id', $companyId);
        }

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Welcome back.', 'redirect' => route('dashboard')]);
        }

        return redirect()->intended(route('dashboard'))->with('status', 'Welcome back.');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
