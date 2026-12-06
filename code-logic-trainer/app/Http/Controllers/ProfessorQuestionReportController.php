<?php

namespace App\Http\Controllers;

use App\Models\QuestionReport;
use App\Models\Quiz;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class ProfessorQuestionReportController extends Controller
{
    public function index(Request $request)
    {
        $filters = $request->validate([
            'quiz_id' => ['nullable', 'integer', 'min:1'],
        ]);

        if (! empty($filters['quiz_id'])) {
            Quiz::query()
                ->where('professor_id', Auth::id())
                ->findOrFail($filters['quiz_id']);
        }

        $reports = QuestionReport::query()
            ->whereNotNull('quiz_id')
            ->whereHas('quiz', fn ($query) => $query->where('professor_id', Auth::id()))
            ->when(! empty($filters['quiz_id']), fn ($query) => $query->where('quiz_id', $filters['quiz_id']))
            ->with(['quiz:id,title', 'question:id', 'reporter:id,name'])
            ->orderByRaw("CASE WHEN status = 'open' THEN 0 ELSE 1 END")
            ->latest('created_at')
            ->paginate(25)
            ->withQueryString();

        return view('professor.question-reports.index', compact('reports', 'filters'));
    }

    public function update(Request $request, QuestionReport $report)
    {
        abort_unless(
            $report->quiz()->where('professor_id', Auth::id())->exists(),
            404
        );

        $validated = $request->validate([
            'status' => ['required', 'in:resolved,dismissed'],
        ]);

        $report->update([
            'status' => $validated['status'],
            'resolved_at' => now(),
            'resolved_by' => Auth::id(),
        ]);

        return back()->with('status', 'Question report updated.');
    }
}
