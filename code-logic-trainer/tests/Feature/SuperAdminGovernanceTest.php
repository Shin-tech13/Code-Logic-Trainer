<?php

use App\Exceptions\FinalSuperAdminException;
use App\Models\AuditLog;
use App\Models\PlatformSetting;
use App\Models\Quiz;
use App\Models\User;
use App\Services\PlatformOverviewService;
use App\Services\PlatformSettingsService;
use App\Services\SuperAdminGuardrail;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

uses(RefreshDatabase::class);

beforeEach(function () {
    Cache::flush();
});

test('regular admins cannot access governance or assign admin roles', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $target = User::factory()->create(['role' => User::ROLE_STUDENT]);

    $this->actingAs($admin)
        ->get(route('super-admin.dashboard'))
        ->assertForbidden();

    $this->actingAs($admin)
        ->patch(route('admin.users.role.update', $target), ['role' => User::ROLE_ADMIN])
        ->assertForbidden();

    expect(AuditLog::query()
        ->where('actor_id', $admin->id)
        ->where('outcome', 'denied')
        ->where('action', 'privilege.escalation.denied')
        ->count())->toBeGreaterThanOrEqual(2);
});

test('super admins cannot access professor quiz mutation routes', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $professor = User::factory()->create(['role' => User::ROLE_PROFESSOR]);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Professor-owned quiz',
        'question_count' => 0,
        'status' => 'ready',
    ]);

    $this->actingAs($superAdmin)
        ->patch(route('professor.quizzes.settings.update', $quiz), ['seconds_per_question' => 90])
        ->assertForbidden();

    $this->actingAs($superAdmin)
        ->delete(route('professor.quizzes.destroy', $quiz))
        ->assertForbidden();

    expect($quiz->fresh()->seconds_per_question)->not->toBe(90)
        ->and($quiz->fresh())->not->toBeNull()
        ->and(AuditLog::query()->where('actor_id', $superAdmin->id)->where('action', 'privilege.escalation.denied')->count())
        ->toBe(2);
});

test('the final active super admin cannot be demoted suspended or deleted', function () {
    $user = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
        'account_status' => 'approved',
    ]);
    $guardrail = app(SuperAdminGuardrail::class);

    expect(fn () => $guardrail->update($user, ['role' => User::ROLE_ADMIN]))
        ->toThrow(FinalSuperAdminException::class);
    expect(fn () => $guardrail->update($user, ['account_status' => 'suspended']))
        ->toThrow(FinalSuperAdminException::class);
    expect(fn () => $guardrail->delete($user))
        ->toThrow(FinalSuperAdminException::class);

    expect($user->fresh()->role)->toBe(User::ROLE_SUPER_ADMIN)
        ->and($user->fresh()->account_status)->toBe('approved');
});

test('role and platform setting updates write audit events', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $target = User::factory()->create(['role' => User::ROLE_PROFESSOR]);
    $reason = 'Promoted after the department access review.';

    $this->actingAs($superAdmin)
        ->patch(route('super-admin.accounts.role.update', $target), [
            'role' => User::ROLE_ADMIN,
            'reason' => $reason,
        ])
        ->assertRedirect();

    $this->actingAs($superAdmin)
        ->patch(route('super-admin.settings.update'), [
            'registration_open' => '0',
            'feature_cassie_enabled' => '1',
            'ai_gemini_enabled' => '0',
            'ai_groq_enabled' => '1',
            'student_email_domains' => "school.edu\nlearners.org",
            'professor_email_domains' => 'school.edu',
        ])
        ->assertRedirect()
        ->assertSessionHas('status');

    $roleChange = AuditLog::query()
        ->where('action', 'role.changed')
        ->where('target_id', (string) $target->id)
        ->firstOrFail();

    expect($roleChange->metadata)->toMatchArray([
        'before' => User::ROLE_PROFESSOR,
        'after' => User::ROLE_ADMIN,
        'reason' => $reason,
    ])
        ->and(AuditLog::query()->where('action', 'admin.created')->where('target_id', (string) $target->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'setting.updated')->count())->toBe(6)
        ->and(app(PlatformSettingsService::class)->get('registration_open'))->toBeFalse()
        ->and(app(PlatformSettingsService::class)->get('student_email_domains'))->toBe(['school.edu', 'learners.org'])
        ->and(PlatformSetting::query()->count())->toBe(6);
});

test('accounts page previews role access changes before submission', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    User::factory()->create(['role' => User::ROLE_STUDENT]);

    $this->actingAs($superAdmin)
        ->get(route('super-admin.accounts.index'))
        ->assertOk()
        ->assertSee('<dialog', false)
        ->assertSee('Confirm role change')
        ->assertSee('Gains access to')
        ->assertSee('Loses access to')
        ->assertSee('Create and manage quizzes')
        ->assertSee('Review personal quiz history and progress')
        ->assertSee('Reason')
        ->assertSee('optional');
});

test('account status filter updates result count and retains filter during pagination', function () {
    $superAdmin = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
        'account_status' => 'approved',
    ]);

    foreach (range(1, 21) as $index) {
        User::factory()->create([
            'role' => User::ROLE_STUDENT,
            'account_status' => 'suspended',
            'name' => 'Suspended '.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
        ]);
    }

    foreach (range(1, 3) as $index) {
        User::factory()->create([
            'role' => User::ROLE_STUDENT,
            'account_status' => 'approved',
            'name' => 'Active '.str_pad((string) $index, 2, '0', STR_PAD_LEFT),
        ]);
    }

    $this->actingAs($superAdmin)
        ->get(route('super-admin.accounts.index', ['status' => 'active']))
        ->assertOk()
        ->assertSee('of 4 matching accounts')
        ->assertViewHas('users', fn ($users) => $users->total() === 4);

    $this->get(route('super-admin.accounts.index', ['status' => 'suspended', 'page' => 2]))
        ->assertOk()
        ->assertSee('of 21 matching accounts')
        ->assertSee('Page 2 of 2')
        ->assertSee('status=suspended', false)
        ->assertViewHas('users', fn ($users) => $users->total() === 21
            && $users->currentPage() === 2
            && $users->count() === 1
            && str_contains($users->url(1), 'status=suspended'));
});

test('registration settings block public signup and enforce allowed domains case insensitively', function () {
    $settings = app(PlatformSettingsService::class);
    $settings->update([
        'registration_open' => false,
        'student_email_domains' => ['school.edu'],
    ], 1);
    Cache::flush();

    $this->get(route('register'))
        ->assertOk()
        ->assertSee('Registration is closed');

    $this->post(route('register'), [
        'name' => 'New Student',
        'personal_email' => 'learner@school.edu',
        'year_level' => '1st Year',
        'student_id' => 'STU-1',
        'password' => 'StrongPassword123!',
        'password_confirmation' => 'StrongPassword123!',
        'terms' => '1',
    ])->assertSessionHasErrors('personal_email');

    $settings->update(['registration_open' => true], 1);
    Cache::flush();
    expect($settings->emailDomainAllowed('student', 'Learner@SCHOOL.EDU'))->toBeTrue()
        ->and($settings->emailDomainAllowed('student', 'learner@elsewhere.test'))->toBeFalse();
});

test('first login forces a provisioned super admin to set a new password', function () {
    $superAdmin = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
        'must_change_password' => true,
    ]);

    $this->actingAs($superAdmin)
        ->get(route('super-admin.dashboard'))
        ->assertRedirect(route('password.first-login'));

    $this->actingAs($superAdmin)
        ->put(route('password.first-login.update'), [
            'password' => 'NewStrongPassword123!',
            'password_confirmation' => 'NewStrongPassword123!',
        ])
        ->assertRedirect(route('dashboard'));

    expect($superAdmin->fresh()->must_change_password)->toBeFalse();
});

test('super admin governance pages render without exposing provider secrets', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    User::factory()->create(['role' => User::ROLE_ADMIN]);

    $this->actingAs($superAdmin)
        ->get(route('super-admin.dashboard'))
        ->assertOk()
        ->assertSee('System health')
        ->assertDontSee('GEMINI_API_KEY');

    $this->get(route('super-admin.accounts.index'))
        ->assertOk()
        ->assertSee('Account governance')
        ->assertSee('Super admin provisioning and recovery are handled through the CLI.');

    $this->get(route('super-admin.settings'))
        ->assertOk()
        ->assertSee('Registration rules')
        ->assertSee('Allow Gemini provider requests')
        ->assertDontSee('BREVO_API_KEY');

    $this->get(route('super-admin.audit-logs'))
        ->assertOk()
        ->assertSee('Audit logs');
});

test('system overview uses real account and sign-in records and shows a useful empty state', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $student = User::factory()->create(['role' => User::ROLE_STUDENT]);
    User::factory()->create(['role' => User::ROLE_PROFESSOR]);
    User::factory()->create(['role' => User::ROLE_ADMIN]);
    User::factory()->create([
        'role' => User::ROLE_STUDENT,
        'account_status' => 'suspended',
    ]);

    AuditLog::query()->create([
        'actor_id' => $student->id,
        'action' => 'auth.sign_in.succeeded',
        'metadata' => ['role' => User::ROLE_STUDENT],
        'outcome' => 'success',
        'created_at' => now()->subDays(4),
    ]);
    AuditLog::query()->create([
        'actor_id' => null,
        'action' => 'auth.sign_in.failed',
        'metadata' => ['reason' => 'invalid_credentials'],
        'outcome' => 'denied',
        'created_at' => now()->subDays(2),
    ]);
    AuditLog::query()->create([
        'actor_id' => $superAdmin->id,
        'action' => 'setting.updated',
        'metadata' => ['setting_key' => 'registration_open'],
        'outcome' => 'success',
        'created_at' => now(),
    ]);

    $overview = app(PlatformOverviewService::class)->data();

    expect($overview['counts']['active_accounts'])->toBe(4)
        ->and($overview['counts']['administrators'])->toBe(2)
        ->and($overview['counts']['suspended_accounts'])->toBe(1)
        ->and($overview['counts']['active_super_admins'])->toBe(1)
        ->and($overview['signInChart']['successful_total'])->toBe(1)
        ->and($overview['signInChart']['failed_total'])->toBe(1)
        ->and($overview['signInChart']['days'])->toHaveCount(14)
        ->and($overview['recentAuditActivity']->first()['label'])->toBe('Platform setting updated');

    $this->actingAs($superAdmin)
        ->get(route('super-admin.dashboard'))
        ->assertOk()
        ->assertSee('Platform governance')
        ->assertSee('System overview')
        ->assertSee('Re-run checks')
        ->assertSee('Manage accounts')
        ->assertSee('Services healthy')
        ->assertSee('Sign-in activity')
        ->assertSee('Successful')
        ->assertSee('Failed')
        ->assertSee('Accounts by role')
        ->assertSee('Recent audit activity')
        ->assertSee('Platform setting updated')
        ->assertSee('aria-current="page"', false)
        ->assertDontSee('GEMINI_API_KEY');

});

test('system overview explains when sign-in and audit activity are empty', function () {
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

    $this->actingAs($superAdmin)
        ->get(route('super-admin.dashboard'))
        ->assertOk()
        ->assertSee('No sign-ins have been recorded in the past 14 days.')
        ->assertSee('No audit activity has been recorded yet.');
});

test('system overview links service warnings to settings without exposing environment secrets', function () {
    config([
        'mail.default' => 'smtp',
        'mail.mailers.smtp.host' => 'smtp.example.test',
        'mail.mailers.smtp.username' => 'service-user',
        'mail.mailers.smtp.password' => '',
        'services.gemini.api_key' => 'never-render-this-gemini-secret',
        'services.groq.api_key' => 'never-render-this-groq-secret',
    ]);
    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);

    $this->actingAs($superAdmin)
        ->get(route('super-admin.dashboard'))
        ->assertOk()
        ->assertSee('1 service')
        ->assertSee('needs attention')
        ->assertSee('Mailer: Mailer credentials or transport are incomplete')
        ->assertSee('Review platform settings')
        ->assertSee(route('super-admin.settings'))
        ->assertDontSee('never-render-this-gemini-secret')
        ->assertDontSee('never-render-this-groq-secret');
});

test('successful and rejected sign-ins are recorded without storing credentials', function () {
    $superAdmin = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
        'email' => 'platform-owner@example.test',
        'password' => 'CorrectPassword123!',
    ]);

    $this->post('/login', [
        'email' => $superAdmin->email,
        'password' => 'incorrect-password',
        'terms' => '1',
    ])->assertSessionHasErrors('email');

    $failedLog = AuditLog::query()->where('action', 'auth.sign_in.failed')->firstOrFail();
    expect($failedLog->actor_id)->toBeNull()
        ->and($failedLog->outcome)->toBe('denied')
        ->and($failedLog->metadata)->toBe(['reason' => 'invalid_credentials'])
        ->and(json_encode($failedLog->toArray()))->not->toContain($superAdmin->email)
        ->and(json_encode($failedLog->toArray()))->not->toContain('incorrect-password');

    $this->post('/login', [
        'email' => $superAdmin->email,
        'password' => 'CorrectPassword123!',
        'terms' => '1',
    ])->assertRedirect(route('super-admin.dashboard'));

    $successLog = AuditLog::query()->where('action', 'auth.sign_in.succeeded')->firstOrFail();
    expect($successLog->actor_id)->toBe($superAdmin->id)
        ->and($successLog->outcome)->toBe('success')
        ->and($successLog->metadata)->toBe(['role' => User::ROLE_SUPER_ADMIN]);
});

test('profile deletion cannot remove the final active super admin', function () {
    $superAdmin = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
        'account_status' => 'approved',
    ]);

    $this->actingAs($superAdmin)
        ->delete(route('profile.destroy'), ['password' => 'password'])
        ->assertSessionHasErrorsIn('userDeletion', 'password');

    expect(User::query()->whereKey($superAdmin->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'account.delete.denied')->where('outcome', 'denied')->exists())
        ->toBeTrue();
});

test('admin role assignment enforces approved professor email domains', function () {
    $admin = User::factory()->create(['role' => User::ROLE_ADMIN]);
    $student = User::factory()->create([
        'role' => User::ROLE_STUDENT,
        'personal_email' => 'learner@outside.test',
    ]);
    app(PlatformSettingsService::class)->update(['professor_email_domains' => ['faculty.edu']], $admin->id);
    Cache::flush();

    $this->actingAs($admin)
        ->patch(route('admin.users.role.update', $student), ['role' => User::ROLE_PROFESSOR])
        ->assertSessionHasErrors('role');

    expect($student->fresh()->role)->toBe(User::ROLE_STUDENT);
});

test('non-interactive super-admin bootstrap is idempotent and succeeds on repeated runs', function () {
    config([
        'super_admin.email' => 'platform.owner@example.test',
        'super_admin.name' => 'Platform Owner',
        'super_admin.password' => 'StrongTemporaryPassword123!',
    ]);

    expect(Artisan::call('app:create-super-admin'))->toBe(0);
    expect(Artisan::call('app:create-super-admin', ['--non-interactive' => true]))->toBe(0)
        ->and(Artisan::output())->toContain('already exists for the configured email')
        ->and(User::query()->where('role', User::ROLE_SUPER_ADMIN)->count())->toBe(1)
        ->and(AuditLog::query()->where('action', 'super_admin.created')->count())->toBe(1);
});

test('bootstrap skips another active super admin unless forced', function () {
    User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    config([
        'super_admin.email' => 'second.owner@example.test',
        'super_admin.name' => 'Second Owner',
        'super_admin.password' => 'StrongTemporaryPassword123!',
    ]);

    expect(Artisan::call('app:create-super-admin', ['--non-interactive' => true]))->toBe(0)
        ->and(User::query()->where('email', 'second.owner@example.test')->exists())->toBeFalse();

    expect(Artisan::call('app:create-super-admin', [
        '--non-interactive' => true,
        '--force' => true,
    ]))->toBe(0)
        ->and(User::query()->where('email', 'second.owner@example.test')->where('role', User::ROLE_SUPER_ADMIN)->exists())
        ->toBeTrue();
});

test('non-interactive recovery records a reset request and tolerates schemas without 2fa fields', function () {
    $superAdmin = User::factory()->create([
        'role' => User::ROLE_SUPER_ADMIN,
        'account_status' => 'suspended',
    ]);
    config(['super_admin.password' => 'AnotherStrongTemporaryPassword123!']);

    expect(Artisan::call('app:recover-super-admin', [
        'email' => $superAdmin->email,
        '--non-interactive' => true,
        '--reset-2fa' => true,
    ]))->toBe(0);

    $recovery = AuditLog::query()->where('action', 'recovery.executed')->latest('id')->firstOrFail();
    expect($superAdmin->fresh()->account_status)->toBe('approved')
        ->and($superAdmin->fresh()->must_change_password)->toBeTrue()
        ->and($recovery->metadata['two_factor_reset_requested'])->toBeTrue()
        ->and($recovery->metadata['two_factor_fields_cleared'])->toBe([]);
});

test('2fa recovery clears only recognized fields when the schema has them', function () {
    Schema::table('users', function (Blueprint $table): void {
        $table->text('two_factor_secret')->nullable();
        $table->text('two_factor_recovery_codes')->nullable();
        $table->timestamp('two_factor_confirmed_at')->nullable();
        $table->boolean('two_factor_enabled')->default(true);
    });

    $superAdmin = User::factory()->create(['role' => User::ROLE_SUPER_ADMIN]);
    $superAdmin->forceFill([
        'two_factor_secret' => 'encrypted-test-secret',
        'two_factor_recovery_codes' => 'encrypted-test-codes',
        'two_factor_confirmed_at' => now(),
        'two_factor_enabled' => true,
    ])->save();
    config(['super_admin.password' => 'AnotherStrongTemporaryPassword123!']);

    expect(Artisan::call('app:recover-super-admin', [
        'email' => $superAdmin->email,
        '--non-interactive' => true,
        '--reset-2fa' => true,
    ]))->toBe(0);

    $recovered = $superAdmin->fresh();
    expect($recovered->getAttribute('two_factor_secret'))->toBeNull()
        ->and($recovered->getAttribute('two_factor_recovery_codes'))->toBeNull()
        ->and($recovered->getAttribute('two_factor_confirmed_at'))->toBeNull()
        ->and($recovered->getAttribute('two_factor_enabled'))->toBeFalsy();
});
