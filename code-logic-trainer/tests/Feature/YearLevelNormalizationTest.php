<?php

use App\Models\User;
use App\Support\YearLevel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;

uses(RefreshDatabase::class);

test('registration normalizes accepted year level variants', function (string $input, string $expected) {
    Notification::fake();

    $this->from(route('register'))
        ->post(route('register'), [
            'name' => 'Year Level Student',
            'personal_email' => 'year-level-registration@example.test',
            'year_level' => $input,
            'student_id' => 'YEAR-LEVEL-001',
            'password' => 'StrongPassword123!',
            'password_confirmation' => 'StrongPassword123!',
            'terms' => '1',
        ])
        ->assertRedirect(route('register.confirmation'));

    expect(User::query()->where('personal_email', 'year-level-registration@example.test')->value('year_level'))
        ->toBe($expected);
})->with([
    'digit one' => ['1', '1st Year'],
    'ordinal one' => ['1st', '1st Year'],
    'uppercase one' => ['1ST YEAR', '1st Year'],
    'year before number' => ['year 1', '1st Year'],
    'extra spaces' => ['  1st   year ', '1st Year'],
    'hyphenated one' => ['1st-year', '1st Year'],
    'digit two' => ['2', '2nd Year'],
    'ordinal two' => ['2nd', '2nd Year'],
    'uppercase three' => ['3RD', '3rd Year'],
    'digit four' => ['4', '4th Year'],
    'ordinal five' => ['5th year', '5th Year'],
    'third year full registration' => ['3rd year', '3rd Year'],
]);

test('registration rejects invalid year levels with the step two message', function (string $input) {
    $response = $this->from(route('register'))->post(route('register'), [
        'name' => 'Invalid Year Level Student',
        'personal_email' => 'invalid-year-level@example.test',
        'year_level' => $input,
        'student_id' => 'YEAR-LEVEL-INVALID',
        'password' => 'StrongPassword123!',
        'password_confirmation' => 'StrongPassword123!',
        'terms' => '1',
    ]);

    $response->assertRedirect(route('register'))
        ->assertSessionHasErrors('year_level')
        ->assertSessionHas('errors', fn ($errors) => $errors->first('year_level') === YearLevel::VALIDATION_MESSAGE);

    $this->get(route('register'))
        ->assertOk()
        ->assertSee('Step 2 of 2')
        ->assertSee(YearLevel::VALIDATION_MESSAGE);

    expect(User::query()->where('personal_email', 'invalid-year-level@example.test')->exists())->toBeFalse();
})->with([
    'zero' => ['0'],
    'six' => ['6'],
    'no number' => ['freshman'],
    'empty' => [''],
    'ambiguous' => ['1st 2nd year'],
    'overlong' => [str_repeat('x', 31)],
    'overlong whitespace' => [str_repeat(' ', 30).'1'],
]);

test('professor student edits normalize numeric and label year-level values', function (string $input) {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create([
        'role' => 'student',
        'personal_email' => 'managed-year-level@example.test',
        'created_by_user_id' => $professor->id,
        'year_level' => '1st Year',
    ]);

    $this->actingAs($professor)
        ->patch(route('professor.students.update', $student), [
            'name' => $student->name,
            'personal_email' => $student->personal_email,
            'year_level' => $input,
            'student_id' => 'MANAGED-YEAR-LEVEL-001',
        ])
        ->assertRedirect(route('professor.students.edit', $student));

    expect($student->fresh()->year_level)->toBe('2nd Year');
})->with([
    'digit two' => ['2'],
    'uppercase ordinal two' => ['2ND YEAR'],
]);

test('professor student edits reject invalid year-level values without changing the saved value', function (string $input) {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create([
        'role' => 'student',
        'personal_email' => 'managed-invalid-year-level@example.test',
        'created_by_user_id' => $professor->id,
        'year_level' => '1st Year',
    ]);

    $this->actingAs($professor)
        ->from(route('professor.students.edit', $student))
        ->patch(route('professor.students.update', $student), [
            'name' => $student->name,
            'personal_email' => $student->personal_email,
            'year_level' => $input,
            'student_id' => 'MANAGED-YEAR-LEVEL-INVALID',
        ])
        ->assertRedirect(route('professor.students.edit', $student))
        ->assertSessionHasErrors('year_level')
        ->assertSessionHas('errors', fn ($errors) => $errors->first('year_level') === YearLevel::VALIDATION_MESSAGE);

    expect($student->fresh()->year_level)->toBe('1st Year');
})->with([
    'six' => ['6'],
    'no number' => ['freshman'],
]);
