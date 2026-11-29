<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Throwable;
use Illuminate\View\View;

class PasswordResetLinkController extends Controller
{
    public function create(): View
    {
        return view('auth.forgot-password');
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'email' => ['required', 'email', 'max:255'],
        ]);

        try {
            $status = Password::sendResetLink($request->only('email'));

            if ($status !== Password::RESET_LINK_SENT) {
                Log::info('Password reset link was not sent.', [
                    'status' => $status,
                ]);
            }
        } catch (Throwable $exception) {
            Log::warning('Password reset notification could not be delivered.', [
                'exception' => $exception::class,
                'mailer' => config('mail.default'),
                'host' => config('mail.mailers.smtp.host'),
            ]);
        }

        return back()->with(
            'status',
            __('If an account matches that Code Logic login address, a password reset link has been sent to its recovery email.')
        );
    }
}
