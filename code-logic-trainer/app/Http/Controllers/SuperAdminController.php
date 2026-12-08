<?php

namespace App\Http\Controllers;

use App\Exceptions\FinalSuperAdminException;
use App\Models\AuditLog;
use App\Models\PlatformSetting;
use App\Models\User;
use App\Services\AuditLogPresenter;
use App\Services\PlatformOverviewService;
use App\Services\PlatformSettingsService;
use App\Services\SuperAdminGuardrail;
use App\Services\SystemHealthCheckService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SuperAdminController extends Controller
{
    public function dashboard(PlatformOverviewService $overview): View
    {
        return view('super-admin.dashboard', $overview->data());
    }

    public function accounts(Request $request): View
    {
        $statusFilter = $request->validate([
            'status' => ['nullable', Rule::in(['all', 'active', 'suspended'])],
        ])['status'] ?? 'all';

        $users = User::query()
            ->when($statusFilter === 'active', fn ($query) => $query->where('account_status', 'approved'))
            ->when($statusFilter === 'suspended', fn ($query) => $query->where('account_status', 'suspended'))
            ->orderByRaw("CASE WHEN role = 'super_admin' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        return view('super-admin.accounts', [
            'users' => $users,
            'statusFilter' => $statusFilter,
            'activeSuperAdminCount' => User::query()
                ->where('role', User::ROLE_SUPER_ADMIN)
                ->where('account_status', 'approved')
                ->count(),
            'roles' => User::GOVERNANCE_ASSIGNABLE_ROLES,
        ]);
    }

    public function updateRole(
        Request $request,
        User $user,
        SuperAdminGuardrail $guardrail,
        PlatformSettingsService $settings,
    ): RedirectResponse {
        if ($user->isSuperAdmin() || $request->input('role') === User::ROLE_SUPER_ADMIN) {
            AuditLog::record('privilege.escalation.denied', $user, [
                'attempted_action' => 'role.change',
                'requested_role' => $request->input('role') === User::ROLE_SUPER_ADMIN
                    ? User::ROLE_SUPER_ADMIN
                    : 'protected_super_admin',
            ], 'denied');

            abort(403, 'Super admin roles are provisioned and recovered through the CLI.');
        }

        $validated = $request->validate([
            'role' => ['required', Rule::in(User::GOVERNANCE_ASSIGNABLE_ROLES)],
            'reason' => ['nullable', 'string', 'max:1000'],
        ]);
        $this->authorize('updateRole', [$user, $validated['role']]);

        $before = $user->role;
        if ($before === $validated['role']) {
            return back()->with('status', 'No role change was needed.');
        }

        if ($validated['role'] === User::ROLE_PROFESSOR
            && ! $settings->emailDomainAllowed('professor', (string) $user->personal_email)) {
            throw ValidationException::withMessages([
                'role' => 'This account email domain is not approved for professor accounts.',
            ]);
        }

        $reason = trim((string) ($validated['reason'] ?? ''));
        try {
            DB::transaction(function () use ($guardrail, $user, $validated, $before, $reason): void {
                $guardrail->update($user, [
                    'role' => $validated['role'],
                    'is_whitelisted' => $validated['role'] === User::ROLE_STUDENT,
                ]);
                $metadata = [
                    'before' => $before,
                    'after' => $validated['role'],
                ];
                if ($reason !== '') {
                    $metadata['reason'] = $reason;
                }
                AuditLog::record('role.changed', $user, $metadata);
                if ($validated['role'] === User::ROLE_ADMIN && $before !== User::ROLE_ADMIN) {
                    AuditLog::record('admin.created', $user, [
                        'role' => User::ROLE_ADMIN,
                        'previous_role' => $before,
                    ]);
                }
            });
        } catch (FinalSuperAdminException $exception) {
            throw ValidationException::withMessages(['role' => $exception->getMessage()]);
        }

        return back()->with('status', $user->name.'’s role has been updated.');
    }

    public function updateStatus(Request $request, User $user, SuperAdminGuardrail $guardrail): RedirectResponse
    {
        $validated = $request->validate([
            'status' => ['required', Rule::in(['pending', 'approved', 'suspended'])],
        ]);
        $this->authorize('updateStatus', $user);

        $before = $user->account_status;
        try {
            DB::transaction(function () use ($guardrail, $user, $validated, $before): void {
                $guardrail->update($user, [
                    'account_status' => $validated['status'],
                    'approved_at' => match ($validated['status']) {
                        'approved' => now(),
                        'pending' => null,
                        default => $user->approved_at,
                    },
                    'approved_by_user_id' => match ($validated['status']) {
                        'approved' => Auth::id(),
                        'pending' => null,
                        default => $user->approved_by_user_id,
                    },
                ]);
                AuditLog::record(
                    $validated['status'] === 'suspended' ? 'account.suspended' : 'account.status.changed',
                    $user,
                    ['before' => $before, 'after' => $validated['status']],
                );
            });
        } catch (FinalSuperAdminException $exception) {
            throw ValidationException::withMessages(['status' => $exception->getMessage()]);
        }

        return back()->with('status', $user->name.'’s account status has been updated.');
    }

    public function destroy(User $user, SuperAdminGuardrail $guardrail): RedirectResponse
    {
        $this->authorize('delete', $user);

        try {
            DB::transaction(function () use ($guardrail, $user): void {
                $guardrail->delete($user);
                AuditLog::record('account.deleted', $user, [
                    'role' => $user->role,
                    'account_status' => $user->account_status,
                ]);
            });
        } catch (FinalSuperAdminException $exception) {
            throw ValidationException::withMessages(['account' => $exception->getMessage()]);
        }

        return back()->with('status', 'Account deleted.');
    }

    public function settings(PlatformSettingsService $settings, SystemHealthCheckService $health): View
    {
        $this->authorize('viewAny', new PlatformSetting);

        $values = $settings->all();
        $values['student_email_domains'] = implode("\n", $values['student_email_domains']);
        $values['professor_email_domains'] = implode("\n", $values['professor_email_domains']);
        $healthStatus = $health->inspect();

        return view('super-admin.settings', [
            'settings' => $values,
            'health' => $healthStatus,
            'healthCheckedAt' => $healthStatus['database']['checked_at'],
        ]);
    }

    public function updateSettings(Request $request, PlatformSettingsService $settings): RedirectResponse
    {
        $this->authorize('update', new PlatformSetting);
        $validated = $request->validate([
            'registration_open' => ['required', 'boolean'],
            'feature_cassie_enabled' => ['required', 'boolean'],
            'ai_gemini_enabled' => ['required', 'boolean'],
            'ai_groq_enabled' => ['required', 'boolean'],
            'student_email_domains' => ['nullable', 'string', 'max:4000'],
            'professor_email_domains' => ['nullable', 'string', 'max:4000'],
        ]);

        $studentDomains = $this->parseDomains($validated['student_email_domains'] ?? '', 'student_email_domains');
        $professorDomains = $this->parseDomains($validated['professor_email_domains'] ?? '', 'professor_email_domains');
        $values = [
            'registration_open' => (bool) $validated['registration_open'],
            'student_email_domains' => $studentDomains,
            'professor_email_domains' => $professorDomains,
            'feature_cassie_enabled' => (bool) $validated['feature_cassie_enabled'],
            'ai_gemini_enabled' => (bool) $validated['ai_gemini_enabled'],
            'ai_groq_enabled' => (bool) $validated['ai_groq_enabled'],
        ];

        DB::transaction(function () use ($settings, $values): void {
            $changes = $settings->update($values, (int) Auth::id());

            foreach ($changes as $key => $change) {
                AuditLog::record('setting.updated', null, [
                    'setting_key' => $key,
                    'before' => $change['before'],
                    'after' => $change['after'],
                ]);
            }
        });

        return back()->with('status', 'Platform settings have been saved.');
    }

    public function auditLogs(Request $request, AuditLogPresenter $presenter): View|JsonResponse
    {
        $this->authorize('viewAny', new AuditLog);
        $validated = $request->validate([
            'action' => ['nullable', 'string', 'max:100'],
            'outcome' => ['nullable', Rule::in(['success', 'denied'])],
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);

        $logs = AuditLog::query()
            ->with('actor:id,name,email,role')
            ->when($validated['action'] ?? null, fn ($query, $action) => $query->where('action', $action))
            ->when($validated['outcome'] ?? null, fn ($query, $outcome) => $query->where('outcome', $outcome))
            ->when($validated['from'] ?? null, fn ($query, $from) => $query->whereDate('created_at', '>=', $from))
            ->when($validated['to'] ?? null, fn ($query, $to) => $query->whereDate('created_at', '<=', $to))
            ->latest('created_at')
            ->paginate(6)
            ->withQueryString();

        $logs->setCollection(
            $logs->getCollection()->map(fn (AuditLog $log): array => $presenter->present($log)),
        );
        $hasActiveFilters = array_filter(
            $validated,
            static fn ($value) => $value !== null && $value !== '',
        ) !== [];

        if ($request->expectsJson()) {
            return response()->json([
                'html' => view('super-admin.partials.audit-log-rows', [
                    'events' => $logs->getCollection(),
                    'hasActiveFilters' => $hasActiveFilters,
                ])->render(),
                'showing' => min($logs->currentPage() * $logs->perPage(), $logs->total()),
                'total' => $logs->total(),
                'nextPageUrl' => $logs->nextPageUrl(),
            ]);
        }

        $filters = $validated;

        return view('super-admin.audit-logs', compact('logs', 'filters', 'hasActiveFilters'));
    }

    /** @return list<string> */
    private function parseDomains(string $value, string $field): array
    {
        $domains = array_values(array_unique(array_filter(array_map(
            static fn (string $domain): string => strtolower(trim($domain)),
            preg_split('/[\s,;]+/', $value, -1, PREG_SPLIT_NO_EMPTY) ?: [],
        ))));

        foreach ($domains as $domain) {
            if (preg_match('/^(?=.{1,253}$)(?:[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.)+[a-z]{2,63}$/', $domain) !== 1) {
                throw ValidationException::withMessages([
                    $field => "“{$domain}” is not a valid email domain.",
                ]);
            }
        }

        return $domains;
    }
}
