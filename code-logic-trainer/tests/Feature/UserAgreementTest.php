<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('registration requires agreement acceptance', function () {
    $this->from(route('register'))
        ->post(route('register'), [
            'name' => 'Agreement Test',
            'personal_email' => 'agreement@example.test',
            'year_level' => '1st Year',
            'student_id' => 'AGREE-001',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
        ])
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors('terms')
        ->assertSessionHas('errors', fn ($errors) => $errors->first('terms') === 'You must agree to the User Agreement before continuing.');

    $this->get(route('register'))
        ->assertOk()
        ->assertSee('Step 2 of 2')
        ->assertSee('You must agree to the User Agreement before continuing.');

    expect(User::where('personal_email', 'agreement@example.test')->exists())->toBeFalse();
});

test('registration returns to the first step for an email validation error', function () {
    $this->from(route('register'))
        ->post(route('register'), [
            'name' => 'Email Test',
            'personal_email' => 'not-an-email',
            'year_level' => '1st Year',
            'student_id' => 'EMAIL-001',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
            'terms' => '1',
        ])
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors('personal_email');

    $this->get(route('register'))
        ->assertOk()
        ->assertSee('Step 1 of 2')
        ->assertDontSee('Step 2 of 2')
        ->assertSee('The personal email field must be a valid email address.');
});

test('sign in does not require accepting the agreement again', function () {
    $admin = User::factory()->create([
        'role' => 'admin',
        'password' => 'StrongPassword123!',
    ]);

    $this->post(route('login'), [
        'email' => $admin->email,
        'password' => 'StrongPassword123!',
    ])->assertRedirect();

    $this->assertAuthenticatedAs($admin);
});

test('agreement is shown on sign-up but not on every login', function () {
    $this->get(route('login'))
        ->assertOk()
        ->assertDontSee('name="terms"', false)
        ->assertSee('Practice logic,')
        ->assertSee('one line at a time.')
        ->assertSee('max.php')
        ->assertSee('Login address')
        ->assertSee('placeholder="you@school.edu"', false)
        ->assertSee('inputmode="email"', false)
        ->assertSee('autocomplete="current-password"', false)
        ->assertSee('Forgot password?')
        ->assertSee('Keep me signed in')
        ->assertSee('New here?')
        ->assertSee('Create an account')
        ->assertDontSee('Students and instructors use their Code Logic login address.')
        ->assertDontSee('Trace the loop before you run it')
        ->assertDontSee('Remember me');

    $this->get(route('register'))
        ->assertOk()
        ->assertSee('Practice logic,')
        ->assertSee('one line at a time.')
        ->assertSee('Step 1 of 2')
        ->assertSee('role="progressbar"', false)
        ->assertSee('aria-label="Registration progress"', false)
        ->assertSee('Personal Email Address')
        ->assertSee('placeholder="you@school.edu"', false)
        ->assertSee('placeholder="Enter your password"', false)
        ->assertSee('placeholder="Confirm your password"', false)
        ->assertSee('User Student Name')
        ->assertSee('placeholder="Your Username"', false)
        ->assertSee('placeholder="Student ID Number"', false)
        ->assertSee('Select Student Year Level')
        ->assertDontSee('max.php')
        ->assertDontSee('Build your coding skills, one challenge at a time.')
        ->assertSee('name="terms"', false)
        ->assertSee('required', false)
        ->assertSee('I agree to the')
        ->assertSee(route('legal.terms', ['return' => 'register']));

    $this->from(route('register'))
        ->post(route('register'), [
            'name' => 'Agreement Test',
            'personal_email' => 'agreement@example.test',
            'student_id' => 'AGREE-002',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
            'terms' => '1',
        ])
        ->assertRedirect(route('register'))
        ->assertSessionHasErrors('year_level');

    $this->get(route('register'))->assertSee('checked', false);
});

test('login error shows a summary and marks the email field invalid', function () {
    $this->from(route('login'))
        ->post(route('login'), [
            'email' => 'student@example.test',
            'password' => 'incorrect',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHasErrors('email');

    $this->get(route('login'))
        ->assertOk()
        ->assertSee('Sign-in did not succeed. Check your email and password and try again.')
        ->assertSee('aria-invalid="true"', false)
        ->assertSee('aria-describedby="login-error-banner"', false)
        ->assertSee('Caps Lock is on')
        ->assertSee('login-primary-button');
});

test('public footer destinations open help privacy and terms information', function () {
    $this->get(route('help'))
        ->assertOk()
        ->assertSee('Account help')
        ->assertSee(route('password.request'));

    $this->get(route('legal.privacy'))
        ->assertOk()
        ->assertSee('Privacy overview')
        ->assertSee('Tab switches and changes in window focus may be recorded');

    $this->get(route('legal.terms'))
        ->assertOk()
        ->assertSee('User Agreement & Academic Integrity Policy')
        ->assertSee('Do not copy answers')
        ->assertSee('Back to sign in');

    $this->get(route('legal.terms', ['return' => 'register']))
        ->assertOk()
        ->assertSee('Back to registration')
        ->assertSee('href="'.route('register').'"', false);

    $this->get(route('legal.terms', ['return' => 'https://example.com']))
        ->assertOk()
        ->assertSee('Back to sign in')
        ->assertSee('href="'.route('login').'"', false)
        ->assertDontSee('https://example.com');
});
