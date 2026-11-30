<?php

namespace App\Http\Controllers;

use App\Exceptions\FinalSuperAdminException;
use App\Models\AuditLog;
use App\Models\User;
use App\Notifications\AccountApproved;
use App\Services\AccountNotificationSender;
use App\Services\CodeLogicLoginAddress;
use App\Services\PlatformSettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class AdminUserController extends Controller
{
    public function index(Request $request): View
    {
        $creatorRules = ['nullable'];
        if ($request->input('created_by') === 'system') {
            $creatorRules[] = Rule::in(['system']);
        } else {
            $creatorRules[] = 'integer';
            $creatorRules[] = Rule::exists('users', 'id');
        }

        $validated = $request->validate([
            'role' => ['nullable', Rule::in([
                User::ROLE_ADMIN,
                User::ROLE_PROFESSOR,
                User::ROLE_STUDENT,
            ])],
            'status' => ['nullable', Rule::in(['pending', 'approved', 'suspended'])],
            'created_by' => $creatorRules,
        ]);

        $users = User::query()
            ->where('role', '!=', User::ROLE_SUPER_ADMIN)
            ->with(['createdBy' => fn ($query) => $query
                ->where('role', '!=', User::ROLE_SUPER_ADMIN)
                ->select('id', 'name', 'email')])
            ->when($validated['role'] ?? null, fn ($query, $role) => $query->where('role', $role))
            ->when($validated['status'] ?? null, fn ($query, $status) => $query->where('account_status', $status))
            ->when(
                ($validated['created_by'] ?? null) === 'system',
                fn ($query) => $query->whereNull('created_by_user_id')
            )
            ->when(
                isset($validated['created_by']) && $validated['created_by'] !== 'system',
                fn ($query) => $query->where('created_by_user_id', $validated['created_by'])
            )
            ->orderByRaw("CASE WHEN account_status = 'pending' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        $creators = User::query()
            ->whereIn('role', [User::ROLE_ADMIN, User::ROLE_PROFESSOR])
            ->orderBy('name')
            ->get(['id', 'name', 'email']);

        return view('users.index', compact('users', 'creators'));
    }

    public function create(): View
    {
        return view('admin.users.create');
    }

    public function store(
        Request $request,
        CodeLogicLoginAddress $loginAddress,
        PlatformSettingsService $settings,
    )
    {
        if (in_array($request->input('role'), [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true)) {
            AuditLog::record('privilege.escalation.denied', null, [
                'requested_role' => (string) $request->input('role'),
                'route' => 'admin.users.store',
            ], 'denied');

            abort(403, 'Only a super admin can assign the admin role.');
        }

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'personal_email' => [
                'required',
                'string',
                'lowercase',
                'email',
                'max:255',
                'unique:users,personal_email',
                function (string $attribute, mixed $value, \Closure $fail) use ($request, $settings): void {
                    if ($request->input('role') === User::ROLE_PROFESSOR
                        && ! $settings->emailDomainAllowed('professor', (string) $value)) {
                        $fail('This email domain is not approved for professor accounts.');
                    }
                },
            ],
            'role' => ['required', Rule::in(User::ADMIN_ASSIGNABLE_ROLES)],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = DB::transaction(function () use ($validated, $loginAddress): User {
            $user = new User([
                'name' => $validated['name'],
                'email' => $loginAddress->generate($validated['name']),
                'personal_email' => $validated['personal_email'],
                'password' => $validated['password'],
            ]);
            $user->forceFill([
                'role' => $validated['role'],
                'account_status' => 'approved',
                'approved_by_user_id' => Auth::id(),
                'approved_at' => now(),
                'is_whitelisted' => $validated['role'] === User::ROLE_STUDENT,
            ]);
            $user->createdBy()->associate(Auth::user());
            $user->save();

            AuditLog::record('user.created', $user, [
                'role' => $user->role,
                'account_status' => $user->account_status,
            ]);

            return $user;
        });

        return redirect()
            ->route('users.index')
            ->with('status', ucfirst($user->role).' account created. Login address: '.$user->email)
            ->with('code_logic_login', $user->email);
    }

    public function approve(User $user, AccountNotificationSender $notificationSender)
    {
        $actor = Auth::user();

        if ($user->isSuperAdmin()) {
            AuditLog::record('privilege.escalation.denied', $user, [
                'attempted_action' => 'account.approve',
            ], 'denied');

            abort(403, 'Regular administrators cannot manage super admin accounts.');
        }

        if ($actor->isProfessor() && ! $user->isStudent()) {
            abort(403, 'Professors may only approve student accounts.');
        }

        if ($actor->isProfessor() && ! $user->enrolledClassrooms()->where('classrooms.professor_id', $actor->id)->exists()) {
            return back()->with('error', 'Assign this student to one of your classes before approving the account.');
        }

        if ($user->account_status !== 'pending') {
            return back()->with('error', 'This account is no longer pending approval.');
        }

        $before = $user->account_status;
        DB::transaction(function () use ($user, $actor, $before) {
            $user->forceFill([
                'account_status' => 'approved',
                'approved_by_user_id' => $actor->id,
                'approved_at' => now(),
                'is_whitelisted' => $user->isStudent() ? true : $user->is_whitelisted,
            ])->save();

            AuditLog::record('account.status.changed', $user, [
                'before' => $before,
                'after' => 'approved',
            ]);
        });

        $notificationSender->send($user, new AccountApproved, 'account approval');

        return back()->with('status', $user->name.' has been approved.');
    }

    public function updateRole(Request $request, User $user, PlatformSettingsService $settings)
    {
        $requestedRole = $request->input('role');
        if (
            ! is_string($requestedRole)
                || in_array($requestedRole, [User::ROLE_ADMIN, User::ROLE_SUPER_ADMIN], true)
                || $user->isSuperAdmin()
        ) {
            AuditLog::record('privilege.escalation.denied', $user, [
                'requested_role' => is_string($requestedRole) ? mb_substr($requestedRole, 0, 50) : 'invalid',
            ], 'denied');

            abort(403, 'Regular administrators cannot assign admin roles or manage super admin accounts.');
        }

        $validated = $request->validate([
            'role' => ['required', Rule::in(User::ADMIN_ASSIGNABLE_ROLES)],
        ]);

        $this->authorize('updateRole', [$user, $validated['role']]);

        if ($validated['role'] === User::ROLE_PROFESSOR
            && ! $settings->emailDomainAllowed('professor', (string) $user->personal_email)) {
            throw ValidationException::withMessages([
                'role' => 'This account email domain is not approved for professor accounts.',
            ]);
        }

        $previousRole = $user->role;
        try {
            DB::transaction(function () use ($user, $validated, $previousRole): void {
                $user->forceFill([
                    'role' => $validated['role'],
                    'is_whitelisted' => $validated['role'] === User::ROLE_STUDENT,
                ])->save();

                AuditLog::record('role.changed', $user, [
                    'before' => $previousRole,
                    'after' => $validated['role'],
                ]);
            });
        } catch (FinalSuperAdminException $exception) {
            throw ValidationException::withMessages(['role' => $exception->getMessage()]);
        }

        return back()->with('status', $user->name.'’s role has been updated.');
    }

    public function updateStatus(Request $request, User $user, AccountNotificationSender $notificationSender)
    {
        abort_if(Auth::id() === $user->id, 403, 'You cannot change your own account status.');
        if ($user->isSuperAdmin()) {
            AuditLog::record('privilege.escalation.denied', $user, [
                'attempted_action' => 'account.status.update',
            ], 'denied');

            abort(403, 'Regular administrators cannot manage super admin accounts.');
        }
        $this->authorize('updateStatus', $user);

        $validated = $request->validate([
            'status' => ['required', Rule::in(['approved', 'suspended'])],
        ]);
        $wasApproved = $user->isApproved();

        $previousStatus = $user->account_status;
        DB::transaction(function () use ($user, $validated, $previousStatus): void {
            $user->forceFill([
                'account_status' => $validated['status'],
                'approved_by_user_id' => $validated['status'] === 'approved' ? Auth::id() : $user->approved_by_user_id,
                'approved_at' => $validated['status'] === 'approved' ? now() : $user->approved_at,
                'is_whitelisted' => $validated['status'] === 'approved' && $user->isStudent()
                    ? true
                    : $user->is_whitelisted,
            ])->save();

            AuditLog::record(
                $validated['status'] === 'suspended' ? 'account.suspended' : 'account.status.changed',
                $user,
                [
                    'before' => $previousStatus,
                    'after' => $validated['status'],
                ],
            );
        });

        if (! $wasApproved && $user->isApproved()) {
            $notificationSender->send($user, new AccountApproved, 'account approval');
        }

        return back()->with('status', $user->name.'’s account status has been updated.');
    }
}
