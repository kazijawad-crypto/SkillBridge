<x-app-layout>
    <x-slot name="header">
        <div class="flex items-center justify-between">
            <h2 class="font-semibold text-xl text-gray-800 leading-tight">
                {{ $project->title }}
            </h2>
            @can('update', $project)
                <div class="flex gap-2">
                    @can('findMatches', $project)
                        <a href="{{ route('projects.matches.index', $project) }}"
                           class="px-4 py-2 bg-emerald-600 text-white text-sm rounded-md hover:bg-emerald-700">Find matching freelancers</a>
                    @endcan
                    <a href="{{ route('projects.edit', $project) }}"
                       class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-md hover:bg-indigo-700">Edit</a>
                    @if($project->canMarkComplete())
                        <form method="POST" action="{{ route('projects.complete', $project) }}" onsubmit="return confirm('Mark this project complete?')">
                            @csrf @method('PATCH')
                            <x-primary-button>Mark complete</x-primary-button>
                        </form>
                    @endif
                    @if($project->status === 'open')
                        <form method="POST" action="{{ route('projects.close', $project) }}">
                            @csrf @method('PATCH')
                            <button class="px-4 py-2 bg-red-600 text-white text-sm rounded-md hover:bg-red-700">
                                Close Project
                            </button>
                        </form>
                    @endif
                </div>
            @endcan
        </div>
    </x-slot>

    <div class="py-8">
        <div class="max-w-4xl mx-auto sm:px-6 lg:px-8 space-y-6">

            @if(session('success'))
                <div class="p-3 bg-green-100 text-green-800 rounded">{{ session('success') }}</div>
            @endif

            @php($isTeamMember = $project->hasTeamRole(auth()->user()))
            @if($isTeamMember || auth()->id() === $project->client_id || auth()->id() === $project->freelancer_id)
                <div class="flex flex-wrap gap-4">
                    @if($isTeamMember || auth()->id() === $project->client_id)
                        <a href="{{ route('teams.show', $project) }}" class="font-medium text-indigo-700 underline">Project team</a>
                    @endif
                    <a href="{{ route('projects.risk.show', $project) }}" class="font-medium text-indigo-700 underline">Project risk and blockers</a>
                </div>
            @endif

            <x-input-error :messages="$errors->get('completion')" />

            {{-- Status badge --}}
            <div>
                <span class="inline-block px-3 py-1 rounded-full text-sm font-medium
                    {{ $project->status === 'open' ? 'bg-green-100 text-green-800' : 'bg-gray-100 text-gray-600' }}">
                    Status: {{ ucfirst($project->status) }}
                </span>
            </div>

            {{-- Details card --}}
            <div class="bg-white shadow rounded-lg p-6 grid sm:grid-cols-2 gap-4">
                <div>
                    <p class="text-xs font-medium text-gray-500 uppercase">Client</p>
                    <p class="text-gray-800">{{ $project->client->name }}</p>
                </div>
                @if($project->budget)
                <div>
                    <p class="text-xs font-medium text-gray-500 uppercase">Budget</p>
                    <p class="text-gray-800">৳{{ number_format($project->budget, 2) }}</p>
                </div>
                @endif
                @if($project->deadline)
                <div>
                    <p class="text-xs font-medium text-gray-500 uppercase">Deadline</p>
                    <p class="text-gray-800">{{ $project->deadline->format('M j, Y') }}</p>
                </div>
                @endif
                @if($project->category)
                <div>
                    <p class="text-xs font-medium text-gray-500 uppercase">Category</p>
                    <p class="text-gray-800">{{ config('skillbridge.categories')[$project->category] ?? $project->category }}</p>
                </div>
                @endif
                @if($project->experience_level)
                <div>
                    <p class="text-xs font-medium text-gray-500 uppercase">Experience level</p>
                    <p class="text-gray-800">{{ config('skillbridge.experience_levels')[$project->experience_level] ?? $project->experience_level }}</p>
                </div>
                @endif
                @if($project->work_arrangement)
                <div>
                    <p class="text-xs font-medium text-gray-500 uppercase">Work arrangement</p>
                    <p class="text-gray-800">{{ config('skillbridge.work_arrangements')[$project->work_arrangement] ?? $project->work_arrangement }}</p>
                </div>
                @endif
            </div>

            {{-- Description --}}
            @if($project->description)
            <div class="bg-white shadow rounded-lg p-6">
                <h3 class="font-semibold text-gray-700 mb-2">Description</h3>
                <p class="text-gray-700 whitespace-pre-line">{{ $project->description }}</p>
            </div>
            @endif

            {{-- Required skills --}}
            @if($project->skills->isNotEmpty())
            <div class="bg-white shadow rounded-lg p-6">
                <h3 class="font-semibold text-gray-700 mb-3">Required Skills</h3>
                <div class="flex flex-wrap gap-2">
                    @foreach($project->skills as $skill)
                        <span class="px-3 py-1 bg-indigo-50 text-indigo-700 rounded-full text-sm">
                            {{ $skill->name }}
                            @if($skill->pivot->min_proficiency)
                                <span class="text-xs opacity-70">
                                    (min: {{ config('skillbridge.proficiency_levels')[$skill->pivot->min_proficiency] ?? $skill->pivot->min_proficiency }})
                                </span>
                            @endif
                        </span>
                    @endforeach
                </div>
            </div>
            @endif

            {{-- Messages link --}}
            <div class="bg-white shadow rounded-lg p-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-gray-700">Project messages</h3>
                    <p class="text-sm text-gray-500">Discuss this project in a private conversation.</p>
                </div>
                <a href="{{ route('messages.create', ['project_id' => $project->id, 'recipient_id' => auth()->id() !== $project->client_id ? $project->client_id : null]) }}"
                   class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-md hover:bg-indigo-700">{{ auth()->id() === $project->client_id ? 'Contact a freelancer' : 'Message client' }}</a>
            </div>

            {{-- Milestones link (MY_Walid's module) --}}
            <div class="bg-white shadow rounded-lg p-6 flex items-center justify-between">
                <div>
                    <h3 class="font-semibold text-gray-700">Milestones</h3>
                    <p class="text-sm text-gray-500">{{ $project->milestones->count() }} milestone(s)</p>
                </div>
                <a href="{{ route('projects.milestones.index', $project) }}"
                   class="px-4 py-2 bg-gray-800 text-white text-sm rounded-md hover:bg-gray-700">
                    View Milestones
                </a>
            </div>

            {{-- Escrow & milestone payments (R11 / F11) --}}
            <div class="bg-white shadow rounded-lg p-6 flex items-center justify-between">
                <div>
                    <h3 class="font-semibold text-gray-700">Escrow &amp; Payments</h3>
                    <p class="text-sm text-gray-500">Fund milestones, release or refund held funds, and inspect the immutable ledger.</p>
                </div>
                <a href="{{ route('projects.escrow.show', $project) }}"
                   class="px-4 py-2 bg-emerald-600 text-white text-sm rounded-md hover:bg-emerald-700">
                    Manage Escrow
                </a>
            </div>

            {{-- Invoices & expenses (R13 / F13) --}}
            <div class="bg-white shadow rounded-lg p-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-gray-700">Invoices &amp; Expenses</h3>
                    <p class="text-sm text-gray-500">Generate invoices, record payments, and review operational expenses.</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('projects.invoices.index', $project) }}"
                       class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-md hover:bg-indigo-700">
                        {{ __('Invoices') }}
                    </a>
                    <a href="{{ route('projects.expenses.index', $project) }}"
                       class="px-4 py-2 bg-gray-800 text-white text-sm rounded-md hover:bg-gray-700">
                        {{ __('Expenses') }}
                    </a>
                </div>
            </div>

            {{-- Post-project reviews (R14 / F14) --}}
            <div class="bg-white shadow rounded-lg p-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-gray-700">Project Reviews</h3>
                    <p class="text-sm text-gray-500">Submit post-project ratings and view weighted feedback.</p>
                </div>
                <div class="flex items-center gap-3">
                    <a href="{{ route('projects.reviews.display', $project) }}"
                       class="px-4 py-2 bg-gray-800 text-white text-sm rounded-md hover:bg-gray-700">
                        {{ __('View Reviews') }}
                    </a>
                    @if(in_array($project->status, ['closed', 'completed'], true))
                        <a href="{{ route('projects.reviews.create', $project) }}"
                           class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-md hover:bg-indigo-700">
                            {{ __('Write Review') }}
                        </a>
                    @endif
                </div>
            </div>

            {{-- Dispute resolution & arbitration (R15 / F15) --}}
            <div class="bg-white shadow rounded-lg p-6 flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h3 class="font-semibold text-gray-700">Dispute Resolution</h3>
                    <p class="text-sm text-gray-500">Raise milestone disputes, submit evidence, and review binding arbitration outcomes.</p>
                </div>
                <a href="{{ route('projects.disputes.index', $project) }}"
                   class="px-4 py-2 bg-red-600 text-white text-sm rounded-md hover:bg-red-700">
                    {{ __('Manage Disputes') }}
                </a>
            </div>
            
	    {{-- Proposals link (Walid's module, F6) --}}
            @auth
                @if(auth()->user()->isClient() && $project->client_id === auth()->id())
                    <div class="bg-white shadow rounded-lg p-6 flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-gray-700">Proposals</h3>
                            <p class="text-sm text-gray-500">{{ $project->proposals()->count() }} proposal(s) received</p>
                        </div>
                        <a href="{{ route('projects.proposals.index', $project) }}"
                           class="px-4 py-2 bg-gray-800 text-white text-sm rounded-md hover:bg-gray-700">
                            View Proposals
                        </a>
                    </div>
                @elseif(auth()->user()->isFreelancer() && $project->status === 'open')
                    <div class="bg-white shadow rounded-lg p-6 flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-gray-700">Interested in this project?</h3>
                            <p class="text-sm text-gray-500">Send your bid, deadline and cover note to the client.</p>
                        </div>
                        <a href="{{ route('projects.proposals.create', $project) }}"
                           class="px-4 py-2 bg-indigo-600 text-white text-sm rounded-md hover:bg-indigo-700">
                            Submit / View My Proposal
                        </a>
                    </div>
                @endif
            @endauth
            
            
            {{-- Discussions link (Walid's module, F10) --}}
            @auth
                @if(auth()->id() === $project->client_id || ($project->freelancer_id && auth()->id() === $project->freelancer_id))
                    <div class="bg-white shadow rounded-lg p-6 flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-gray-700">Discussions</h3>
                            <p class="text-sm text-gray-500">{{ $project->discussions()->count() }} discussion(s) between the client and freelancer</p>
                        </div>
                        <a href="{{ route('projects.discussions.index', $project) }}"
                           class="px-4 py-2 bg-gray-800 text-white text-sm rounded-md hover:bg-gray-700">
                            Open Discussions
                        </a>
                    </div>
                @endif
            @endauth

            
            {{-- Files link (Walid's module, F10) --}}
            @auth
                @if(auth()->id() === $project->client_id || ($project->freelancer_id && auth()->id() === $project->freelancer_id))
                    <div class="bg-white shadow rounded-lg p-6 flex items-center justify-between">
                        <div>
                            <h3 class="font-semibold text-gray-700">Shared Files</h3>
                            <p class="text-sm text-gray-500">{{ $project->files()->count() }} file(s) shared on this project</p>
                        </div>
                        <a href="{{ route('projects.files.index', $project) }}"
                           class="px-4 py-2 bg-gray-800 text-white text-sm rounded-md hover:bg-gray-700">
                            Open Files
                        </a>
                    </div>
                @endif
            @endauth

        </div>
    </div>
</x-app-layout>