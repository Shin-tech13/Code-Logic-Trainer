<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Auth\LoginRequest;
use App\Models\User;
use App\Services\SignInActivityRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('auth.login');
    }

    public function store(
        LoginRequest $request,
        SignInActivityRecorder $signInActivity,
    ): RedirectResponse {
        $request->authenticate();

        $request->session()->regenerate();

        $user = Auth::user();
        if (! $user->isApproved() || ! in_array($user->role, User::ROLES, true)) {
            $signInActivity->rejected('account_not_approved');
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Your account is pending approval or is not currently authorized. Please contact your professor or administrator.',
            ]);
        }

        if ($user->isStudent() && ! $user->is_whitelisted) {
            $signInActivity->rejected('student_not_whitelisted');
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'email' => 'Your account is not authorized yet. Please contact your professor.',
            ]);
        }

        $signInActivity->successful($user);

        if ($user->must_change_password) {
            return redirect()->route('password.first-login');
        }

        $destination = match ($user->role) {
            User::ROLE_SUPER_ADMIN => 'super-admin.dashboard',
            User::ROLE_ADMIN => 'users.index',
            User::ROLE_PROFESSOR => 'professor.dashboard',
            default => 'student.dashboard',
        };

        return redirect()->route($destination);
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('web')->logout();

        $request->session()->invalidate();

        $request->session()->regenerateToken();

        return redirect()->route('login');
    }
}
