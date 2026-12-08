<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use RuntimeException;

class E2EGovernanceSeeder extends Seeder
{
    private const ACCOUNTS = [
        ['email' => 'e2e-admin@code-logic-trainer.test', 'name' => 'E2E Test Admin', 'role' => User::ROLE_ADMIN],
        ['email' => 'e2e-super-admin@code-logic-trainer.test', 'name' => 'E2E Test Super Admin', 'role' => User::ROLE_SUPER_ADMIN],
    ];

    public function run(): void
    {
        if (! app()->environment(['local', 'testing'])) {
            throw new RuntimeException('The E2E governance seeder is only available in local or testing environments.');
        }

        if (DB::connection()->getDriverName() !== 'sqlite') {
            throw new RuntimeException('The E2E governance seeder requires a local SQLite database.');
        }

        $password = env('E2E_STUDENT_PASSWORD');
        if (! is_string($password) || $password === '') {
            throw new RuntimeException('Set the local E2E test password in .env.e2e before seeding governance accounts.');
        }

        foreach (self::ACCOUNTS as $account) {
            $user = User::query()->where('email', $account['email'])->first();
            $user ??= User::factory()->make([
                'name' => $account['name'],
                'email' => $account['email'],
            ]);

            $user->forceFill([
                'name' => $account['name'],
                'password' => Hash::make($password),
                'role' => $account['role'],
                'account_status' => 'approved',
                'is_whitelisted' => false,
            ])->save();
        }
    }
}
