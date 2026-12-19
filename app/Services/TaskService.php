<?php

namespace App\Services;

use App\Models\Milestone;
use App\Models\Task;
use App\Models\User;
use DomainException;
use Illuminate\Support\Collection;

class TaskService
{
    /** The freelancer accepted for the project manages its tasks (team lead). */
    public function canManage(Milestone $milestone, User $user): bool
    {
        return $milestone->project->freelancer_id === $user->id
            || $milestone->project->hasTeamRole($user, 'lead');
    }

    /** Client or accepted freelancer may view the task board. */
    public function canView(Milestone $milestone, User $user): bool
    {
        return $milestone->project->client_id === $user->id
            || $milestone->project->freelancer_id === $user->id
            || $milestone->project->hasTeamRole($user);
    }

    /** Tasks may be assigned to the primary freelancer or an accepted team member. */
    public function assignableUsers(Milestone $milestone): Collection
    {
        $project = $milestone->project;
        $members = $project->team?->members()->where('status', 'accepted')->with('user')->get()->pluck('user') ?? collect();

        return $members->push($project->freelancer)->filter()->unique('id');
    }

    public function create(Milestone $milestone, User $actor, array $data): Task
    {
        $this->guardManage($milestone, $actor);

        if ($milestone->status === 'completed') {
            throw new DomainException('This milestone is completed, so no new tasks can be added.');
        }

        $this->guardAssignee($milestone, $data['assignee_id'] ?? null);

        return $milestone->tasks()->create([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'assignee_id' => $data['assignee_id'] ?? null,
            'status' => $data['status'],
            'priority' => $data['priority'],
            'due_date' => $data['due_date'],
        ]);
    }

    public function update(Task $task, User $actor, array $data): Task
    {
        $milestone = $task->milestone;

        $this->guardManage($milestone, $actor);
        $this->guardAssignee($milestone, $data['assignee_id'] ?? null);

        $task->update([
            'title' => $data['title'],
            'description' => $data['description'] ?? null,
            'assignee_id' => $data['assignee_id'] ?? null,
            'status' => $data['status'],
            'priority' => $data['priority'],
            'due_date' => $data['due_date'],
        ]);

        return $task->refresh();
    }

    public function delete(Task $task, User $actor): void
    {
        $this->guardManage($task->milestone, $actor);

        $task->delete();
    }

    private function guardManage(Milestone $milestone, User $actor): void
    {
        if (! $this->canManage($milestone, $actor)) {
            throw new DomainException('Only the assigned freelancer or a team lead can manage its tasks.');
        }
    }

    private function guardAssignee(Milestone $milestone, ?int $assigneeId): void
    {
        if ($assigneeId === null) {
            return; // unassigned is allowed
        }
        if (! $this->assignableUsers($milestone)->contains('id', $assigneeId)) {
            throw new DomainException('That person is not on this project, so the task cannot be assigned to them.');
        }
    }
}
