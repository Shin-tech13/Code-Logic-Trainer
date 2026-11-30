<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Support\Facades\Log;
use Throwable;

class SignInActivityRecorder
{
    public function successful(User $user): void
    {
        $this->record(
            'auth.sign_in.succeeded',
            ['role' => $user->role],
            'success',
            (int) $user->getKey(),
        );
    }

    public function rejected(string $reason): void
    {
        $this->record('auth.sign_in.failed', ['reason' => $reason], 'denied');
    }

    public function failed(Failed $event): void
    {
        $this->rejected('invalid_credentials');
    }

    public function rateLimited(Lockout $event): void
    {
        $this->rejected('rate_limited');
    }

    /** @param array<string, string> $metadata */
    private function record(
        string $action,
        array $metadata,
        string $outcome,
        ?int $actorId = null,
    ): void {
        try {
            AuditLog::record($action, null, $metadata, $outcome, $actorId);
        } catch (Throwable $exception) {
            Log::warning('Sign-in activity could not be recorded.', [
                'action' => $action,
                'exception' => $exception::class,
            ]);
        }
    }
}
