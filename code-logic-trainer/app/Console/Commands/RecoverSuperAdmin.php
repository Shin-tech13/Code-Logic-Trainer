<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;

class RecoverSuperAdmin extends Command
{
    protected $signature = 'app:recover-super-admin
        {email : Login email of the existing super admin}
        {--non-interactive}
        {--reset-2fa}';

    protected $description = 'Restore an existing super admin and require a password change at next sign-in.';

    public function handle(): int
    {
        $email = strtolower(trim((string) $this->argument('email')));
        $validator = Validator::make(['email' => $email], [
            'email' => ['required', 'email', 'max:255'],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first('email'));

            return self::FAILURE;
        }

        $user = User::query()->whereRaw('LOWER(email) = ?', [$email])->first();

        if (! $user || ! $user->isSuperAdmin()) {
            $this->error('No super admin account was found for that email.');

            return self::FAILURE;
        }

        $password = config('super_admin.password');
        $passwordFromEnvironment = is_string($password) && $password !== '';
        $nonInteractive = $this->option('non-interactive') || $passwordFromEnvironment;
        if (! is_string($password) || $password === '') {
            if ($nonInteractive) {
                $this->error('Non-interactive recovery requires SUPER_ADMIN_PASSWORD.');

                return self::FAILURE;
            }

            $password = $this->secret('New temporary password');
            $confirmation = $this->secret('Confirm new temporary password');
        } else {
            $confirmation = $password;
        }

        $validator = Validator::make([
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'password' => $passwordFromEnvironment
                ? ['required', \Illuminate\Validation\Rules\Password::defaults()]
                : ['required', 'confirmed', \Illuminate\Validation\Rules\Password::defaults()],
        ]);

        if ($validator->fails()) {
            $this->error($validator->errors()->first('password'));

            return self::FAILURE;
        }

        $twoFactorFields = [];
        if ($this->option('reset-2fa')) {
            foreach ([
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'two_factor_enabled' => false,
            ] as $field => $clearedValue) {
                if (Schema::hasColumn('users', $field)) {
                    $twoFactorFields[$field] = $clearedValue;
                }
            }
        }

        DB::transaction(function () use ($user, $password, $twoFactorFields): void {
            $lockedUser = User::query()->lockForUpdate()->findOrFail($user->getKey());
            if (! $lockedUser->isSuperAdmin()) {
                throw new \RuntimeException('The account role changed during recovery. No changes were made.');
            }

            $previousStatus = $lockedUser->account_status;
            $lockedUser->forceFill(array_merge([
                'account_status' => 'approved',
                'approved_at' => now(),
                'password' => $password,
                'must_change_password' => true,
            ], $twoFactorFields))->save();

            AuditLog::record('recovery.executed', $lockedUser, [
                'account_status' => [
                    'before' => $previousStatus,
                    'after' => 'approved',
                ],
                'must_change_password' => true,
                'two_factor_reset_requested' => $this->option('reset-2fa'),
                'two_factor_fields_cleared' => array_keys($twoFactorFields),
            ]);
        });

        $this->info('Super admin access restored. Change the temporary password after signing in.');
        if ($this->option('reset-2fa') && $twoFactorFields === []) {
            $this->comment('No supported 2FA fields exist in this application schema; no 2FA values were changed.');
        }

        return self::SUCCESS;
    }
}
