<x-app-layout>
    @php
        $assignableStudentOptions = $assignableStudents->map(fn ($option) => [
            'value' => $option['email'],
            'label' => $option['name'],
            'sublabel' => $option['email'].' · '.$option['context'],
        ])->values()->all();
        $classroomOptions = $classrooms->map(fn ($classroom) => [
            'value' => (string) $classroom->id,
            'label' => $classroom->title,
        ])->values()->all();
        $classroomFilterOptions = array_merge(
            [['value' => '', 'label' => 'All classes']],
            $classroomOptions,
        );
    @endphp
    <div class="auth-shell relative isolate min-h-[calc(100vh-4rem)] overflow-hidden px-4 py-8 sm:px-6 lg:px-8 lg:py-10">
        <main class="relative z-10 mx-auto max-w-7xl space-y-6">
            <header>
                <p class="text-xs font-semibold tracking-wide text-accent-300">Professor workspace</p>
                <h1 class="mt-2 text-3xl font-bold tracking-tight text-ink-text sm:text-4xl">Managed students</h1>
                <p class="mt-2 max-w-2xl text-sm leading-6 text-ink-subtle">
                    Assign registered students or reserve a class place for a whitelisted email before registration.
                </p>
            </header>

            @if (session('status'))
                <div class="rounded-[var(--radius-control)] border border-emerald-300/20 bg-emerald-400/10 px-4 py-3 text-sm leading-5 text-emerald-100" role="status">{{ session('status') }}</div>
            @endif
            @if ($errors->any())
                <div class="rounded-[var(--radius-control)] border border-rose-300/25 bg-rose-400/10 px-4 py-3 text-sm leading-5 text-rose-100" role="alert">
                    <ul class="list-inside list-disc space-y-1">
                        @foreach ($errors->all() as $error)
                            <li>{{ $error }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <section class="app-glass-panel p-5 sm:p-6">
                <h2 id="create-class-heading" class="text-lg font-semibold tracking-tight text-ink-text">Create a class</h2>
                <p class="mt-1 text-sm text-ink-subtle">A student needs an assigned class before you can approve their account.</p>
                <form method="POST" action="{{ route('professor.classrooms.store') }}" class="mt-4 grid gap-4 sm:grid-cols-[1fr_2fr_auto] sm:items-end">
                    @csrf
                    <div>
                        <label for="class-title" class="auth-label">Class name</label>
                        <input id="class-title" name="title" type="text" value="{{ old('title') }}" required maxlength="255" class="auth-input mt-2" placeholder="BSIT 2A">
                    </div>
                    <div>
                        <label for="class-description" class="auth-label">Description <span class="font-normal text-ink-subtle">(optional)</span></label>
                        <input id="class-description" name="description" type="text" value="{{ old('description') }}" maxlength="1000" class="auth-input mt-2" placeholder="Programming fundamentals">
                    </div>
                    <button type="submit" class="auth-primary-button min-h-12 px-5 text-sm font-semibold">Create class</button>
                </form>
                @if ($classrooms->isNotEmpty())
                    <p class="mt-4 text-xs leading-5 text-ink-subtle">Your classes: {{ $classrooms->pluck('title')->join(', ') }}</p>
                @endif
            </section>

            <section class="app-glass-panel p-5 sm:p-6" aria-labelledby="assign-student-heading">
                <div>
                    <h2 id="assign-student-heading" class="text-lg font-semibold tracking-tight text-ink-text">Assign a student to a class</h2>
                    <p class="mt-1 text-sm leading-5 text-ink-subtle">
                        Registered students move to the selected class. Whitelisted emails are linked automatically when the student registers.
                    </p>
                </div>
                @if ($classrooms->isEmpty())
                    <p class="mt-4 rounded-[var(--radius-control)] border border-amber-300/20 bg-amber-300/10 px-4 py-3 text-sm text-amber-100">
                        Create a class above before assigning students.
                    </p>
                @else
                    <form method="POST" action="{{ route('professor.classrooms.students.assign') }}" class="mt-4 grid gap-4 sm:grid-cols-[minmax(0,1.4fr)_minmax(12rem,1fr)_auto] sm:items-end">
                        @csrf
                        <div class="min-w-0">
                            <label for="assignment-email" class="auth-label">Student or whitelisted email</label>
                            <x-searchable-select
                                id="assignment-email"
                                name="email"
                                :options="$assignableStudentOptions"
                                :value="old('email')"
                                placeholder="Choose a student or email"
                                search-placeholder="Search students or emails"
                                :required="true"
                                :invalid="$errors->has('email')"
                                class="mt-2"
                            />
                        </div>
                        <div>
                            <label for="assignment-classroom" class="auth-label">Class</label>
                            <x-searchable-select
                                id="assignment-classroom"
                                name="classroom_id"
                                :options="$classroomOptions"
                                :value="old('classroom_id')"
                                placeholder="Choose a class"
                                search-placeholder="Search classes"
                                :required="true"
                                :invalid="$errors->has('classroom_id')"
                                class="mt-2"
                            />
                        </div>
                        <button type="submit" class="app-primary-button min-h-11 px-5 text-sm">Assign to class</button>
                    </form>
                    @if ($assignableStudents->isEmpty())
                        <p class="mt-3 text-xs leading-5 text-ink-subtle">Add a student to your whitelist or connect a managed student before assigning a class.</p>
                    @endif
                @endif
            </section>

            <section class="app-glass-panel overflow-hidden" aria-label="Students managed by you">
                <div class="border-b border-white/10 px-5 py-4 sm:px-6">
                    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
                        <h2 class="font-semibold text-ink-text">Students and class invitations <span class="text-sm font-normal text-ink-subtle">({{ $students->count() + $classAssignments->count() }})</span></h2>
                        <form method="GET" action="{{ route('professor.students.index') }}" class="flex flex-wrap items-end gap-2">
                            <div class="w-full sm:w-64">
                                <label for="classroom-filter" class="sr-only">Filter by class</label>
                                <x-searchable-select
                                    id="classroom-filter"
                                    name="classroom_id"
                                    :options="$classroomFilterOptions"
                                    :value="$selectedClassroomId ?? ''"
                                    placeholder="All classes"
                                    search-placeholder="Search classes"
                                    :submit-on-change="true"
                                />
                            </div>
                            @if ($selectedClassroomId !== null)
                                <a href="{{ route('professor.students.index') }}" class="inline-flex min-h-11 items-center px-2 text-sm font-semibold text-accent-200 underline decoration-accent-300/40 underline-offset-4 focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-400">
                                    Clear
                                </a>
                            @endif
                        </form>
                    </div>
                </div>
                <div class="overflow-x-auto" role="region" aria-label="Managed students table. Scroll horizontally to view all columns." tabindex="0">
                    <table class="min-w-[760px] w-full text-left text-sm">
                        <thead class="bg-white/[0.035] text-xs tracking-wide text-ink-muted">
                            <tr>
                                <th scope="col" class="px-5 py-3 sm:px-6">Student</th>
                                <th scope="col" class="px-5 py-3">Student ID</th>
                                <th scope="col" class="px-5 py-3">Year level</th>
                                <th scope="col" class="px-5 py-3">Class</th>
                                <th scope="col" class="px-5 py-3">Status</th>
                                <th scope="col" class="px-5 py-3">Action</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-white/[0.08]">
                            @if ($students->isEmpty() && $classAssignments->isEmpty())
                                <tr>
                                    <td colspan="6" class="px-6 py-12 text-center">
                                        <x-empty-state
                                            variant="no-results"
                                            :title="$selectedClassroomId !== null ? 'No matching students or invitations' : 'No students or invitations yet'"
                                            :message="$selectedClassroomId !== null ? 'Choose another class or clear the filter to see all managed students.' : 'Create a class, then add a student or whitelist an email.'"
                                            :action-label="$selectedClassroomId !== null ? 'Clear class filter' : 'Create a class'"
                                            :action-url="$selectedClassroomId !== null ? route('professor.students.index') : '#create-class-heading'"
                                        />
                                    </td>
                                </tr>
                            @else
                                @foreach ($students as $student)
                                    <tr class="transition-colors hover:bg-white/[0.035]">
                                        <td class="px-5 py-4 sm:px-6">
                                            <span class="block font-semibold text-ink-text">{{ $student->name }}</span>
                                            <span class="mt-1 block font-mono text-xs text-ink-subtle">{{ $student->email }}</span>
                                        </td>
                                        <td class="px-5 py-4 text-ink-soft">{{ $student->student_id ?: 'Not provided' }}</td>
                                        <td class="px-5 py-4 text-ink-soft">{{ $student->year_level ?: 'Not provided' }}</td>
                                        <td class="px-5 py-4 text-ink-soft">{{ $student->enrolledClassrooms->pluck('title')->join(', ') ?: 'Not assigned' }}</td>
                                        <td class="px-5 py-4">
                                            <span class="app-filter-chip">{{ ucfirst($student->account_status) }}</span>
                                        </td>
                                        <td class="px-5 py-4">
                                            <div class="flex flex-wrap gap-x-3 gap-y-1">
                                                <a href="{{ route('professor.students.summary', $student) }}" class="auth-link font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-400">
                                                    View summary
                                                </a>
                                                <a href="{{ route('professor.students.edit', $student) }}" class="auth-link font-semibold focus-visible:outline focus-visible:outline-2 focus-visible:outline-accent-400">
                                                    Manage details
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                @endforeach
                                @foreach ($classAssignments as $assignment)
                                    <tr class="transition-colors hover:bg-white/[0.035]">
                                        <td class="px-5 py-4 sm:px-6">
                                            <span class="block font-semibold text-ink-text">Awaiting registration</span>
                                            <span class="mt-1 block break-all font-mono text-xs text-ink-subtle">{{ $assignment->email }}</span>
                                        </td>
                                        <td class="px-5 py-4 text-ink-subtle">Not provided</td>
                                        <td class="px-5 py-4 text-ink-subtle">Not provided</td>
                                        <td class="px-5 py-4 text-ink-soft">{{ $assignment->classroom->title }}</td>
                                        <td class="px-5 py-4">
                                            <span class="inline-flex min-h-7 items-center rounded-full border border-amber-300/20 bg-amber-300/10 px-2.5 text-xs font-medium text-amber-100">Pre-registration</span>
                                        </td>
                                        <td class="px-5 py-4">
                                            <form method="POST" action="{{ route('professor.classroom-email-assignments.destroy', $assignment) }}" onsubmit="return confirm(@js('Remove '.$assignment->email.' from '.$assignment->classroom->title.'?'));">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="app-action-button min-h-11 rounded-[var(--radius-control)] text-rose-200 hover:bg-rose-300/10 hover:text-white">
                                                    Remove assignment
                                                </button>
                                            </form>
                                        </td>
                                    </tr>
                                @endforeach
                            @endif
                        </tbody>
                    </table>
                </div>
            </section>
        </main>
    </div>
</x-app-layout>
