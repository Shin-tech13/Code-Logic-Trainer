<?php

use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;
use App\Models\User;
use App\Http\Controllers\StudentQuizController;
use App\Http\Controllers\StudentLiveQuizController;
use App\Http\Controllers\StudentQuestionReportController;
use App\Http\Controllers\ProfessorQuizController;
use App\Http\Controllers\ProfessorQuestionReportController;
use App\Http\Controllers\ProfessorSessionController;
use App\Http\Controllers\WhitelistController;
use App\Http\Controllers\CodeChallengeController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\AdminUserController;
use App\Http\Controllers\Auth\MustChangePasswordController;
use App\Http\Controllers\ProfessorStudentController;
use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\SuperAdminController;
use Illuminate\Http\Request;

Route::view('/help', 'auth.help')->name('help');
Route::view('/privacy', 'auth.privacy')->name('legal.privacy');
Route::get('/terms', function (Request $request) {
    return view('auth.terms', [
        'returnToRegistration' => $request->query('return') === 'register',
    ]);
})->name('legal.terms');

// Route signed-in users to their role dashboard.
Route::get('/', function () {
    $user = Auth::user();

    if (! $user instanceof User) {
        return redirect()->route('login');
    }

    abort_unless(
        $user->isApproved() && in_array($user->role, User::ROLES, true),
        403,
        'This account is not authorized to access the application.'
    );

    if ($user->isSuperAdmin()) {
        return redirect()->route('super-admin.dashboard');
    }

    if ($user->isAdmin()) {
        return redirect()->route('users.index');
    }

    return $user->isProfessor()
        ? redirect()->route('professor.dashboard')
        : redirect()->route('student.dashboard');
});

// Keep Breeze's dashboard URL role-aware.
Route::get('/dashboard', function () {
    $user = Auth::user();

    if (! ($user instanceof User)) {
        abort(403);
    }

    if ($user->isSuperAdmin()) {
        return redirect()->route('super-admin.dashboard');
    }

    if ($user->isAdmin()) {
        return redirect()->route('users.index');
    }

    return $user->isProfessor()
        ? redirect()->route('professor.dashboard')
        : redirect()->route('student.dashboard');
})->middleware(['auth', 'account-approved'])->name('dashboard');

Route::middleware(['auth', 'account-approved', 'user-directory'])->prefix('users')->name('users.')->group(function () {
    Route::get('/', [AdminUserController::class, 'index'])->name('index');
    Route::post('/{user}/approve', [AdminUserController::class, 'approve'])->name('approve');
});

Route::middleware(['auth', 'account-approved', 'admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/users/create', [AdminUserController::class, 'create'])->name('users.create');
    Route::post('/users', [AdminUserController::class, 'store'])->name('users.store');
    Route::patch('/users/{user}/role', [AdminUserController::class, 'updateRole'])->name('users.role.update');
    Route::patch('/users/{user}/status', [AdminUserController::class, 'updateStatus'])->name('users.status.update');
});

Route::middleware(['auth', 'account-approved', 'super-admin'])->prefix('super-admin')->name('super-admin.')->group(function () {
    Route::get('/', [SuperAdminController::class, 'dashboard'])->name('dashboard');
    Route::get('/accounts', [SuperAdminController::class, 'accounts'])->name('accounts.index');
    Route::patch('/accounts/{user}/role', [SuperAdminController::class, 'updateRole'])->name('accounts.role.update');
    Route::patch('/accounts/{user}/status', [SuperAdminController::class, 'updateStatus'])->name('accounts.status.update');
    Route::delete('/accounts/{user}', [SuperAdminController::class, 'destroy'])->name('accounts.destroy');
    Route::get('/settings', [SuperAdminController::class, 'settings'])->name('settings');
    Route::patch('/settings', [SuperAdminController::class, 'updateSettings'])->name('settings.update');
    Route::get('/audit-logs', [SuperAdminController::class, 'auditLogs'])->name('audit-logs');
});

// Professor routes
Route::middleware(['auth', 'account-approved', 'professor'])->prefix('professor')->name('professor.')->group(function () {
    Route::get('/dashboard', [ProfessorQuizController::class, 'index'])->name('dashboard');
    Route::get('/students', [ProfessorStudentController::class, 'index'])->name('students.index');
    Route::post('/classrooms', [ProfessorStudentController::class, 'storeClassroom'])->name('classrooms.store');
    Route::post('/classrooms/assign-student', [ProfessorStudentController::class, 'assignToClass'])->name('classrooms.students.assign');
    Route::delete('/classroom-email-assignments/{assignment}', [ProfessorStudentController::class, 'removeEmailAssignment'])->name('classroom-email-assignments.destroy');
    Route::get('/students/{student}/edit', [ProfessorStudentController::class, 'edit'])->name('students.edit');
    Route::patch('/students/{student}', [ProfessorStudentController::class, 'update'])->name('students.update');

    // Whitelist management
    Route::get('/whitelist', [WhitelistController::class, 'index'])->name('whitelist.index');
    Route::post('/whitelist', [WhitelistController::class, 'store'])->name('whitelist.store');
    Route::delete('/whitelist/{student}', [WhitelistController::class, 'destroy'])->name('whitelist.destroy');

    // Document upload and quiz generation
    Route::post('/quizzes/generate', [ProfessorQuizController::class, 'uploadAndGenerate'])
        ->middleware('throttle:quiz-generation')
        ->name('quizzes.generate');
    Route::post('/quizzes/generate/cancel', [ProfessorQuizController::class, 'cancelGeneration'])
        ->name('quizzes.generate.cancel');
    Route::get('/question-reports', [ProfessorQuestionReportController::class, 'index'])->name('question-reports.index');
    Route::patch('/question-reports/{report}', [ProfessorQuestionReportController::class, 'update'])->name('question-reports.update');
    Route::get('/quizzes/{quiz}', [ProfessorQuizController::class, 'show'])->name('quizzes.show');
    Route::get('/quizzes/{quiz}/analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');
    Route::get('/quizzes/{quiz}/analytics', [AnalyticsController::class, 'professor'])->name('analytics.show');
    Route::patch('/quizzes/{quiz}/settings', [ProfessorQuizController::class, 'updateSettings'])->name('quizzes.settings.update');
    Route::delete('/quizzes/{quiz}', [ProfessorQuizController::class, 'destroy'])->name('quizzes.destroy');

    // Live quiz sessions
    Route::get('/quizzes/{quiz}/sessions/create', [ProfessorSessionController::class, 'create'])->name('sessions.create');
    Route::post('/quizzes/{quiz}/launch', [ProfessorSessionController::class, 'launch'])->name('sessions.launch');
    Route::get('/sessions/{session}/lobby', [ProfessorSessionController::class, 'lobby'])->name('sessions.lobby');
    Route::get('/sessions/{session}/status', [ProfessorSessionController::class, 'lobbyStatus'])->name('sessions.status');
    Route::get('/sessions/{session}/summary', [ProfessorSessionController::class, 'summary'])->name('sessions.summary');
    Route::get('/sessions/{session}/participants', [ProfessorSessionController::class, 'participants'])->name('sessions.participants');
    Route::get('/sessions/{session}/participants/{participant}', [ProfessorSessionController::class, 'participant'])->name('sessions.participants.show');
    Route::get('/sessions/{session}/export', [ProfessorSessionController::class, 'export'])->name('sessions.export');
    Route::patch('/sessions/{session}/timer', [ProfessorSessionController::class, 'updateTimer'])->name('sessions.timer.update');
    Route::post('/sessions/{session}/start', [ProfessorSessionController::class, 'start'])->name('sessions.start');
    Route::post('/sessions/{session}/end', [ProfessorSessionController::class, 'end'])->name('sessions.end');
});

// Student self-study routes
Route::middleware(['auth', 'account-approved', 'student', 'whitelisted'])->prefix('student')->name('student.')->group(function () {
    Route::get('/dashboard', [StudentQuizController::class, 'index'])->name('dashboard');
    Route::get('/history', [StudentQuizController::class, 'history'])->name('history');
    Route::get('/progress', [AnalyticsController::class, 'student'])->name('progress');
    Route::post('/quiz/generate', [StudentQuizController::class, 'generate'])
        ->middleware('throttle:quiz-generation')
        ->name('quiz.generate');
    Route::post('/quiz/generate-from-document', [StudentQuizController::class, 'generateFromDocument'])
        ->middleware('throttle:quiz-generation')
        ->name('quiz.generate.document');
    Route::post('/quiz/generate-from-document/cancel', [StudentQuizController::class, 'cancelDocumentGeneration'])
        ->name('quiz.generate.document.cancel');
    Route::get('/quiz/{session}/play', [StudentQuizController::class, 'play'])->name('play');
    Route::post('/quiz/{session}/answer', [StudentQuizController::class, 'answer'])->name('quiz.answer');
    Route::post('/quiz/{session}/dart', [StudentQuizController::class, 'recordDartThrow'])->name('quiz.dart');
    Route::post('/quiz/{session}/submit', [StudentQuizController::class, 'submit'])->name('quiz.submit');
    Route::post('/quiz/{session}/bonus', [StudentQuizController::class, 'finishDartBonus'])->name('quiz.bonus');
    Route::get('/quiz/{session}/results', [StudentQuizController::class, 'results'])->name('results');
    Route::post('/question-reports', [StudentQuestionReportController::class, 'store'])
        ->middleware('throttle:5,1')
        ->name('question-reports.store');

    Route::middleware('student')->group(function () {
        Route::get('/challenges', [CodeChallengeController::class, 'index'])->name('challenges.index');
        Route::get('/challenges/{challenge}', [CodeChallengeController::class, 'show'])->name('challenges.show');
        Route::post('/challenges/{challenge}/run', [CodeChallengeController::class, 'run'])
            ->middleware('throttle:10,1')
            ->name('challenges.run');
    });
});

// Student live-quiz routes
Route::middleware(['auth', 'account-approved', 'student'])->prefix('live')->name('student.live.')->group(function () {
    Route::get('/join', [StudentLiveQuizController::class, 'join'])->name('join');
    Route::post('/join', [StudentLiveQuizController::class, 'joinSession'])->name('join.store');
    Route::get('/session/{session}/lobby', [StudentLiveQuizController::class, 'lobby'])->name('lobby');
    Route::get('/session/{session}/status', [StudentLiveQuizController::class, 'lobbyStatus'])->name('status');
    Route::get('/session/{session}/take', [StudentLiveQuizController::class, 'take'])->name('take');
    Route::post('/session/{session}/heartbeat', [StudentLiveQuizController::class, 'heartbeat'])
        ->middleware('throttle:60,1')
        ->name('heartbeat');
    Route::post('/session/{session}/flag-tab-switch', [StudentLiveQuizController::class, 'flagTabSwitch'])->name('flag-tab-switch');
    Route::post('/session/{session}/progress', [StudentLiveQuizController::class, 'saveProgress'])->name('progress');
    Route::post('/session/{session}/submit', [StudentLiveQuizController::class, 'submit'])->name('submit');
    Route::post('/session/{session}/bonus', [StudentLiveQuizController::class, 'finishDartBonus'])->name('bonus');
    Route::get('/session/{session}/complete', [StudentLiveQuizController::class, 'complete'])->name('complete');
});

Route::middleware(['auth', 'account-approved'])->group(function () {
    Route::get('/password/first-login', [MustChangePasswordController::class, 'create'])
        ->name('password.first-login');
    Route::put('/password/first-login', [MustChangePasswordController::class, 'store'])
        ->name('password.first-login.update');

    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

require __DIR__ . '/auth.php';
