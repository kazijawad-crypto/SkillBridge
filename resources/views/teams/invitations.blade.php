<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Team invitations</h2></x-slot>
    <div class="mx-auto max-w-3xl space-y-4 px-4 py-8">
        @if(session('success'))<p role="status" class="rounded bg-green-100 p-3">{{ session('success') }}</p>@endif
        <x-input-error :messages="$errors->all()" />
        @forelse($invitations as $invitation)
            <article class="space-y-2 rounded-lg bg-white p-5 shadow">
                <h3 class="font-semibold">{{ $invitation->team->name }}</h3>
                <p>{{ $invitation->team->project->title }} · {{ ucfirst($invitation->status) }}</p>
                @if($invitation->status === 'pending')
                    <form method="POST" action="{{ route('team-invitations.respond', $invitation) }}" class="flex gap-3">
                        @csrf @method('PATCH')
                        <x-primary-button name="status" value="accepted">Accept</x-primary-button>
                        <x-secondary-button type="submit" name="status" value="declined">Decline</x-secondary-button>
                    </form>
                @elseif($invitation->status === 'accepted')
                    <a class="text-indigo-700 underline" href="{{ route('teams.show', $invitation->team->project) }}">View team</a>
                @endif
            </article>
        @empty
            <p>No team invitations yet.</p>
        @endforelse
        {{ $invitations->links() }}
    </div>
</x-app-layout>
