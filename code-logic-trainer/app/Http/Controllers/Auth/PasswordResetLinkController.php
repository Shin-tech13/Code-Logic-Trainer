<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\View\View;
use InvalidArgumentException;
use Symfony\Component\Mailer\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface as HttpClientTransportExceptionInterface;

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
        } catch (TransportExceptionInterface|HttpClientTransportExceptionInterface|InvalidArgumentException $exception) {
            $brevoDsn = config('mail.mailers.brevo.dsn');
            $brevoDsnKey = is_string($brevoDsn) ? parse_url($brevoDsn, PHP_URL_USER) : null;
            $secrets = [
                config('mail.mailers.smtp.username'),
                config('mail.mailers.smtp.password'),
                config('mail.from.address'),
                config('services.resend.key'),
                config('services.brevo.key'),
                config('mail.mailers.brevo.key'),
                $brevoDsn,
                is_string($brevoDsnKey) ? rawurldecode($brevoDsnKey) : null,
                $request->input('email'),
            ];
            $diagnostic = $this->sanitizeDiagnostic($exception->getMessage(), $secrets);

            Log::error('Password reset notification could not be delivered.', [
                'exception' => $exception::class,
                'mailer' => config('mail.default'),
                'host' => config('mail.mailers.'.config('mail.default').'.host'),
                'port' => config('mail.mailers.'.config('mail.default').'.port'),
                'error' => $diagnostic,
            ]);
        }

        return back()->with(
            'status',
            __('If an account matches that Code Logic login address, we’ll try to send a password reset link to its recovery email.')
        );
    }

    /**
     * @param  array<int, string|null>  $secrets
     */
    private function sanitizeDiagnostic(string $message, array $secrets): string
    {
        foreach (array_unique(array_filter($secrets)) as $secret) {
            $message = str_ireplace(
                [$secret, rawurlencode($secret)],
                '[redacted]',
                $message,
            );
        }

        $message = preg_replace(
            '#(://)[^/@\s:]+:[^/@\s]+@#',
            '$1[redacted]@',
            $message,
        ) ?? $message;
        $message = preg_replace(
            '/((?:password|token)\s*[=:]\s*)["\']?[^,\s;"\'<>]+/i',
            '$1[redacted]',
            $message,
        ) ?? $message;
        $message = preg_replace(
            '/(authorization\s*[:=]\s*)(?:basic|bearer)\s+[^\s,;]+/i',
            '$1[redacted]',
            $message,
        ) ?? $message;
        $message = preg_replace(
            '#(/reset-password/)[^/?\s"\'<>]+#i',
            '$1[redacted]',
            $message,
        ) ?? $message;
        $message = preg_replace(
            '/([?&]token=)[^&\s"\'<>]+/i',
            '$1[redacted]',
            $message,
        ) ?? $message;
        $message = preg_replace(
            '/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i',
            '[redacted-email]',
            $message,
        ) ?? $message;
        $message = preg_replace('/[\r\n\t]+/', ' ', $message) ?? $message;

        return mb_substr($message, 0, 2000);
    }
}
