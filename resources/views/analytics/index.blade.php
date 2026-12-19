<x-app-layout>
    <x-slot name="header"><h2 class="text-xl font-semibold">{{ auth()->user()->isClient() ? 'Client' : 'Freelancer' }} analytics</h2></x-slot>
    <div class="mx-auto max-w-5xl space-y-6 px-4 py-8">
        <form action="{{ route('analytics.index') }}" method="GET" class="flex flex-wrap items-end gap-4 rounded-lg bg-white p-5 shadow">
            <div>
                <x-input-label for="project_id" value="Project" />
                <select id="project_id" name="project_id" class="max-w-72 rounded-md border-gray-300">
                    <option value="">All projects</option>
                    @foreach($projects as $project)
                        <option value="{{ $project->id }}" @selected(($filters['project_id'] ?? null) == $project->id)>{{ $project->title }}</option>
                    @endforeach
                </select>
            </div>
            <div>
                <x-input-label for="from" value="From" />
                <x-text-input type="date" id="from" name="from" :value="$filters['from'] ?? null" />
            </div>
            <div>
                <x-input-label for="through" value="Through" />
                <x-text-input type="date" id="through" name="through" :value="$filters['through'] ?? null" />
            </div>
            <x-primary-button>Apply filters</x-primary-button>
            <a class="self-center text-sm text-indigo-700 underline" href="{{ route('analytics.index') }}">Reset</a>
        </form>
        <x-input-error :messages="$errors->all()" />
        <dl class="grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @foreach($report['rows'] as [$label, $value])
                <div class="rounded-lg bg-white p-6 shadow">
                    <dt class="text-sm font-medium text-gray-600">{{ $label }}</dt>
                    <dd class="mt-2 text-xl font-semibold text-gray-900">{{ $value }}</dd>
                </div>
            @endforeach
        </dl>
        <p class="text-sm text-gray-600">Delivery rates use completed projects with deadlines. Payments include released escrow and invoice receipts. For milestones with released escrow, the escrow record supplies the payment total.</p>
        @if(auth()->user()->isFreelancer())
            <p class="text-sm text-gray-600">Proposal conversion counts accepted proposals among the proposals submitted in the selected period.</p>
        @endif
        @if($report['includesLegacyPayments'])
            <p class="text-sm text-gray-600">Legacy invoice balances use their last recorded update date.</p>
        @endif
        <a class="inline-flex rounded-md bg-indigo-700 px-4 py-2 font-medium text-white" href="{{ route('analytics.export', array_filter($filters)) }}">Download CSV</a>
    </div>
</x-app-layout>
