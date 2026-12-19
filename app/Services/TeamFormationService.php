<?php

namespace App\Services;

use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class TeamFormationService
{
    private const AVAILABILITY = ['full_time' => 1, 'contract' => 0.8, 'part_time' => 0.6];

    public function workload(Project $project): Builder
    {
        return Project::query()
            ->whereKeyNot($project->id)
            ->where(function (Builder $query) {
                $query->where('status', 'in_progress')
                    ->orWhere(fn (Builder $query) => $query->where('status', 'open')->whereHas('team.members', fn (Builder $members) => $members->where('status', 'accepted')));
            })
            ->whereDoesntHave('completion', fn (Builder $query) => $query->where('completion_status', 'completed'));
    }

    public function conflicts(Project $project, User $user): bool
    {
        return $this->workload($project)->where(function (Builder $query) use ($user) {
            $query->where('freelancer_id', $user->id)
                ->orWhereHas('team.members', fn (Builder $members) => $members->where('user_id', $user->id)->where('status', 'accepted'))
                ->orWhereHas('milestones.tasks', fn (Builder $tasks) => $tasks->where('assignee_id', $user->id)->where('status', '!=', 'done'));
        })->exists();
    }

    /** Rank complementary pairs and trios from freelancers with known availability. */
    public function recommendations(Project $project, Collection $excluded): Collection
    {
        $project->loadMissing('skills');
        $commitments = $this->workload($project)->with([
            'team.members' => fn ($query) => $query->where('status', 'accepted'),
            'milestones.tasks' => fn ($query) => $query->where('status', '!=', 'done'),
        ])->get();

        $busy = $commitments->flatMap(fn (Project $other) => collect([$other->freelancer_id])
            ->merge($other->team?->members->pluck('user_id') ?? [])
            ->merge($other->milestones->flatMap(fn ($milestone) => $milestone->tasks->pluck('assignee_id'))))
            ->filter()->unique();

        $tasks = Task::where('status', '!=', 'done')->whereNotNull('assignee_id')
            ->whereHas('milestone.project', fn (Builder $projects) => $projects->whereIn('status', ['open', 'in_progress']))
            ->pluck('assignee_id')->countBy();
        $candidates = User::where('role', 'freelancer')
            ->whereNotIn('id', $busy->merge($excluded)->all())
            ->whereHas('freelancerProfile', fn (Builder $query) => $query->whereIn('availability', array_keys(self::AVAILABILITY)))
            ->with(['userSkills.skill', 'freelancerProfile'])->get();

        $score = function (Collection $team) use ($project, $tasks): float {
            $coverage = $project->skills->isEmpty() ? 1 : $project->skills->avg(fn ($skill) => $team->max(
                fn (User $user) => min(1, ($user->userSkills->firstWhere('skill_id', $skill->id)?->proficiency ?? 0) / max(1, $skill->pivot->min_proficiency))
            ));
            $availability = $team->avg(fn (User $user) => self::AVAILABILITY[$user->freelancerProfile->availability]);
            $capacity = $team->avg(fn (User $user) => 1 / (1 + $tasks->get($user->id, 0)));

            return round(70 * $coverage + 20 * $availability + 10 * $capacity, 1);
        };

        $candidates = $candidates->sortByDesc(fn (User $candidate) => $score(collect([$candidate])))->take(40);

        return $candidates->map(function (User $seed) use ($candidates, $score) {
            $team = collect([$seed]);
            while ($team->count() < min(3, $candidates->count())) {
                $next = $candidates->whereNotIn('id', $team->pluck('id'))
                    ->sortByDesc(fn (User $candidate) => $score($team->concat([$candidate])))->first();
                $expanded = $team->concat([$next]);
                if ($team->count() >= 2 && $score($expanded) <= $score($team)) {
                    break;
                }
                $team = $expanded;
            }

            return ['members' => $team, 'score' => $score($team), 'key' => $team->pluck('id')->sort()->implode(',')];
        })->unique('key')->sortByDesc('score')->take(5)->values();
    }
}
