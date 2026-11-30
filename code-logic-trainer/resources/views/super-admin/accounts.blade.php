<x-app-layout>
    @php
        $roleOptions = collect($roles)->map(fn ($role) => ['value' => $role, 'label' => str_replace('_', ' ', ucfirst($role))])->all();
        $statusOptions = [
            ['value' => 'pending', 'label' => 'Pending'],
            ['value' => 'approved', 'label' => 'Active'],
            ['value' => 'suspended', 'label' => 'Suspended'],
        ];
    @endphp
    <div class="mx-auto max-w-7xl space-y-6">
        <header class="flex flex-col gap-3 sm:flex-row sm:items-end sm:justify-between">
            <div>
                <p class="text-sm font-medium text-accent-200">Platform governance</p>
                <h1 class="mt-2 text-3xl font-bold tracking-tight text-ink-text">Account governance</h1>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-ink-subtle">Manage platform roles and account access. The final active super admin cannot be suspended, demoted, or deleted.</p>
            </div>
            <a href="{{ route('super-admin.dashboard') }}" class="app-secondary-button inline-flex min-h-10 items-center justify-center px-4 text-sm">System overview</a>
        </header>

        @if (session('status'))
            <div class="rounded-[var(--radius-control)] border border-emerald-300/20 bg-emerald-400/10 px-4 py-3 text-sm text-emerald-100" role="status">{{ session('status') }}</div>
        @endif
        @if ($errors->any())
            <div class="rounded-[var(--radius-control)] border border-rose-300/25 bg-rose-400/10 px-4 py-3 text-sm text-rose-100" role="alert">
                <p class="font-semibold">The account change was not saved.</p>
                <ul class="mt-2 list-inside list-disc">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
            </div>
        @endif

        <section class="app-glass-panel overflow-hidden" aria-label="Platform accounts">
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-5 py-4 sm:px-6">
                <h2 class="font-semibold text-ink-text">Accounts</h2>
                <p class="text-sm text-ink-subtle">{{ number_format($users->total()) }} total · {{ $activeSuperAdminCount }} active super admin{{ $activeSuperAdminCount === 1 ? '' : 's' }}</p>
            </div>
            <div class="overflow-x-auto focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-400" role="region" aria-label="Account governance table. Scroll horizontally to view all columns." tabindex="0">
                <table class="w-full min-w-[1050px] border-collapse text-left">
                    <thead class="bg-white/[0.035]">
                        <tr>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Account</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Role</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Status</th>
                            <th scope="col" class="px-5 py-3 text-xs font-semibold text-ink-muted">Governance actions</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-white/[0.08]">
                        @forelse ($users as $user)
                            @php
                                $isFinalActiveSuperAdmin = $user->isSuperAdmin() && $user->isApproved() && $activeSuperAdminCount === 1;
                            @endphp
                            <tr class="align-top hover:bg-white/[0.025]">
                                <td class="px-5 py-4">
                                    <p class="font-semibold text-ink-text">{{ $user->name }}</p>
                                    <p class="mt-1 font-mono text-xs text-ink-subtle">{{ $user->email }}</p>
                                    @if ($user->personal_email && $user->personal_email !== $user->email)
                                        <p class="mt-1 text-xs text-ink-muted">{{ $user->personal_email }}</p>
                                    @endif
                                </td>
                                <td class="px-5 py-4 text-sm capitalize text-ink-soft">{{ str_replace('_', ' ', $user->role) }}</td>
                                <td class="px-5 py-4">
                                    <span class="inline-flex rounded-full border border-white/10 bg-white/5 px-2.5 py-1 text-xs font-medium text-ink-soft">{{ $user->account_status === 'approved' ? 'Active' : ucfirst($user->account_status) }}</span>
                                    @if ($isFinalActiveSuperAdmin)
                                        <span class="mt-2 block text-xs font-medium text-amber-200">Protected: final active super admin</span>
                                    @endif
                                </td>
                                <td class="px-5 py-4">
                                    @if (Auth::id() === $user->id)
                                        <p class="text-sm text-ink-subtle">Your own governance access is not editable here.</p>
                                    @else
                                        <div class="flex min-w-[34rem] flex-col gap-3">
                                            @if (! $user->isSuperAdmin())
                                                <form method="POST" action="{{ route('super-admin.accounts.role.update', $user) }}" class="flex items-center gap-2" onsubmit="return confirm('Change this account role? The change will be recorded in the audit log.')">
                                                    @csrf
                                                    @method('PATCH')
                                                    <label class="sr-only" for="role-{{ $user->id }}">Role for {{ $user->name }}</label>
                                                    <x-searchable-select id="role-{{ $user->id }}" name="role" :options="$roleOptions" :value="$user->role" required class="min-w-0 flex-1" placeholder="Choose a role" search-placeholder="Search roles" />
                                                    <button type="submit" class="app-action-button">Save role</button>
                                                </form>
                                            @else
                                                <p class="text-sm text-ink-subtle">Super admin roles are provisioned or recovered through the CLI.</p>
                                            @endif
                                            <div class="flex flex-wrap items-center gap-2">
                                                <form method="POST" action="{{ route('super-admin.accounts.status.update', $user) }}" class="flex flex-1 items-center gap-2" onsubmit="return confirm('Change this account status? The change will be recorded in the audit log.')">
                                                    @csrf
                                                    @method('PATCH')
                                                    <label class="sr-only" for="status-{{ $user->id }}">Status for {{ $user->name }}</label>
                                                    <x-searchable-select id="status-{{ $user->id }}" name="status" :options="$statusOptions" :value="$user->account_status" required class="min-w-0 flex-1" placeholder="Choose a status" search-placeholder="Search statuses" />
                                                    <button type="submit" class="app-action-button">Save status</button>
                                                </form>
                                                <form method="POST" action="{{ route('super-admin.accounts.destroy', $user) }}" onsubmit="return confirm('Permanently delete this account? This cannot be undone.')">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="danger-outline-button min-h-10 px-3 text-sm">Delete</button>
                                                </form>
                                            </div>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="px-5 py-12 text-center text-sm text-ink-subtle">No accounts exist yet.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            @if ($users->hasPages())
                <div class="border-t border-white/10 px-5 py-4">{{ $users->links() }}</div>
            @endif
        </section>
    </div>
</x-app-layout>
