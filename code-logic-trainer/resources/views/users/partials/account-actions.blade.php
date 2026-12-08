<div
    class="flex flex-col items-start gap-3 {{ $isMobile ? 'w-full' : 'min-w-64' }}"
    x-data="{
        confirmChange(event, form, field, userName, userEmail, currentValue) {
            const nextValue = form.querySelector(`[name='${field}']`)?.value;
            if (!nextValue || nextValue === currentValue) {
                event.preventDefault();
                return;
            }
            const labels = {
                student: 'Student',
                professor: 'Professor',
                approved: 'Active',
                suspended: 'Suspended'
            };
            const effect = field === 'role'
                ? 'This changes the access available to this account.'
                : (nextValue === 'suspended'
                    ? 'This account will lose access immediately.'
                    : 'This account will be able to sign in.');
            const message = `Change ${field} for ${userName} (${userEmail}) from ${labels[currentValue] || currentValue} to ${labels[nextValue] || nextValue}? ${effect} The change will be recorded in the audit log.`;
            if (!window.confirm(message)) event.preventDefault();
        }
    }"
>
    @if ($user->account_status === 'pending' && ($user->isStudent() || Auth::user()->isAdmin()))
        <form method="POST" action="{{ route('users.approve', $user) }}">
            @csrf
            <button type="submit" class="auth-primary-button inline-flex min-h-10 items-center justify-center px-4 py-2 text-sm font-semibold">
                Approve account
            </button>
        </form>
    @endif

    @if (Auth::user()->isAdmin() && Auth::id() !== $user->id)
        <div class="w-full space-y-2 border-t border-white/10 pt-3">
            <form method="POST" action="{{ route('admin.users.role.update', $user) }}" class="flex items-center gap-2" @submit="confirmChange($event, $el, 'role', @js($user->name), @js($user->email), @js($user->role))">
                @csrf
                @method('PATCH')
                <label class="sr-only" for="role-{{ $user->id }}-{{ $isMobile ? 'mobile' : 'desktop' }}">Role for {{ $user->name }}</label>
                <x-searchable-select
                    id="role-{{ $user->id }}-{{ $isMobile ? 'mobile' : 'desktop' }}"
                    name="role"
                    :options="$adminRoleOptions"
                    :value="$user->role"
                    placeholder="Choose a role"
                    search-placeholder="Search roles"
                    :required="true"
                    class="min-w-0 flex-1"
                />
                <button type="submit" class="app-action-button">Save role</button>
            </form>

            <form method="POST" action="{{ route('admin.users.status.update', $user) }}" class="flex items-center gap-2" @submit="confirmChange($event, $el, 'status', @js($user->name), @js($user->email), @js($user->account_status))">
                @csrf
                @method('PATCH')
                <label class="sr-only" for="status-{{ $user->id }}-{{ $isMobile ? 'mobile' : 'desktop' }}">Status for {{ $user->name }}</label>
                <x-searchable-select
                    id="status-{{ $user->id }}-{{ $isMobile ? 'mobile' : 'desktop' }}"
                    name="status"
                    :options="$adminStatusOptions"
                    :value="$user->account_status"
                    placeholder="Choose a status"
                    search-placeholder="Search statuses"
                    :required="true"
                    class="min-w-0 flex-1"
                />
                <button type="submit" class="app-action-button">Save status</button>
            </form>
        </div>
    @endif
</div>
