<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">Team for {{ $project->title }}</h2></x-slot>
    <div class="mx-auto max-w-4xl space-y-6 px-4 py-8">
        <a class="text-indigo-700 underline" href="{{ route('projects.show', $project) }}">Back to project</a>
        @if(session('success'))<p role="status" class="rounded bg-green-100 p-3">{{ session('success') }}</p>@endif
        <x-input-error :messages="$errors->all()" />

        @if($team)
            <section class="space-y-4 rounded-lg bg-white p-6 shadow">
                <h3 class="text-lg font-semibold">{{ $team->name }}</h3>
                @forelse($canManage ? $team->members : $team->members->where('status', 'accepted') as $member)
                    <div class="flex flex-wrap items-center justify-between gap-3 border-t pt-3">
                        <p>{{ $member->user->name }} · {{ ucfirst($member->role) }} · {{ ucfirst($member->status) }}</p>
                        @if($canManage && $member->status === 'accepted')
                            <form method="POST" action="{{ route('teams.role', [$project, $member]) }}" class="flex items-center gap-2">
                                @csrf @method('PATCH')
                                <label class="sr-only" for="role-{{ $member->id }}">Role for {{ $member->user->name }}</label>
                                <select id="role-{{ $member->id }}" name="role" class="rounded border-gray-300">
                                    <option value="member" @selected($member->role === 'member')>Member</option>
                                    <option value="lead" @selected($member->role === 'lead')>Lead</option>
                                </select>
                                <x-primary-button>Save role</x-primary-button>
                            </form>
                        @endif
                    </div>
                @empty
                    <p>No team members yet.</p>
                @endforelse
                @if($canManage)
                    <form method="POST" action="{{ route('teams.destroy', $project) }}" onsubmit="return confirm('Disband this team and cancel its invitations?')">
                        @csrf @method('DELETE')
                        <button class="font-medium text-red-700 underline">Disband team</button>
                    </form>
                @endif
            </section>
        @endif

        @if($canManage)
            <section class="space-y-4 rounded-lg bg-white p-6 shadow">
                <h3 class="text-lg font-semibold">{{ $team ? 'Update team name' : 'Create a team' }}</h3>
                <form method="POST" action="{{ route('teams.save', $project) }}" class="flex flex-wrap items-end gap-3">
                    @csrf
                    <div>
                        <x-input-label for="name" value="Team name" />
                        <x-text-input id="name" name="name" required maxlength="100" :value="old('name', $team?->name)" />
                    </div>
                    <x-primary-button>{{ $team ? 'Save name' : 'Create team' }}</x-primary-button>
                </form>
            </section>
            <section class="space-y-4">
                <h3 class="text-lg font-semibold">Recommended teammates</h3>
                <p class="text-sm text-gray-600">Scores combine required skill coverage, availability, and open tasks. Freelancers with active commitments on other projects are excluded.</p>
                @forelse($recommendations as $recommendation)
                    <form method="POST" action="{{ route('teams.save', $project) }}" class="space-y-3 rounded-lg bg-white p-5 shadow">
                        @csrf
                        <p class="font-semibold">{{ $recommendation['score'] }}% match</p>
                        <ul class="list-disc space-y-1 pl-5 text-sm">
                            @foreach($recommendation['members'] as $candidate)
                                <li>{{ $candidate->name }} · {{ str($candidate->freelancerProfile->availability)->replace('_', ' ')->title() }} · {{ $candidate->userSkills->pluck('skill.name')->filter()->join(', ') }}</li>
                            @endforeach
                        </ul>
                        @foreach($recommendation['members'] as $candidate)
                            <input type="hidden" name="candidates[]" value="{{ $candidate->id }}">
                        @endforeach
                        @if($team)
                            <input type="hidden" name="name" value="{{ $team->name }}">
                        @else
                            <x-input-label for="team-name-{{ $loop->index }}" value="Team name" />
                            <x-text-input id="team-name-{{ $loop->index }}" name="name" required maxlength="100" :value="old('name', $project->title)" />
                        @endif
                        <x-primary-button>Invite {{ $recommendation['members']->count() === 1 ? 'freelancer' : 'group' }}</x-primary-button>
                    </form>
                @empty
                    <p>No available freelancers match the current candidate criteria.</p>
                @endforelse
            </section>
        @endif
    </div>
</x-app-layout>
