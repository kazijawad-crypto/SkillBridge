<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Risk for {{ $project->title }}</h2></x-slot>
    <div class="mx-auto max-w-4xl space-y-6 px-4 py-8">
        <a class="text-indigo-700 underline" href="{{ route('projects.show', $project) }}">Back to project</a>
        @if(session('success'))<p role="status" class="rounded bg-green-100 p-3">{{ session('success') }}</p>@endif
        <x-input-error :messages="$errors->all()" />
        @if($active)
            <section class="space-y-3 rounded-lg bg-white p-6 shadow">
                <h3 class="text-lg font-semibold">{{ \App\Models\ProjectRisk::level($metrics['score']) }} risk · {{ $metrics['score'] }}/100</h3>
                <meter class="w-full" min="0" max="100" low="30" high="60" optimum="0" value="{{ $metrics['score'] }}" aria-label="Project risk score">{{ $metrics['score'] }}/100</meter>
                <dl class="grid gap-4 sm:grid-cols-2">
                    <div><dt>Overdue tasks</dt><dd class="font-semibold">{{ $metrics['overdue'] }}</dd></div>
                    <div><dt>Tasks waiting on dependencies</dt><dd class="font-semibold">{{ $metrics['waiting'] }}</dd></div>
                    <div><dt>Late milestones</dt><dd class="font-semibold">{{ $metrics['lateMilestones'] }}</dd></div>
                    <div><dt>Milestones completed</dt><dd class="font-semibold">{{ $metrics['progress'] === null ? 'No milestones' : $metrics['progress'].'%' }}</dd></div>
                    <div><dt>Unresolved blockers</dt><dd class="font-semibold">{{ $metrics['openBlockers'] }}</dd></div>
                </dl>
            </section>
        @else
            <p class="rounded-lg bg-white p-5 shadow">Risk monitoring has ended for this project.</p>
        @endif

        <section class="space-y-4 rounded-lg bg-white p-6 shadow">
            <h3 class="text-lg font-semibold">Task dependencies</h3>
            @forelse($tasks->filter(fn ($task) => $task->dependencies->isNotEmpty()) as $task)
                @foreach($task->dependencies as $dependency)
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p>{{ $task->title }} depends on {{ $dependency->title }} ({{ str($dependency->status)->replace('_', ' ') }})</p>
                        @if($canManage)
                            <form method="POST" action="{{ route('projects.risk.dependency', $project) }}">
                                @csrf
                                <input type="hidden" name="task_id" value="{{ $task->id }}">
                                <input type="hidden" name="depends_on_id" value="{{ $dependency->id }}">
                                <button name="action" value="remove" class="text-sm text-red-700 underline">Remove dependency</button>
                            </form>
                        @endif
                    </div>
                @endforeach
            @empty
                <p>No task dependencies yet.</p>
            @endforelse
            @if($canManage && $tasks->count() > 1)
                <form method="POST" action="{{ route('projects.risk.dependency', $project) }}" class="flex flex-wrap items-end gap-3 border-t pt-4">
                    @csrf
                    <div>
                        <x-input-label for="task_id" value="Task" />
                        <select id="task_id" name="task_id" required class="max-w-60 rounded border-gray-300">
                            <option value="">Choose a task</option>
                            @foreach($tasks as $task)<option value="{{ $task->id }}">{{ $task->title }}</option>@endforeach
                        </select>
                    </div>
                    <div>
                        <x-input-label for="depends_on_id" value="Depends on" />
                        <select id="depends_on_id" name="depends_on_id" required class="max-w-60 rounded border-gray-300">
                            <option value="">Choose a prerequisite</option>
                            @foreach($tasks as $task)<option value="{{ $task->id }}">{{ $task->title }}</option>@endforeach
                        </select>
                    </div>
                    <x-primary-button name="action" value="add">Add dependency</x-primary-button>
                </form>
            @endif
        </section>

        <section class="space-y-4 rounded-lg bg-white p-6 shadow">
            <h3 class="text-lg font-semibold">Blockers</h3>
            @if($active)
                <form method="POST" action="{{ route('projects.risk.report', $project) }}" class="space-y-2">
                    @csrf
                    <x-input-label for="description" value="What is blocking progress?" />
                    <textarea id="description" name="description" required maxlength="1000" rows="3" class="w-full rounded border-gray-300">{{ old('description') }}</textarea>
                    <x-primary-button>Report blocker</x-primary-button>
                </form>
            @endif
            @forelse($blockers as $blocker)
                <article class="space-y-2 border-t pt-3">
                    <p class="whitespace-pre-wrap break-words">{{ $blocker->description }}</p>
                    <p class="text-sm text-gray-600">{{ $blocker->reporter?->name ?? 'Former user' }} · {{ $blocker->resolved_at ? 'Resolved' : 'Open' }}</p>
                    @if($blocker->resolved_at)
                        <p class="whitespace-pre-wrap break-words">{{ $blocker->resolution }}</p>
                    @elseif($canManage)
                        <form method="POST" action="{{ route('projects.risk.resolve', [$project, $blocker]) }}" class="space-y-2">
                            @csrf @method('PATCH')
                            <x-input-label for="resolution-{{ $blocker->id }}" value="Resolution notes" />
                            <textarea id="resolution-{{ $blocker->id }}" name="resolution" required maxlength="1000" rows="2" class="w-full rounded border-gray-300"></textarea>
                            <x-primary-button>Resolve blocker</x-primary-button>
                        </form>
                    @endif
                </article>
            @empty
                <p>No blockers reported.</p>
            @endforelse
            {{ $blockers->links() }}
        </section>
    </div>
</x-app-layout>
