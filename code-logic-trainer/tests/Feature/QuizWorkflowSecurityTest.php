<?php

use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\SessionParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

test('bulk whitelist accepts email lists without single-entry fields', function () {
    $professor = User::factory()->create(['role' => 'professor']);

    $this->actingAs($professor)
        ->post(route('professor.whitelist.store'), [
            'bulk_emails' => "alice@example.test\nbob@example.test",
        ])
        ->assertRedirect();

    expect(\App\Models\WhitelistedStudent::whereIn('email', [
        'alice@example.test',
        'bob@example.test',
    ])->count())->toBe(2);
});

test('single whitelist entries continue to be accepted', function () {
    $professor = User::factory()->create(['role' => 'professor']);

    $this->actingAs($professor)
        ->post(route('professor.whitelist.store'), [
            'name' => 'Alice Example',
            'email' => 'alice@example.test',
        ])
        ->assertRedirect();

    expect(\App\Models\WhitelistedStudent::where('email', 'alice@example.test')->exists())->toBeTrue();
});

test('professor login redirects to the professor dashboard', function () {
    $professor = User::factory()->create([
        'role' => 'professor',
        'password' => bcrypt('password'),
    ]);

    $this->post(route('login'), [
        'email' => $professor->email,
        'password' => 'password',
        'terms' => '1',
    ])->assertRedirect(route('professor.dashboard'));
});

test('whitelisted student login redirects to the student dashboard', function () {
    $student = User::factory()->create([
        'role' => 'student',
        'is_whitelisted' => true,
        'password' => bcrypt('password'),
    ]);

    $this->post(route('login'), [
        'email' => $student->email,
        'password' => 'password',
        'terms' => '1',
    ])->assertRedirect(route('student.dashboard'));
});

test('live quiz submission requires an active participant', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['is_whitelisted' => true]);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Live Quiz',
        'question_count' => 1,
        'status' => 'ready',
    ]);
    $session = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'status' => 'in_progress',
        'type' => 'live',
        'quiz_code' => 'QZ-TEST',
    ]);
    $question = $quiz->questions()->create([
        'question_text' => 'Pick the correct answer.',
        'options' => ['Correct', 'Wrong'],
        'correct_answer' => 'Correct',
        'explanation' => 'Secret live explanation',
    ]);

    $this->actingAs($student)
        ->postJson(route('student.live.submit', $session), [
            'answers' => [$question->id => 'Correct'],
        ])
        ->assertForbidden();
});

test('live quiz score is calculated from stored answers for an active participant', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['is_whitelisted' => true]);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Live Quiz',
        'question_count' => 1,
        'status' => 'ready',
    ]);
    $session = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'status' => 'in_progress',
        'type' => 'live',
        'quiz_code' => 'QZ-LIVE',
    ]);
    $question = $quiz->questions()->create([
        'question_text' => 'Pick the correct answer.',
        'options' => ['Correct', 'Wrong'],
        'correct_answer' => 'Correct',
        'explanation' => 'Secret live explanation',
    ]);
    $participant = SessionParticipant::create([
        'quiz_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => 'joined',
    ]);

    $this->actingAs($student)
        ->postJson(route('student.live.submit', $session), [
            'answers' => [$question->id => 'Wrong'],
            'score' => 1,
        ])
        ->assertOk()
        ->assertJsonPath('score', 0);

    expect($participant->fresh()->score)->toBe(0)
        ->and($participant->fresh()->status)->toBe('completed');

    $this->get(route('student.live.complete', $session))
        ->assertOk()
        ->assertSee('Question 1')
        ->assertSee('Your answer:')
        ->assertSee('Wrong')
        ->assertSee('Correct answer:')
        ->assertSee('Correct')
        ->assertSee('Secret live explanation');
});

test('live bonus throws are scored by the server only for correct answers', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['is_whitelisted' => true]);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Dart bonus quiz',
        'question_count' => 2,
        'status' => 'ready',
        'dart_mode' => 'bonus_throw',
    ]);
    $session = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'status' => 'in_progress',
        'type' => 'live',
        'dart_mode' => 'bonus_throw',
        'quiz_code' => 'QZ-DART',
    ]);
    $correct = $quiz->questions()->create([
        'question_text' => 'First question.',
        'options' => ['Correct', 'Wrong'],
        'correct_answer' => 'Correct',
        'explanation' => 'Correct answer.',
    ]);
    $incorrect = $quiz->questions()->create([
        'question_text' => 'Second question.',
        'options' => ['Correct', 'Wrong'],
        'correct_answer' => 'Correct',
        'explanation' => 'Correct answer.',
    ]);
    $participant = SessionParticipant::create([
        'quiz_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => 'joined',
    ]);

    $this->actingAs($student)
        ->postJson(route('student.live.submit', $session), [
            'answers' => [$correct->id => 'Correct', $incorrect->id => 'Wrong'],
            'dart_throws' => [
                $correct->id => ['x' => 0.5, 'y' => 0.5],
                $incorrect->id => ['x' => 0.5, 'y' => 0.5],
            ],
            'score' => 2,
            'dart_bonus_points' => 999,
        ])
        ->assertOk()
        ->assertJsonPath('score', 1)
        ->assertJsonPath('correct_answer_points', 1)
        ->assertJsonPath('node_bonus', 50)
        ->assertJsonPath('node_earned', 100);

    expect($participant->fresh()->score)->toBe(1)
        ->and($participant->fresh()->node_bonus)->toBe(50)
        ->and($participant->fresh()->node_earned)->toBe(100);
});

test('live quiz controls show accessible confirmation and dart target choices without revealing answers', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['is_whitelisted' => true]);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Live dart quiz',
        'question_count' => 1,
        'status' => 'ready',
        'dart_mode' => 'bonus_throw',
    ]);
    $session = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'status' => 'in_progress',
        'type' => 'live',
        'dart_mode' => 'bonus_throw',
        'quiz_code' => 'QZ-ACCESS',
    ]);
    $quiz->questions()->create([
        'question_text' => 'Pick the correct answer.',
        'options' => ['Correct', 'Wrong'],
        'correct_answer' => 'Correct',
        'explanation' => 'Secret live explanation',
    ]);
    SessionParticipant::create([
        'quiz_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => 'joined',
    ]);

    $this->actingAs($student)
        ->get(route('student.live.take', $session))
        ->assertOk()
        ->assertSee('student-live-take-page', false)
        ->assertSee('No time limit')
        ->assertSee('Correct-answer Points')
        ->assertSee('Potential NODE this session')
        ->assertSee('Choose an answer, then choose it again to lock it in.')
        ->assertSee('This is a focus signal, not a conclusion about intent.')
        ->assertSee('Bullseye (+50 NODE)')
        ->assertSee('role="progressbar"', false)
        ->assertSee('role="img"', false)
        ->assertDontSee('Secret live explanation')
        ->assertDontSee('ambient-orb', false)
        ->assertDontSee('app-glass-panel', false);
});

test('multiplier round requires one valid throw for every correct answer before completion', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['is_whitelisted' => true]);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Multiplier quiz',
        'question_count' => 1,
        'status' => 'ready',
        'dart_mode' => 'multiplier_round',
    ]);
    $session = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'status' => 'in_progress',
        'type' => 'live',
        'dart_mode' => 'multiplier_round',
        'quiz_code' => 'QZ-MULTI',
    ]);
    $question = $quiz->questions()->create([
        'question_text' => 'Pick the correct answer.',
        'options' => ['Correct', 'Wrong'],
        'correct_answer' => 'Correct',
        'explanation' => 'Correct answer.',
    ]);
    $participant = SessionParticipant::create([
        'quiz_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => 'joined',
    ]);

    $this->actingAs($student)
        ->get(route('student.live.take', $session))
        ->assertOk()
        ->assertSee('Bonus dart round')
        ->assertSee('Bullseye (+50 NODE)')
        ->assertSee('Save NODE results again')
        ->assertSee('role="img"', false);

    $this->actingAs($student)
        ->postJson(route('student.live.submit', $session), [
            'answers' => [$question->id => 'Correct'],
        ])
        ->assertOk()
        ->assertJsonPath('bonus_round', true)
        ->assertJsonPath('darts_available', 1);

    expect($participant->fresh()->bonus_pending)->toBeTrue();

    $this->postJson(route('student.live.bonus', $session), [
        'dart_throws' => [['x' => 0.5, 'y' => 0.34]],
    ])
        ->assertOk()
    ->assertJsonPath('node_bonus', 25)
    ->assertJsonPath('node_earned', 100);

    expect($participant->fresh()->status)->toBe('completed')
        ->and($participant->fresh()->bonus_pending)->toBeFalse()
    ->and($participant->fresh()->node_bonus)->toBe(25)
    ->and($participant->fresh()->score)->toBe(1);
});

test('live answer matching ignores generated leading and trailing whitespace', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['is_whitelisted' => true]);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Live Quiz',
        'question_count' => 1,
        'status' => 'ready',
    ]);
    $session = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'status' => 'in_progress',
        'type' => 'live',
        'quiz_code' => 'QZ-SPACE',
    ]);
    $question = $quiz->questions()->create([
        'question_text' => 'Pick the correct answer.',
        'options' => [' Correct ', ' Wrong '],
        'correct_answer' => ' Correct ',
        'explanation' => 'Explanation',
    ]);
    $participant = SessionParticipant::create([
        'quiz_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => 'joined',
    ]);

    $this->actingAs($student)
        ->postJson(route('student.live.submit', $session), [
            'answers' => [$question->id => 'Correct'],
        ])
        ->assertOk()
        ->assertJsonPath('score', 1);

    expect($participant->fresh()->answers[$question->id])->toBe('Correct');
});

test('live quiz answer keys are not rendered to students', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['is_whitelisted' => true]);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Live Quiz',
        'question_count' => 1,
        'status' => 'ready',
    ]);
    $session = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'status' => 'in_progress',
        'type' => 'live',
        'quiz_code' => 'QZ-VIEW',
    ]);
    $quiz->questions()->create([
        'question_text' => 'Pick the correct answer.',
        'options' => ['Correct', 'Wrong'],
        'correct_answer' => 'Correct',
        'explanation' => 'Secret live explanation',
    ]);
    SessionParticipant::create([
        'quiz_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => 'joined',
    ]);

    $this->actingAs($student)
        ->get(route('student.live.take', $session))
        ->assertOk()
        ->assertDontSee('data-correct')
        ->assertDontSee('Secret live explanation');
});

test('live fill-in-the-blank answers are graded with case and whitespace normalization', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['is_whitelisted' => true]);
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => 'Fill-in-the-blank quiz',
        'question_count' => 1,
        'status' => 'ready',
        'quiz_format' => 'fill_in_the_blank',
    ]);
    $session = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'status' => 'in_progress',
        'type' => 'live',
        'quiz_code' => 'QZ-FILL',
    ]);
    $question = $quiz->questions()->create([
        'question_text' => 'A PHP array traversal keyword is _____.',
        'options' => [],
        'question_type' => 'fill_in_the_blank',
        'correct_answer' => 'foreach',
        'accepted_answers' => ['foreach', 'for each'],
        'explanation' => 'foreach iterates over each array item.',
    ]);
    $participant = SessionParticipant::create([
        'quiz_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => 'joined',
    ]);

    $this->actingAs($student)
        ->get(route('student.live.take', $session))
        ->assertOk()
        ->assertSee('Type a short answer')
        ->assertDontSee('foreach iterates');

    $this->postJson(route('student.live.submit', $session), [
        'answers' => [$question->id => ' FOR EACH '],
    ])
        ->assertOk()
        ->assertJsonPath('score', 1);

    expect($participant->fresh()->answers[$question->id])->toBe('FOR EACH');

    $this->get(route('student.live.complete', $session))
        ->assertOk()
        ->assertSee('FOR EACH')
        ->assertSee('Correct answer:')
        ->assertSee('foreach iterates over each array item.');
});
