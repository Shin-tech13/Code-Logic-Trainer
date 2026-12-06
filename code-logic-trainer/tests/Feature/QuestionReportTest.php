<?php

use App\Models\Question;
use App\Models\QuestionReport;
use App\Models\Quiz;
use App\Models\QuizSession;
use App\Models\SessionParticipant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;

uses(RefreshDatabase::class);

function createQuestionReportQuiz(User $professor, string $title = 'Question report quiz'): array
{
    $quiz = Quiz::create([
        'professor_id' => $professor->id,
        'title' => $title,
        'question_count' => 1,
        'status' => 'ready',
    ]);

    $question = $quiz->questions()->create([
        'question_text' => 'Which answer is correct?',
        'options' => ['Correct', 'Incorrect'],
        'correct_answer' => 'Correct',
        'explanation' => 'The stored answer is correct.',
    ]);

    $session = QuizSession::create([
        'quiz_id' => $quiz->id,
        'professor_id' => $professor->id,
        'language' => 'PHP',
        'topic' => 'Arrays',
        'type' => 'live',
        'status' => 'completed',
        'quiz_code' => 'QR-'.Str::random(8),
    ]);

    return [$quiz, $question, $session];
}

function createCompletedSelfStudyAttemptForReport(User $student, string $status = 'completed'): array
{
    $attempt = QuizSession::create([
        'student_id' => $student->id,
        'language' => 'PHP',
        'topic' => 'Arrays',
        'type' => 'self_study',
        'status' => $status,
    ]);

    $question = $attempt->questions()->create([
        'question_text' => 'Which value should be selected?',
        'options' => [],
        'question_type' => 'fill_in_the_blank',
        'correct_answer' => 'Stored option',
        'accepted_answers' => ['Stored alternate'],
        'explanation' => 'Stored explanation.',
    ]);

    $attempt->update([
        'answers' => [(string) $question->id => 'Stored student answer'],
    ]);

    return [$attempt->fresh(), $question];
}

function createCompletedLiveAttemptForReport(
    User $professor,
    User $student,
    string $title = 'Live report quiz',
    string $participantStatus = 'completed',
): array {
    [$quiz, $question, $session] = createQuestionReportQuiz($professor, $title);
    $participant = SessionParticipant::create([
        'quiz_session_id' => $session->id,
        'student_id' => $student->id,
        'status' => $participantStatus,
        'score' => 0,
        'submitted_at' => $participantStatus === 'completed' ? now() : null,
        'answers' => [(string) $question->id => 'Stored live answer'],
    ]);

    return [$quiz, $question, $session, $participant];
}

function submitQuestionReport($test, User $student, string $attemptType, int $attemptId, Question $question, array $extra = [])
{
    return $test->actingAs($student)->post(
        route('student.question-reports.store'),
        array_merge([
            'attempt_type' => $attemptType,
            'attempt_id' => $attemptId,
            'question_id' => $question->id,
            'reason' => 'wrong_answer',
            'details' => 'Please review this question.',
        ], $extra),
        ['referer' => route('student.dashboard')]
    );
}

test('student can report a completed self-study question using server-side snapshots', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    [$attempt, $question] = createCompletedSelfStudyAttemptForReport($student);

    $this->actingAs($student)
        ->get(route('student.results', $attempt))
        ->assertOk()
        ->assertSee('Report this question')
        ->assertSee('attempt_type" value="self_study', false);

    submitQuestionReport($this, $student, 'self_study', $attempt->id, $question, [
        'question_text_snapshot' => 'Tampered question',
        'correct_answer_snapshot' => 'Tampered answer',
        'options_snapshot' => ['Tampered option'],
        'selected_answer_snapshot' => 'Tampered selection',
        'quiz_id' => 999,
    ])->assertRedirect()
        ->assertSessionHas('question_report_status');

    $report = QuestionReport::query()->sole();

    expect($report->quiz_id)->toBeNull()
        ->and($report->question_id)->toBe($question->id)
        ->and($report->attempt_type)->toBe('self_study')
        ->and($report->attempt_id)->toBe($attempt->id)
        ->and($report->reported_question_id)->toBe($question->id)
        ->and($report->question_text_snapshot)->toBe('Which value should be selected?')
        ->and($report->correct_answer_snapshot)->toBe('Stored option')
        ->and($report->options_snapshot)->toBe([
            'options' => [],
            'accepted_answers' => ['Stored alternate'],
        ])
        ->and($report->selected_answer_snapshot)->toBe('Stored student answer');
});

test('student can report a completed live question using participant answers and quiz ownership', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    [$quiz, $question, $session, $participant] = createCompletedLiveAttemptForReport($professor, $student);

    $this->actingAs($student)
        ->get(route('student.live.complete', $session))
        ->assertOk()
        ->assertSee('Report this question')
        ->assertSee('attempt_type" value="live', false);

    submitQuestionReport($this, $student, 'live', $participant->id, $question)
        ->assertRedirect()
        ->assertSessionHas('question_report_status');

    $report = QuestionReport::query()->sole();

    expect($report->quiz_id)->toBe($quiz->id)
        ->and($report->attempt_type)->toBe('live')
        ->and($report->attempt_id)->toBe($participant->id)
        ->and($report->options_snapshot)->toBe([
            'options' => ['Correct', 'Incorrect'],
            'accepted_answers' => [],
        ])
        ->and($report->selected_answer_snapshot)->toBe('Stored live answer');
});

test('student cannot report a quiz attempt belonging to another student', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $owner = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    $otherStudent = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    [, $question, , $participant] = createCompletedLiveAttemptForReport($professor, $owner);

    submitQuestionReport($this, $otherStudent, 'live', $participant->id, $question)
        ->assertNotFound();

    expect(QuestionReport::query()->count())->toBe(0);
});

test('student cannot report a question from an in-progress self-study attempt', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    [$attempt, $question] = createCompletedSelfStudyAttemptForReport($student, 'active');

    submitQuestionReport($this, $student, 'self_study', $attempt->id, $question)
        ->assertNotFound();

    expect(QuestionReport::query()->count())->toBe(0);
});

test('student cannot report a question from an in-progress live participant attempt', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    [, $question, , $participant] = createCompletedLiveAttemptForReport(
        $professor,
        $student,
        participantStatus: 'in_progress',
    );

    submitQuestionReport($this, $student, 'live', $participant->id, $question)
        ->assertNotFound();

    expect(QuestionReport::query()->count())->toBe(0);
});

test('duplicate reports return a friendly message and create only one row', function () {
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    [$attempt, $question] = createCompletedSelfStudyAttemptForReport($student);

    submitQuestionReport($this, $student, 'self_study', $attempt->id, $question)
        ->assertRedirect();
    submitQuestionReport($this, $student, 'self_study', $attempt->id, $question)
        ->assertRedirect()
        ->assertSessionHas(
            'question_report_status',
            'You have already reported this question for this attempt. Thanks for helping improve the quiz.'
        );

    expect(QuestionReport::query()->count())->toBe(1);
});

test('student cannot report a question from a different quiz in their live attempt', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    [, , , $participant] = createCompletedLiveAttemptForReport($professor, $student, 'Attempt quiz');
    [, $foreignQuestion] = createQuestionReportQuiz($professor, 'Different quiz');

    submitQuestionReport($this, $student, 'live', $participant->id, $foreignQuestion)
        ->assertNotFound();

    expect(QuestionReport::query()->count())->toBe(0);
});

test('instructor cannot view another instructor quiz reports', function () {
    $owner = User::factory()->create(['role' => 'professor']);
    $otherProfessor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    [$quiz, $question, , $participant] = createCompletedLiveAttemptForReport($owner, $student);

    submitQuestionReport($this, $student, 'live', $participant->id, $question);

    $this->actingAs($otherProfessor)
        ->get(route('professor.question-reports.index', ['quiz_id' => $quiz->id]))
        ->assertNotFound();
});

test('self-study reports are excluded from instructor queues and report details are escaped', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    [$selfStudyAttempt, $selfStudyQuestion] = createCompletedSelfStudyAttemptForReport($student);
    submitQuestionReport($this, $student, 'self_study', $selfStudyAttempt->id, $selfStudyQuestion, [
        'details' => 'self-study-only-report-detail',
    ]);

    [$quiz, $question, , $participant] = createCompletedLiveAttemptForReport($professor, $student);
    submitQuestionReport($this, $student, 'live', $participant->id, $question, [
        'details' => '<script>alert("report")</script>',
    ]);

    $this->actingAs($professor)
        ->get(route('professor.question-reports.index'))
        ->assertOk()
        ->assertSee($quiz->title)
        ->assertSee('&lt;script&gt;alert(&quot;report&quot;)&lt;/script&gt;', false)
        ->assertDontSee('<script>alert("report")</script>', false)
        ->assertDontSee('self-study-only-report-detail', false);
});

test('instructor can resolve or dismiss an owned quiz report', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    [, $question, , $participant] = createCompletedLiveAttemptForReport($professor, $student);
    submitQuestionReport($this, $student, 'live', $participant->id, $question);
    $report = QuestionReport::query()->sole();

    $this->actingAs($professor)
        ->patch(route('professor.question-reports.update', $report), ['status' => 'resolved'])
        ->assertRedirect()
        ->assertSessionHas('status', 'Question report updated.');

    expect($report->fresh()->status)->toBe('resolved')
        ->and($report->fresh()->resolved_by)->toBe($professor->id)
        ->and($report->fresh()->resolved_at)->not->toBeNull();
});

test('quiz review links to question reports and shows the open count', function () {
    $professor = User::factory()->create(['role' => 'professor']);
    $student = User::factory()->create(['role' => 'student', 'is_whitelisted' => true]);
    [$quiz, $question, , $participant] = createCompletedLiveAttemptForReport($professor, $student);
    submitQuestionReport($this, $student, 'live', $participant->id, $question);

    $this->actingAs($professor)
        ->get(route('professor.quizzes.show', $quiz))
        ->assertOk()
        ->assertSee('Question reports')
        ->assertSee('(1)')
        ->assertSee(route('professor.question-reports.index', ['quiz_id' => $quiz->id]));
});
