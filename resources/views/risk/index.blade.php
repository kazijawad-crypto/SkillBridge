<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Project risk dashboard</h2></x-slot>
    <div class="mx-auto max-w-4xl space-y-4 px-4 py-8">
        @forelse($projects as $project)
            @php($score = $scores[$project->id])
            <article class="flex flex-wrap items-center justify-between gap-3 rounded-lg bg-white p-5 shadow">
                <div>
                    <a class="font-semibold text-indigo-700 underline" href="{{ route('projects.risk.show', $project) }}">{{ $project->title }}</a>
                    <p class="text-sm text-gray-600">Deadline {{ $project->deadline?->format('M j, Y') ?? 'not set' }}</p>
                </div>
                <p class="font-medium">{{ \App\Models\ProjectRisk::level($score) }} risk · {{ $score }}/100</p>
            </article>
        @empty
            <p>No active projects you own or lead.</p>
        @endforelse
        {{ $projects->links() }}
    </div>
</x-app-layout>
