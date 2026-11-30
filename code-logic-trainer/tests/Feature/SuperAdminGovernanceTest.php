<?php

use App\Exceptions\FinalSuperAdminException;
use App\Models\AuditLog;
use App\Models\PlatformSetting;
use App\Models\Quiz;
use App\Models\User;
use App\Services\PlatformSettingsService;
use App\Services\SuperAdminGuardrail;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Database\Schema\Blueprint;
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

    $this->actingAs($superAdmin)
        ->patch(route('super-admin.accounts.role.update', $target), ['role' => User::ROLE_ADMIN])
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

    expect(AuditLog::query()->where('action', 'role.changed')->where('target_id', (string) $target->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'admin.created')->where('target_id', (string) $target->id)->exists())->toBeTrue()
        ->and(AuditLog::query()->where('action', 'setting.updated')->count())->toBe(6)
        ->and(app(PlatformSettingsService::class)->get('registration_open'))->toBeFalse()
        ->and(app(PlatformSettingsService::class)->get('student_email_domains'))->toBe(['school.edu', 'learners.org'])
        ->and(PlatformSetting::query()->count())->toBe(6);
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
        ->assertSee('Super admin roles are provisioned or recovered through the CLI');

    $this->get(route('super-admin.settings'))
        ->assertOk()
        ->assertSee('Registration rules')
        ->assertSee('Allow Gemini provider requests')
        ->assertDontSee('BREVO_API_KEY');

    $this->get(route('super-admin.audit-logs'))
        ->assertOk()
        ->assertSee('Audit logs');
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
