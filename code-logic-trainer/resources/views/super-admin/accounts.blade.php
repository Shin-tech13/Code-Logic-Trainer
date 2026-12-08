<x-app-layout>
    @php
        $statusOptions = [
            'all' => 'All statuses',
            'active' => 'Active',
            'suspended' => 'Suspended',
        ];
        $roleCapabilities = [
            'student' => [
                'Take self-study and live quizzes',
                'Submit coding challenges',
                'Review personal quiz history and progress',
            ],
            'professor' => [
                'Create and manage quizzes',
                'Host live quiz sessions',
                'Review assigned class results and quiz analytics',
            ],
            'admin' => [
                'Review student and professor accounts',
                'Approve or suspend student and professor accounts',
                'Manage student and professor roles',
            ],
        ];
    @endphp

    <div
        class="mx-auto max-w-7xl space-y-5"
        x-data="{
            roleCapabilities: @js($roleCapabilities),
            roleLabels: { student: 'Student', professor: 'Professor', admin: 'Admin' },
            currentRole: null,
            targetRole: null,
            targetUserName: null,
            targetUserEmail: null,
            reason: @js(old('reason', '')),
            pendingForm: null,
            openRoleConfirmation(form, currentRole, targetRole, userName, userEmail) {
                if (currentRole === targetRole) return;
                this.pendingForm = form;
                this.currentRole = currentRole;
                this.targetRole = targetRole;
                this.targetUserName = userName;
                this.targetUserEmail = userEmail;
                this.$refs.roleChangeDialog.showModal();
            },
            get gainedAccess() {
                const current = this.roleCapabilities[this.currentRole] || [];
                return (this.roleCapabilities[this.targetRole] || []).filter(item => !current.includes(item));
            },
            get lostAccess() {
                const target = this.roleCapabilities[this.targetRole] || [];
                return (this.roleCapabilities[this.currentRole] || []).filter(item => !target.includes(item));
            },
            roleLabel(role) {
                return this.roleLabels[role] || role;
            },
            confirmRoleChange() {
                if (!this.pendingForm) return;
                const form = this.pendingForm;
                form.querySelector('[name=role]').value = this.targetRole;
                form.querySelector('[name=reason]').value = this.reason.trim();
                this.pendingForm = null;
                this.$refs.roleChangeDialog.close();
                form.requestSubmit();
            },
            confirmStatusChange(event, form, userName, userEmail, currentStatus) {
                const nextStatus = form.querySelector('[name=status]')?.value;
                if (!nextStatus || nextStatus === currentStatus) {
                    event.preventDefault();
                    return;
                }
                const labels = { pending: 'Pending', approved: 'Active', suspended: 'Suspended' };
                const effect = nextStatus === 'suspended'
                    ? 'This account will lose access immediately.'
                    : (nextStatus === 'approved'
                        ? 'This account will be able to sign in.'
                        : 'This account will not be able to use the app until it is approved.');
                const message = `Change the status for ${userName} (${userEmail}) from ${labels[currentStatus] || currentStatus} to ${labels[nextStatus] || nextStatus}? This affects this account only. ${effect} The change will be recorded in the audit log.`;
                if (!window.confirm(message)) event.preventDefault();
            },
            confirmAccountDeletion(event, userName, userEmail) {
                const message = `Permanently delete the account for ${userName} (${userEmail})? This removes access for this person, cannot be undone, and will be recorded in the audit log. Related records follow the app's existing deletion rules.`;
                if (!window.confirm(message)) event.preventDefault();
            },
            cancelRoleChange() {
                this.pendingForm = null;
                this.reason = '';
                this.$refs.roleChangeDialog.close();
            },
        }"
    >
        <header class="flex flex-col gap-4 border-b border-white/10 pb-5 sm:flex-row sm:items-end sm:justify-between">
            <div class="min-w-0">
                <p class="text-sm font-medium text-ink-muted">Platform governance</p>
                <h1 class="mt-1 text-3xl font-semibold tracking-tight text-ink-text">Account governance</h1>
                <p class="mt-1 max-w-2xl text-sm leading-6 text-ink-subtle">
                    Manage account roles and access. The final active super admin is protected from suspension, demotion, and deletion.
                </p>
            </div>
            <a href="{{ route('super-admin.dashboard') }}" class="app-secondary-button inline-flex min-h-11 shrink-0 items-center justify-center px-4 text-sm">
                System overview
            </a>
        </header>

        @if (session('status'))
            <div class="rounded-[var(--radius-control)] border border-emerald-300/20 bg-emerald-400/[0.07] px-4 py-3 text-sm text-emerald-100" role="status">
                <p>{{ session('status') }} Updated account details are shown in this list.</p>
                <a href="{{ route('super-admin.audit-logs') }}" class="mt-2 inline-flex min-h-11 items-center underline decoration-emerald-100/35 underline-offset-4">Review audit history</a>
            </div>
        @endif
        @if ($errors->any())
            <div class="rounded-[var(--radius-control)] border border-rose-300/25 bg-rose-400/[0.07] px-4 py-3 text-sm text-rose-100" role="alert">
                <p class="font-semibold">The account change was not saved.</p>
                <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="overflow-hidden rounded-[var(--radius-panel)] border border-white/10 bg-ink-850/75" aria-label="Platform accounts">
            <div class="flex flex-col gap-4 border-b border-white/10 px-4 py-4 sm:flex-row sm:items-end sm:justify-between sm:px-5">
                <div>
                    <h2 class="font-semibold text-ink-text">Accounts</h2>
                    <p class="mt-1 text-sm text-ink-subtle">
                        {{ $users->firstItem() ?? 0 }}&ndash;{{ $users->lastItem() ?? 0 }} of {{ number_format($users->total()) }} matching accounts
                        <span class="mx-1 text-ink-faint" aria-hidden="true">·</span>
                        {{ $activeSuperAdminCount }} active super admin{{ $activeSuperAdminCount === 1 ? '' : 's' }}
                    </p>
                </div>

                <form method="GET" action="{{ route('super-admin.accounts.index') }}" class="flex w-full flex-col gap-2 sm:w-auto sm:flex-row sm:items-end">
                    <div class="min-w-0 sm:w-48">
                        <label for="account-status-filter" class="auth-label">Account status</label>
                        <select id="account-status-filter" name="status" class="auth-input mt-1.5 block min-h-11 w-full">
                            @foreach ($statusOptions as $value => $label)
                                <option value="{{ $value }}" @selected($statusFilter === $value)>{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button type="submit" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-medium">
                        Apply filter
                    </button>
                </form>
            </div>

            <div class="overflow-x-auto focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-[-2px] focus-visible:outline-accent-300" role="region" aria-label="Account governance table. Scroll horizontally to view all columns." tabindex="0">
                <table class="w-full min-w-[1120px] border-collapse text-left">
                    <thead class="bg-ink-900/70">
                        <tr>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Account</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Role</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Status</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Created</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Governance actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.08]">
                        @forelse ($users as $user)
                            @php
                                $isFinalActiveSuperAdmin = $user->isSuperAdmin() && $user->isApproved() && $activeSuperAdminCount === 1;
                            @endphp
                            <tr class="group align-top transition-colors duration-quick hover:bg-white/[0.035] focus-within:bg-white/[0.035]">
                                <td class="px-5 py-4">
                                    <p class="font-medium text-ink-text">{{ $user->name }}</p>
                                    <p class="mt-1 break-all font-mono text-xs text-ink-subtle">{{ $user->email }}</p>
                                    @if ($user->personal_email && $user->personal_email !== $user->email)
                                        <p class="mt-1 break-all text-xs text-ink-muted">{{ $user->personal_email }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-sm capitalize text-ink-soft">{{ str_replace('_', ' ', $user->role) }}</td>
                                <td class="px-5 py-4">
                                    @php
                                        $statusColor = match ($user->account_status) {
                                            'approved' => 'app-status-success',
                                            'suspended' => 'app-status-danger',
                                            default => 'app-status-warning',
                                        };
                                    @endphp
                                    <span class="{{ $statusColor }}">
                                        <span class="size-1.5 rounded-full bg-current" aria-hidden="true"></span>
                                        {{ $user->account_status === 'approved' ? 'Active' : ucfirst($user->account_status) }}
                                    </span>
                                    @if ($isFinalActiveSuperAdmin)
                                        <span class="mt-2 block text-xs text-amber-200">Protected: final active super admin</span>
                                    @endif
                                </td>
                                <td class="whitespace-nowrap px-5 py-4 text-sm tabular-nums text-ink-subtle">
                                    {{ $user->created_at?->format('M j, Y') ?? '—' }}
                                </td>
                                <td class="px-5 py-4">
                                    @if (Auth::id() === $user->id)
                                        <p class="text-sm text-ink-subtle">Your own governance access is not editable here.</p>
                                    @elseif ($user->isSuperAdmin())
                                        <p class="max-w-sm text-sm leading-5 text-ink-subtle">Super admin provisioning and recovery are handled through the CLI.</p>
                                    @else
                                        <div class="flex min-w-[35rem] flex-col gap-3">
                                            <div x-data="{ currentRole: @js($user->role), selectedRole: @js($user->role) }">
                                                <form method="POST" action="{{ route('super-admin.accounts.role.update', $user) }}" class="flex items-center gap-2">
                                                    @csrf
                                                    @method('PATCH')
                                                    <input type="hidden" name="role" value="{{ $user->role }}">
                                                    <input type="hidden" name="reason" value="">
                                                    <label class="sr-only" for="role-{{ $user->id }}">Role for {{ $user->name }}</label>
                                                    <select id="role-{{ $user->id }}" x-model="selectedRole" class="auth-input min-h-11 min-w-0 flex-1">
                                                        @foreach ($roles as $role)
                                                            <option value="{{ $role }}">{{ str_replace('_', ' ', ucfirst($role)) }}</option>
                                                        @endforeach
                                                    </select>
                                                    <button
                                                        type="button"
                                                        @click="openRoleConfirmation($event.currentTarget.closest('form'), currentRole, selectedRole, @js($user->name), @js($user->email))"
                                                        :disabled="selectedRole === currentRole"
                                                        class="app-action-button min-h-11 shrink-0 disabled:cursor-not-allowed disabled:opacity-50"
                                                    >
                                                        Review change
                                                    </button>
                                                </form>
                                                <p x-show="selectedRole === currentRole" class="mt-1.5 text-xs text-ink-faint">
                                                    Choose a different role to review its access impact.
                                                </p>
                                            </div>

                                            <div class="flex flex-wrap items-center gap-2 border-t border-white/[0.07] pt-3">
                                                <form method="POST" action="{{ route('super-admin.accounts.status.update', $user) }}" class="flex min-w-0 flex-1 items-center gap-2" @submit="confirmStatusChange($event, $el, @js($user->name), @js($user->email), @js($user->account_status))">
                                                    @csrf
                                                    @method('PATCH')
                                                    <label class="sr-only" for="status-{{ $user->id }}">Status for {{ $user->name }}</label>
                                                    <x-searchable-select id="status-{{ $user->id }}" name="status" :options="[
                                                        ['value' => 'pending', 'label' => 'Pending'],
                                                        ['value' => 'approved', 'label' => 'Active'],
                                                        ['value' => 'suspended', 'label' => 'Suspended'],
                                                    ]" :value="$user->account_status" required class="min-w-0 flex-1" placeholder="Choose a status" search-placeholder="Search statuses" />
                                                    <button type="submit" class="app-secondary-button inline-flex min-h-11 shrink-0 items-center justify-center px-3 text-sm">Save status</button>
                                                </form>
                                                <form method="POST" action="{{ route('super-admin.accounts.destroy', $user) }}" @submit="confirmAccountDeletion($event, @js($user->name), @js($user->email))">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="danger-outline-button min-h-11 px-3 text-sm">Delete</button>
                                                </form>
                                            </div>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="px-5 py-14 text-center">
                                    <x-empty-state
                                        variant="no-results"
                                        :title="$statusFilter === 'all' ? 'No accounts to manage yet' : 'No accounts match this status'"
                                        :message="$statusFilter === 'all' ? 'Accounts will appear here after registration or provisioning.' : 'Clear the status filter to review all accounts.'"
                                        :action-label="$statusFilter === 'all' ? 'Review platform settings' : 'Clear status filter'"
                                        :action-url="$statusFilter === 'all' ? route('super-admin.settings') : route('super-admin.accounts.index')"
                                    />
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @if ($users->hasPages())
                <div class="flex flex-col gap-3 border-t border-white/10 px-4 py-4 sm:flex-row sm:items-center sm:justify-between sm:px-5">
                    <p class="text-sm text-ink-subtle">Page {{ $users->currentPage() }} of {{ $users->lastPage() }}</p>
                    {{ $users->links() }}
                </div>
            @endif
        </section>

        <dialog
            x-ref="roleChangeDialog"
            @click.self="cancelRoleChange()"
            @close="pendingForm = null; reason = ''"
            aria-labelledby="role-change-title"
            aria-describedby="role-change-description"
            class="m-auto w-[min(42rem,calc(100%-2rem))] rounded-[var(--radius-modal)] border border-white/15 bg-ink-850 p-0 text-ink-text backdrop:bg-ink-950/80"
        >
            <div class="space-y-5 p-5 sm:p-6">
                <div class="flex items-start justify-between gap-4">
                    <div>
                        <p class="text-xs font-medium text-ink-subtle">Access review</p>
                        <h2 id="role-change-title" class="mt-1 text-xl font-semibold tracking-tight text-ink-text">Confirm role change</h2>
                        <p id="role-change-description" class="mt-2 text-sm leading-5 text-ink-subtle">
                            Review the permission changes before saving. This action will be recorded in the audit log.
                        </p>
                    </div>
                    <button type="button" @click="cancelRoleChange()" class="inline-flex size-10 shrink-0 items-center justify-center rounded-[var(--radius-field)] text-ink-muted transition-colors duration-quick hover:bg-white/[0.06] hover:text-ink-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-300" aria-label="Close role change confirmation">
                        <svg class="size-4" viewBox="0 0 20 20" fill="none" aria-hidden="true">
                            <path d="m5 5 10 10M15 5 5 15" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" />
                        </svg>
                    </button>
                </div>

                <p class="rounded-lg border border-white/10 bg-ink-900/70 px-3 py-2.5 text-sm text-ink-soft">
                    <span x-text="roleLabel(currentRole)"></span>
                    <span class="mx-1 text-ink-faint" aria-hidden="true">&rarr;</span>
                    <span class="font-medium text-ink-text" x-text="roleLabel(targetRole)"></span>
                </p>
                <p class="rounded-lg border border-white/10 bg-ink-900/70 px-3 py-2.5 text-sm text-ink-soft">
                    Affects <span class="font-medium text-ink-text" x-text="targetUserName"></span>
                    <span class="font-mono text-xs text-ink-subtle" x-text="'(' + targetUserEmail + ')'"></span>
                    only.
                </p>

                <div class="grid gap-3 sm:grid-cols-2" aria-live="polite">
                    <section class="rounded-lg border border-emerald-300/15 bg-emerald-300/[0.04] p-3" aria-label="Access gained">
                        <h3 class="text-sm font-semibold text-emerald-200">Gains access to</h3>
                        <ul class="mt-2 space-y-2 text-sm leading-5 text-ink-soft">
                            <template x-for="item in gainedAccess" :key="item">
                                <li class="flex gap-2"><span class="text-emerald-300" aria-hidden="true">+</span><span x-text="item"></span></li>
                            </template>
                        </ul>
                    </section>
                    <section class="rounded-lg border border-amber-300/15 bg-amber-300/[0.035] p-3" aria-label="Access removed">
                        <h3 class="text-sm font-semibold text-amber-200">Loses access to</h3>
                        <ul class="mt-2 space-y-2 text-sm leading-5 text-ink-soft">
                            <template x-for="item in lostAccess" :key="item">
                                <li class="flex gap-2"><span class="text-amber-300" aria-hidden="true">&minus;</span><span x-text="item"></span></li>
                            </template>
                        </ul>
                    </section>
                </div>

                <div>
                    <label for="role-change-reason" class="block text-sm font-medium text-ink-soft">Reason <span class="font-normal text-ink-subtle">(optional)</span></label>
                    <textarea id="role-change-reason" x-model="reason" maxlength="1000" rows="3" class="auth-input mt-1.5 block w-full resize-y text-base sm:text-sm" placeholder="Add context for the audit record"></textarea>
                    <p class="mt-1.5 text-xs text-ink-subtle">Do not include passwords, recovery codes, or other secrets.</p>
                </div>

                <div class="flex flex-col-reverse gap-2 border-t border-white/10 pt-4 sm:flex-row sm:justify-end">
                    <button type="button" @click="cancelRoleChange()" class="app-secondary-button inline-flex min-h-11 items-center justify-center px-4 text-sm">Cancel</button>
                    <button type="button" @click="confirmRoleChange()" class="auth-primary-button inline-flex min-h-11 items-center justify-center px-4 text-sm font-semibold">Confirm role change</button>
                </div>
            </div>
        </dialog>
    </div>
</x-app-layout>
