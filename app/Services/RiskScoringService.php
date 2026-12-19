<?php

namespace App\Services;

use App\Models\Milestone;
use App\Models\Project;
use App\Models\ProjectRisk;
use App\Models\Task;
use App\Models\User;
use Illuminate\Support\Facades\DB;

class RiskScoringService
{
    /** @return array{score: int, overdue: int, waiting: int, lateMilestones: int, progress: ?int, openBlockers: int} */
    public function assess(Project $project): array
    {
        $project->loadMissing(['milestones.tasks.dependencies', 'blockers']);
        $today = today();
        $milestones = $project->milestones;
        $tasks = $milestones->flatMap->tasks;
        $unfinished = $tasks->where('status', '!=', 'done');
        $overdue = $unfinished->filter(fn (Task $task) => $task->due_date?->lt($today))->count();
        $waiting = $unfinished->filter(fn (Task $task) => $task->dependencies->contains(fn (Task $dependency) => $dependency->status !== 'done'))->count();
        $lateMilestones = $milestones->where('status', '!=', 'completed')
            ->filter(fn (Milestone $milestone) => $milestone->due_date?->lt($today))->count();
        $openBlockers = $project->blockers->whereNull('resolved_at')->count();
        $progress = $milestones->isEmpty() ? null : (int) round(100 * $milestones->where('status', 'completed')->count() / $milestones->count());
        $nearDeadline = $project->deadline?->lte($today->copy()->addDays(7));
        $milestonePressure = $nearDeadline && $progress !== null ? (100 - $progress) / 100 : 0;

        $taskCount = max(1, $tasks->count());
        $lateShare = $lateMilestones / max(1, $milestones->count());

        $points = 35 * $overdue / $taskCount;
        $points += 20 * $waiting / $taskCount;
        $points += 20 * max($milestonePressure, $lateShare);
        $points += min(25, 10 * $openBlockers);
        if ($project->deadline?->lt($today)) {
            $points += 30;
        }
        $score = (int) round(min(100, $points));

        return compact('score', 'overdue', 'waiting', 'lateMilestones', 'progress', 'openBlockers');
    }

    public function refresh(Project $project, NotificationService $notifications): void
    {
        DB::transaction(function () use ($project, $notifications) {
            $project = Project::lockForUpdate()->find($project->id);
            if (! $project?->isActiveForCoordination()) {
                return;
            }

            $previous = $project->risk;
            $score = $this->assess($project)['score'];
            if ($previous?->score === $score) {
                return;
            }
            $project->risk()->updateOrCreate([], ['score' => $score]);

            if ($score > ($previous?->score ?? 0)) {
                $leads = $project->team?->members()->where('status', 'accepted')->where('role', 'lead')->pluck('user_id') ?? collect();
                $level = ProjectRisk::level($score);
                foreach (User::whereKey($leads->push($project->client_id)->unique()->all())->get() as $recipient) {
                    $notifications->send($recipient, 'project_risk', "Risk increased: {$project->title} ({$level}, {$score}/100)", route('projects.risk.show', $project, absolute: false));
                }
            }
        }, attempts: 3);
    }
}
