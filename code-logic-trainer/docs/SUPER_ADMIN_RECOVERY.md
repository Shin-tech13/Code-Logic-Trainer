# Super admin provisioning and recovery on Render

The application provisions and recovers super-admin accounts during deployment, so a paid Render Shell is not required. Never place passwords in a command argument or source control. Use the Render service's **Environment** settings, then redeploy.

## Initial provisioning

1. In Render, open the Laravel web service's **Environment** settings.
2. Add:

   ```dotenv
   SUPER_ADMIN_EMAIL=admin@example.com
   SUPER_ADMIN_NAME=Platform Administrator
   SUPER_ADMIN_PASSWORD=<unique temporary password>
   ```

3. Redeploy the web service. Its startup/deploy script runs `php artisan migrate --force` first, then `php artisan app:create-super-admin --non-interactive` when both email and password are configured.
4. Sign in with the configured email and temporary password. The app forces a personal password change before opening other protected pages.
5. After successful provisioning, remove `SUPER_ADMIN_PASSWORD` from Render and redeploy. `SUPER_ADMIN_EMAIL` and `SUPER_ADMIN_NAME` can remain; without the password the bootstrap hook is not run.

The bootstrap command is safe to run on every deploy. It exits successfully without changes if a super admin already exists for the configured email, or if any active super admin exists. The Artisan `--force` option only bypasses the second check to provision an additional account; it never overwrites an existing account. The startup hook does not pass `--force`.

## Recover a locked-out account

1. In Render **Environment** settings, temporarily set:

   ```dotenv
   SUPER_ADMIN_RECOVERY_EMAIL=admin@example.com
   SUPER_ADMIN_PASSWORD=<new unique temporary password>
   SUPER_ADMIN_RESET_2FA=false
   ```

2. Set `SUPER_ADMIN_RESET_2FA=true` only if you also want the recovery command to clear recognized 2FA fields, if those fields exist in the database schema.
3. Redeploy. After migrations, the deploy hook runs `app:recover-super-admin` non-interactively. The command restores the existing super admin to `approved`, resets its password, requires a password change at next sign-in, and appends a `recovery.executed` record to `audit_logs`.
4. Remove `SUPER_ADMIN_RECOVERY_EMAIL`, `SUPER_ADMIN_PASSWORD`, and (if set) `SUPER_ADMIN_RESET_2FA` from Render, then redeploy again so the recovery trigger cannot run on later deployments.

Recovery does not create an account or promote a non-super-admin. This application currently has no built-in 2FA columns or 2FA login flow. If `--reset-2fa` is requested, the command clears known fields (`two_factor_secret`, `two_factor_recovery_codes`, `two_factor_confirmed_at`, and `two_factor_enabled`) only when present, records which fields were cleared, and reports when none exist.

## External MySQL database checks

The Render web service and its external database must refer to the same database before redeploying:

- Set `DB_CONNECTION=mysql`.
- Configure `DATABASE_URL` (or `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, and `DB_PASSWORD`) in Render's private Environment settings.
- Ensure the database provider permits connections from the Render service and that its TLS/SSL requirements match the connection configuration.
- Confirm the external database is backed up and reachable before deployment. The deploy hook applies migrations to that database before running provisioning or recovery.

If a recovery deploy does not complete, inspect the Render deploy logs for the migration or Artisan error, and use the external database provider's console to verify connectivity and migration state. A read-only check for the account is:

```sql
SELECT id, role, account_status, must_change_password
FROM users
WHERE LOWER(email) = LOWER('admin@example.com');
```

Do not manually edit role, password, or audit rows in the provider console. Correct the Render environment/database connection and redeploy so the application can perform the audited recovery.

## Security notes

- Keep all environment variables private; never paste passwords or database credentials into chat or logs.
- Use a unique temporary password that meets the application's password rules, and remove it after the one-time deployment.
- The final active super admin cannot be demoted, suspended, or deleted through application flows.
- `--force` is an explicit CLI override for creating an additional super admin. It does not modify existing users.
