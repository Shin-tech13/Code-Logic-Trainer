<?php

use App\Models\AnalyticsEvent;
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
        ->assertSee('Practice weakest topic')
        ->assertSee(route('student.dashboard', [
            'practice_topic' => 'Arrays',
            'practice_language' => 'PHP',
        ]).'#topic');
});

test('new students see a low-pressure action-first dashboard instead of zero counters', function () {
    /** @var \Tests\TestCase $this */
    $student = User::factory()->create([
        'role' => 'student',
        'is_whitelisted' => true,
        'node_balance' => 0,
        'quiz_streak' => 0,
    ]);

    $this->actingAs($student)
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertSee("Today's practice", false)
        ->assertSee('One quiz, one step forward')
        ->assertSee('Your first quiz earns 50 NODE')
        ->assertDontSee('>0 NODE', false)
        ->assertDontSee('0-day practice streak')
        ->assertSee('Practice goals for today')
        ->assertSee('Choose your next topic')
        ->assertSee('Each 200 NODE marks a new practice level')
        ->assertDontSee('Reward not active')
        ->assertDontSee('quest bonuses are not enabled')
        ->assertDontSee('not configured yet')
        ->assertDontSee('Class rankings are not available yet')
        ->assertDontSee('Scheduled start times and countdowns are not published here yet')
        ->assertSee('Answer 10 PHP questions')
        ->assertSee('Build a quiz from a PDF')
        ->assertSee('Cassie is thinking')
        ->assertSee('Cassie hit a snag')
        ->assertSee('student-generation-progress-fill', false)
        ->assertSee('Cancel generation')
        ->assertSee('Start a quiz')
        ->assertDontSee('Choose your next practice')
        ->assertSee('<details>', false);
});

test('daily quest progress uses the student’s recorded quiz and challenge events', function () {
    /** @var \Tests\TestCase $this */
    $student = User::factory()->create([
        'role' => 'student',
        'is_whitelisted' => true,
        'node_balance' => 135,
        'quiz_streak' => 2,
    ]);
    $now = now();

    AnalyticsEvent::query()->create([
        'user_id' => $student->id,
        'role' => 'student',
        'language' => 'PHP',
        'event_type' => 'answer_submitted',
        'payload' => ['is_correct' => true],
        'occurred_at' => $now,
    ]);
    AnalyticsEvent::query()->create([
        'user_id' => $student->id,
        'role' => 'student',
        'language' => 'PHP',
        'event_type' => 'attempt_completed',
        'payload' => ['score' => 8, 'question_count' => 10],
        'occurred_at' => $now,
    ]);
    AnalyticsEvent::query()->create([
        'user_id' => $student->id,
        'role' => 'student',
        'language' => 'PHP',
        'event_type' => 'challenge_run',
        'payload' => ['passed' => false],
        'occurred_at' => $now,
    ]);

    $this->actingAs($student)
        ->get(route('student.dashboard'))
        ->assertOk()
        ->assertSee('Progress 1 / 10')
        ->assertSee('Progress 1 / 1')
        ->assertSee('135 / 200 NODE')
        ->assertSee('Practice activity over the last seven days');
});
