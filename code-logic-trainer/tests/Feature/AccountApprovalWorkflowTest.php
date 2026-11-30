<?php

use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Models\User;
use App\Notifications\AccountApproved;
use App\Notifications\AccountPendingApproval;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Transport\ResendTransport;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Symfony\Component\Mailer\Bridge\Brevo\Transport\BrevoApiTransport;
use Symfony\Component\Mailer\Exception\TransportException;

uses(RefreshDatabase::class);

test('public registration creates a pending student with a generated login and private contact', function () {
    Notification::fake();

    $this->post(route('register'), [
        'name' => 'Jane Doe',
        'personal_email' => 'jane.doe@example.test',
        'year_level' => '2nd Year',
        'student_id' => '2026-001',
        'password' => 'StrongPassword123!',
        'password_confirmation' => 'StrongPassword123!',
        'terms' => '1',
        'role' => 'admin',
        'account_status' => 'approved',
        'is_whitelisted' => true,
    ])->assertRedirect(route('register.confirmation'))
        ->assertSessionHas('registration_login_address', 'janedoe@codelogic.com');

    $user = User::where('email', 'janedoe@codelogic.com')->firstOrFail();

    expect($user->personal_email)->toBe('jane.doe@example.test')
        ->and($user->year_level)->toBe('2nd Year')
        ->and($user->student_id)->toBe('2026-001')
        ->and($user->role)->toBe('student')
        ->and($user->account_status)->toBe('pending')
        ->and($user->is_whitelisted)->toBeFalse()
        ->and(Hash::check('StrongPassword123!', $user->password))->toBeTrue()
        ->and($user->toArray())->not->toHaveKey('personal_email');

    Notification::assertSentTo($user, AccountPendingApproval::class);
});

test('generated login address is made unique when a name already has an address', function () {
    User::factory()->create(['email' => 'janedoe@codelogic.com']);

    $this->post(route('register'), [
        'name' => 'Jane Doe',
        'personal_email' => 'jane.second@example.test',
        'year_level' => '1st Year',
        'student_id' => '2026-002',
        'password' => 'StrongPassword123!',
        'password_confirmation' => 'StrongPassword123!',
        'terms' => '1',
    ])->assertRedirect(route('register.confirmation'))
        ->assertSessionHas('registration_login_address', 'janedoe2@codelogic.com');

    expect(User::where('email', 'janedoe2@codelogic.com')->exists())->toBeTrue();
});

test('public student registration requires a year level and unique student id', function () {
    $this->from(route('register'))
        ->post(route('register'), [
            'name' => 'Jane Doe',
            'personal_email' => 'jane.fields@example.test',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
            'terms' => '1',
        ])
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors(['year_level', 'student_id']);

    $this->post(route('register'), [
        'name' => 'First Student',
        'personal_email' => 'first.fields@example.test',
        'year_level' => '1st Year',
        'student_id' => 'UNIQUE-001',
        'password' => 'StrongPassword123!',
        'password_confirmation' => 'StrongPassword123!',
        'terms' => '1',
    ])->assertRedirect(route('register.confirmation'));

    $this->from(route('register'))
        ->post(route('register'), [
            'name' => 'Second Student',
            'personal_email' => 'second.fields@example.test',
            'year_level' => '2nd Year',
            'student_id' => 'UNIQUE-001',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
            'terms' => '1',
        ])
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors('student_id');
});

test('successful registration displays a one-time confirmation instead of the login form', function () {
    Notification::fake();

    $response = $this->followingRedirects()->post(route('register'), [
        'name' => 'Jane Doe',
        'personal_email' => 'jane.doe@example.test',
        'year_level' => '2nd Year',
        'student_id' => '2026-003',
        'password' => 'StrongPassword123!',
        'password_confirmation' => 'StrongPassword123!',
        'terms' => '1',
    ])->assertOk()
        ->assertSee('Account request received')
        ->assertSee('pending approval')
        ->assertSee('Your Code Logic login address')
        ->assertSee('Check the personal email address you provided')
        ->assertSee('about one day')
        ->assertSee('contact your professor')
        ->assertSee('Back to login')
        ->assertDontSee('Welcome back')
        ->assertDontSee('Remember me')
        ->assertDontSee('Log In')
        ->assertDontSee('Create your account');

    expect(substr_count($response->getContent(), 'janedoe@codelogic.com'))->toBe(1);

    $this->get(route('register.confirmation'))
        ->assertRedirect(route('login'));
});

test('pending and suspended accounts cannot log in or access protected routes', function () {
    $pending = User::factory()->create([
        'account_status' => 'pending',
        'is_whitelisted' => true,
        'password' => 'StrongPassword123!',
    ]);

    $this->post(route('login'), [
        'email' => $pending->email,
        'password' => 'StrongPassword123!',
        'terms' => '1',
    ])->assertSessionHasErrors('email');

    $this->actingAs($pending)
        ->get(route('student.dashboard'))
        ->assertForbidden();

    $suspended = User::factory()->create([
        'account_status' => 'suspended',
        'is_whitelisted' => true,
    ]);

    $this->actingAs($suspended)
        ->get(route('profile.edit'))
        ->assertForbidden();
});

test('professors and admins can approve pending accounts and approval sends a notice', function () {
    Notification::fake();
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create([
        'role' => 'student',
        'account_status' => 'pending',
        'personal_email' => 'student.personal@example.test',
        'is_whitelisted' => false,
    ]);
    $classroom = $professor->classrooms()->create([
        'title' => 'BSIT 2A',
        'class_code' => 'BSIT-2026',
    ]);
    $student->enrolledClassrooms()->attach($classroom);

    $this->actingAs($professor)
        ->post(route('users.approve', $student))
        ->assertRedirect();

    $student->refresh();
    expect($student->account_status)->toBe('approved')
        ->and($student->is_whitelisted)->toBeTrue()
        ->and($student->approved_by_user_id)->toBe($professor->id);

    Notification::assertSentTo($student, AccountApproved::class);
});

test('professors cannot approve students until the student is assigned to their class', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create([
        'role' => 'student',
        'account_status' => 'pending',
        'is_whitelisted' => true,
    ]);

    $this->actingAs($professor)
        ->post(route('users.approve', $student))
        ->assertRedirect()
        ->assertSessionHas('error');

    expect($student->fresh()->account_status)->toBe('pending');
});

test('professors cannot approve non-student accounts or assign roles', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $pendingAdmin = User::factory()->create([
        'role' => 'admin',
        'account_status' => 'pending',
    ]);

    $this->actingAs($professor)
        ->post(route('users.approve', $pendingAdmin))
        ->assertForbidden();

    $this->actingAs($professor)
        ->patch(route('admin.users.role.update', $pendingAdmin), ['role' => 'student'])
        ->assertForbidden();
});

test('admins can change another user role and status but cannot change their own', function () {
    $admin = User::factory()->create(['role' => 'admin']);
    $student = User::factory()->create([
        'role' => 'student',
        'account_status' => 'approved',
        'is_whitelisted' => true,
    ]);

    $this->actingAs($admin)
        ->patch(route('admin.users.role.update', $student), ['role' => 'professor'])
        ->assertRedirect();

    expect($student->fresh()->role)->toBe('professor');

    $this->actingAs($admin)
        ->patch(route('admin.users.status.update', $student), ['status' => 'suspended'])
        ->assertRedirect();

    expect($student->fresh()->account_status)->toBe('suspended');

    $this->actingAs($admin)
        ->patch(route('admin.users.role.update', $admin), ['role' => 'student'])
        ->assertForbidden();

    $this->actingAs($admin)
        ->patch(route('admin.users.status.update', $admin), ['status' => 'suspended'])
        ->assertForbidden();
});

test('professors cannot access student dashboards and pending users cannot use the directory', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $pending = User::factory()->create([
        'role' => 'student',
        'account_status' => 'pending',
        'is_whitelisted' => true,
    ]);

    $this->actingAs($professor)
        ->get(route('student.dashboard'))
        ->assertForbidden();

    $this->actingAs($pending)
        ->get(route('users.index'))
        ->assertForbidden();
});

test('approved users can log out through the POST logout route', function () {
    $user = User::factory()->create([
        'role' => 'student',
        'account_status' => 'approved',
    ]);

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'));

    $this->assertGuest();
});

test('password reset uses the private address and returns the same response for unknown logins', function () {
    Notification::fake();
    $user = User::factory()->create([
        'email' => 'jane@codelogic.com',
        'personal_email' => 'jane.personal@example.test',
    ]);
    $genericStatus = 'If an account matches that Code Logic login address, we’ll try to send a password reset link to its recovery email.';

    expect($user->routeNotificationForMail())->toBe('jane.personal@example.test');

    $this->get(route('password.request'))
        ->assertOk()
        ->assertSee('If the reset link doesn’t arrive within a minute, check your Spam/Junk folder.');

    $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => $user->email])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('status', $genericStatus);

    Notification::assertSentTo($user, ResetPassword::class);

    $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'nobody@codelogic.com'])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('status', $genericStatus);
});

test('password reset diagnostics redact mail credentials emails and reset tokens', function () {
    $token = 'sensitive-reset-token';
    $diagnostic = '535 BadCredentials for mailer-account@gmail.com; reset URL /reset-password/'.$token
        .'?email=private-recipient@example.test&token='.$token.'; password=sensitive-app-password'
        .'; Authorization: Basic sensitive-encoded-credentials'."\r\n";
    $sanitizer = new ReflectionMethod(PasswordResetLinkController::class, 'sanitizeDiagnostic');
    $sanitizer->setAccessible(true);
    $sanitized = $sanitizer->invoke(
        app(PasswordResetLinkController::class),
        $diagnostic,
        [
            'mailer-account@gmail.com',
            'sensitive-app-password',
            'private-recipient@example.test',
            'brevo_test_api_key',
        ],
    );

    expect($sanitized)
        ->toContain('535 BadCredentials')
        ->not->toContain('mailer-account@gmail.com')
        ->not->toContain('private-recipient@example.test')
        ->not->toContain('sensitive-app-password')
        ->not->toContain('sensitive-encoded-credentials')
        ->not->toContain('brevo_test_api_key')
        ->not->toContain($token);

    expect($sanitized)->not->toContain("\n");
});

test('password reset mail failure is logged and returns a safe status instead of a server error', function () {
    config(['services.brevo.key' => 'brevo_test_api_key']);

    Password::shouldReceive('sendResetLink')
        ->once()
        ->andThrow(new TransportException('Brevo request failed for brevo_test_api_key'));

    Log::shouldReceive('error')
        ->once()
        ->withArgs(function (string $message, array $context): bool {
            return $message === 'Password reset notification could not be delivered.'
                && ! str_contains($context['error'], 'brevo_test_api_key')
                && str_contains($context['error'], '[redacted]');
        });

    $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => 'jane@codelogic.com'])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas(
            'status',
            'If an account matches that Code Logic login address, we’ll try to send a password reset link to its recovery email.'
        );
});

test('resend mail transport builds with the configured api key', function () {
    config([
        'mail.default' => 'resend',
        'services.resend.key' => 're_test_key_for_transport_setup',
    ]);

    expect(Mail::mailer('resend')->getSymfonyTransport())
        ->toBeInstanceOf(ResendTransport::class);
});

test('brevo mail transport supports an api key or dsn and rejects missing credentials', function () {
    config([
        'mail.mailers.brevo.key' => 'brevo_test_api_key',
        'mail.mailers.brevo.dsn' => null,
        'services.brevo.key' => null,
    ]);

    expect(Mail::mailer('brevo')->getSymfonyTransport())
        ->toBeInstanceOf(BrevoApiTransport::class);

    Mail::purge('brevo');
    config([
        'mail.mailers.brevo.key' => null,
        'mail.mailers.brevo.dsn' => 'brevo+api://brevo_test_api_key@default',
    ]);

    expect(Mail::mailer('brevo')->getSymfonyTransport())
        ->toBeInstanceOf(BrevoApiTransport::class);

    Mail::purge('brevo');
    config([
        'mail.mailers.brevo.dsn' => null,
        'services.brevo.key' => null,
    ]);

    expect(fn () => Mail::mailer('brevo')->getSymfonyTransport())
        ->toThrow(InvalidArgumentException::class, 'Brevo mail transport requires BREVO_API_KEY or BREVO_DSN.');
});

test('password reset token can update the account password and reuse is rejected', function () {
    Notification::fake();

    $user = User::factory()->create([
        'email' => 'reset@codelogic.com',
        'personal_email' => 'reset.personal@example.test',
        'password' => 'OldPassword123!',
    ]);

    $token = Password::broker()->createToken($user);

    $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
        ->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'NewPassword123!',
            'password_confirmation' => 'NewPassword123!',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'Your password has been reset.');

    expect(Hash::check('NewPassword123!', $user->fresh()->password))->toBeTrue();

    $this->from(route('password.reset', ['token' => $token, 'email' => $user->email]))
        ->post(route('password.store'), [
            'token' => $token,
            'email' => $user->email,
            'password' => 'AnotherPassword123!',
            'password_confirmation' => 'AnotherPassword123!',
        ])
        ->assertRedirect()
        ->assertSessionHasErrors('email');
});
