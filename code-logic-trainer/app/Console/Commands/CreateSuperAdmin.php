<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;
use Illuminate\Database\QueryException;

class CreateSuperAdmin extends Command
{
    protected $signature = 'app:create-super-admin {--non-interactive} {--force}';

    protected $description = 'Create a platform super admin using private environment values or secure prompts.';

    public function handle(): int
    {
        $configuredEmail = config('super_admin.email');
        $password = config('super_admin.password');
        $passwordFromEnvironment = is_string($password) && trim($password) !== '';
        $nonInteractive = $this->option('non-interactive')
            || (is_string($configuredEmail) && trim($configuredEmail) !== '' && $passwordFromEnvironment);
        $email = is_string($configuredEmail) ? strtolower(trim($configuredEmail)) : '';

        if ($email !== '' && $this->matchingSuperAdminExists($email)) {
            return $this->skip('A super admin already exists for the configured email.');
        }

        if (! $this->option('force') && $this->activeSuperAdminExists()) {
            return $this->skip('An active super admin already exists; use --force to provision an additional account.');
        }

        if ($nonInteractive && ($email === '' || ! $passwordFromEnvironment)) {
            $this->error('Non-interactive provisioning requires SUPER_ADMIN_EMAIL and SUPER_ADMIN_PASSWORD.');

            return self::FAILURE;
        }

        if ($email === '') {
            $email = strtolower(trim((string) $this->ask('Super admin email')));
        }

        $configuredName = config('super_admin.name');
        $name = is_string($configuredName) ? trim($configuredName) : '';
        if ($name === '') {
            $name = $nonInteractive
                ? 'Platform Administrator'
                : trim((string) $this->ask('Super admin name'));
        }

        $passwordFromEnvironment = is_string($password) && $password !== '';
        if (! is_string($password) || $password === '') {
            if ($nonInteractive) {
                $this->error('Non-interactive provisioning requires SUPER_ADMIN_PASSWORD.');

                return self::FAILURE;
            }

            $password = $this->secret('Temporary password');
            $confirmation = $this->secret('Confirm temporary password');
        } else {
            $confirmation = $password;
        }

        if ($this->matchingSuperAdminExists($email)) {
            return $this->skip('A super admin already exists for the configured email.');
        }

        if (! $this->option('force') && $this->activeSuperAdminExists()) {
            return $this->skip('An active super admin already exists; use --force to provision an additional account.');
        }

        $existingAccount = User::query()
            ->where(function ($query) use ($email): void {
                $query->whereRaw('LOWER(email) = ?', [$email])
                    ->orWhereRaw('LOWER(personal_email) = ?', [$email]);
            })
            ->exists();
        if ($existingAccount) {
            $this->error('The configured email already belongs to a non-super-admin account. No account was changed.');

            return self::FAILURE;
        }

        $validator = Validator::make([
            'email' => $email,
            'name' => $name,
            'password' => $password,
            'password_confirmation' => $confirmation,
        ], [
            'email' => ['required', 'email', 'max:255'],
            'name' => ['required', 'string', 'max:255'],
            'password' => $passwordFromEnvironment
                ? ['required', Password::defaults()]
                : ['required', 'confirmed', Password::defaults()],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        try {
            $user = DB::transaction(function () use ($email, $name, $password): User {
                $user = new User([
                    'name' => $name,
                    'email' => $email,
                    'personal_email' => $email,
                    'password' => $password,
                ]);
                $user->forceFill([
                    'role' => User::ROLE_SUPER_ADMIN,
                    'account_status' => 'approved',
                    'approved_at' => now(),
                    'must_change_password' => true,
                ])->save();

                AuditLog::record('super_admin.created', $user, [
                    'role' => User::ROLE_SUPER_ADMIN,
                    'account_status' => 'approved',
                    'must_change_password' => true,
                ]);

                return $user;
            });
        } catch (QueryException $exception) {
            if ($this->matchingSuperAdminExists($email)) {
                return $this->skip('A super admin already exists for the configured email.');
            }

            throw $exception;
        }

        $this->info("Super admin account created for {$user->email}.");
        $this->comment('The account must set a personal password at first sign-in.');

        return self::SUCCESS;
    }

    private function matchingSuperAdminExists(string $email): bool
    {
        return User::query()
            ->where('role', User::ROLE_SUPER_ADMIN)
            ->where(function ($query) use ($email): void {
                $query->whereRaw('LOWER(email) = ?', [$email])
                    ->orWhereRaw('LOWER(personal_email) = ?', [$email]);
            })
            ->exists();
    }

    private function activeSuperAdminExists(): bool
    {
        return User::query()
            ->where('role', User::ROLE_SUPER_ADMIN)
            ->where('account_status', 'approved')
            ->exists();
    }

    private function skip(string $message): int
    {
        $this->info($message);
        Log::info('Super-admin bootstrap skipped.', ['reason' => $message]);

        return self::SUCCESS;
    }
}
