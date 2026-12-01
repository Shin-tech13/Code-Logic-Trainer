<?php

use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

function createDashboardExperienceQuiz(User $professor, string $title): Quiz
{
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => $title,
        'question_count' => 1,
        'status' => 'ready',
    ]);

    $quiz->questions()->create([
        'question_text' => 'Which value is correct?',
        'options' => ['A', 'B'],
        'correct_answer' => 'A',
        'explanation' => 'A is correct.',
    ]);

    return $quiz;
}

test('student dashboard lists only roster-eligible live quizzes and offers the existing join flow', function () {
    /** @var \Tests\TestCase $this */
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create([
        'role' => 'student',
        'is_whitelisted' => true,
        'personal_email' => 'listed@example.test',
    ]);
    $outsider = User::factory()->create([
        'role' => 'student',
        'is_whitelisted' => true,
        'personal_email' => 'outside@example.test',
    ]);
    $quiz = createDashboardExperienceQuiz($professor, 'Roster-only live quiz');
    $session = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'quiz_code' => 'ROST1234',
        'type' => 'live',
        'status' => 'waiting',
        'roster_mode' => 'manual',
    ]);
    $session->invitees()->create([
        'user_id' => $student->id,
        'email' => 'listed@example.test',
    ]);

    $this->actingAs($student)
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertSee('Live quizzes')
        ->assertSee('Roster-only live quiz')
        ->assertSee('Join quiz')
        ->assertSee('ROST1234');

    $this->actingAs($outsider)
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertDontSee('Roster-only live quiz')
        ->assertDontSee('ROST1234');

    $this->actingAs($student)
        ->post(route('student.live.join.store'), ['quiz_code' => 'ROST1234'])
        ->assertRedirect(route('student.live.lobby', $session));
});

test('student dashboard links to an active quiz and shows recent scores with a prefilled focus topic', function () {
    /** @var \Tests\TestCase $this */
    $student = User::factory()->create([
        'role' => 'student',
        'is_whitelisted' => true,
    ]);

    $completedQuiz = QuizSession::create([
        'student_id' => $student->id,
        'language' => 'PHP',
        'topic' => 'Arrays',
        'score' => 1,
        'status' => 'completed',
        'type' => 'self_study',
    ]);
    $completedQuiz->questions()->create([
        'question_text' => 'Which value is correct?',
        'options' => ['A', 'B'],
        'correct_answer' => 'A',
        'explanation' => 'A is correct.',
    ]);
    $activeQuiz = QuizSession::create([
        'student_id' => $student->id,
        'language' => 'PHP',
        'topic' => 'Loops',
        'status' => 'active',
        'type' => 'self_study',
    ]);

    $this->actingAs($student)
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertSee('Continue quiz')
        ->assertSee(route('student.play', $activeQuiz))
        ->assertSee('Recent progress')
        ->assertSee('Arrays')
        ->assertSee('100%')
        ->assertSee('Practice this topic')
        ->assertSee(route('student.dashboard', [
            'practice_topic' => 'Arrays',
            'practice_language' => 'PHP',
        ]).'#topic');
});
