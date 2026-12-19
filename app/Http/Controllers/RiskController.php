<?php

namespace App\Http\Controllers;

use App\Models\Blocker;
use App\Models\Project;
use App\Models\ProjectRisk;
use App\Models\Task;
use App\Services\RiskScoringService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RiskController extends Controller
{
    public function index(Request $request, RiskScoringService $risk): View
    {
        $user = $request->user();
        abort_unless($user->isClient() || $user->isFreelancer(), 403);
        $projects = Project::whereIn('status', ['open', 'in_progress'])
            ->whereDoesntHave('completion', fn (Builder $query) => $query->where('completion_status', 'completed'))
            ->where(function (Builder $query) use ($user) {
                $query->where('client_id', $user->id)->orWhereHas('team.members', fn (Builder $members) => $members
                    ->where('user_id', $user->id)->where('role', 'lead')->where('status', 'accepted'));
            })
            ->with(['milestones.tasks.dependencies', 'blockers'])->orderByDesc(
                ProjectRisk::select('score')->whereColumn('project_id', 'projects.id')
            )->orderBy('deadline')->paginate(15);
        $scores = $projects->getCollection()->mapWithKeys(fn (Project $project) => [$project->id => $risk->assess($project)['score']]);

        return view('risk.index', compact('projects', 'scores'));
    }

    public function show(Request $request, Project $project, RiskScoringService $risk): View
    {
        $this->authorizeParticipant($request, $project);
        $metrics = $risk->assess($project);
        $tasks = $project->milestones->flatMap->tasks;
        $blockers = $project->blockers()->with('reporter')->latest()->paginate(15);
        $canManage = $project->isActiveForCoordination()
            && ($project->client_id === $request->user()->id || $project->hasTeamRole($request->user(), 'lead'));
        $active = $project->isActiveForCoordination();

        return view('risk.show', compact('project', 'metrics', 'tasks', 'blockers', 'canManage', 'active'));
    }

    public function report(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeParticipant($request, $project);
        abort_unless($project->isActiveForCoordination(), 409);
        $data = $request->validate(['description' => ['required', 'string', 'max:1000']]);
        $project->blockers()->create($data + ['reported_by' => $request->user()->id]);

        return back()->with('success', 'Blocker reported.');
    }

    public function resolve(Request $request, Project $project, Blocker $blocker): RedirectResponse
    {
        $this->authorizeManager($request, $project);
        abort_unless($blocker->project_id === $project->id, 404);
        $resolution = $request->validate(['resolution' => ['required', 'string', 'max:1000']])['resolution'];
        $updated = $project->blockers()->whereKey($blocker->id)->whereNull('resolved_at')->update([
            'resolution' => $resolution, 'resolved_at' => now(), 'resolved_by' => $request->user()->id,
        ]);
        abort_unless($updated === 1, 409);

        return back()->with('success', 'Blocker resolved.');
    }

    public function dependency(Request $request, Project $project): RedirectResponse
    {
        $this->authorizeManager($request, $project);
        $data = $request->validate([
            'task_id' => ['required', 'integer'],
            'depends_on_id' => ['required', 'integer', 'different:task_id'],
            'action' => ['required', 'in:add,remove'],
        ]);

        DB::transaction(function () use ($request, $project, $data) {
            $project = Project::lockForUpdate()->findOrFail($project->id);
            $this->authorizeManager($request, $project);
            $tasks = Task::whereHas('milestone', fn (Builder $milestones) => $milestones->where('project_id', $project->id))
                ->with('dependencies')->get()->keyBy('id');
            $task = $tasks->get($data['task_id']);
            $dependency = $tasks->get($data['depends_on_id']);
            abort_unless($task && $dependency, 404);

            if ($data['action'] === 'remove') {
                $task->dependencies()->detach($dependency);

                return;
            }

            if ($this->wouldCreateCycle($tasks, $task, $dependency)) {
                throw ValidationException::withMessages(['depends_on_id' => 'This dependency would create a cycle.']);
            }
            $task->dependencies()->syncWithoutDetaching([$dependency->id]);
        });

        return back()->with('success', 'Task dependencies updated.');
    }

    private function authorizeParticipant(Request $request, Project $project): void
    {
        $user = $request->user();
        abort_unless($project->client_id === $user->id || $project->freelancer_id === $user->id || $project->hasTeamRole($user), 403);
    }

    private function authorizeManager(Request $request, Project $project): void
    {
        abort_unless($project->client_id === $request->user()->id || $project->hasTeamRole($request->user(), 'lead'), 403);
        abort_unless($project->isActiveForCoordination(), 409);
    }

    private function wouldCreateCycle(Collection $tasks, Task $task, Task $dependency): bool
    {
        // Follow prerequisites from the proposed dependency back toward the task.
        $pending = [$dependency->id];
        $visited = [];
        while ($pending !== []) {
            $id = array_pop($pending);
            if ($id === $task->id) {
                return true;
            }
            if (isset($visited[$id]) || ! $tasks->has($id)) {
                continue;
            }
            $visited[$id] = true;
            foreach ($tasks->get($id)->dependencies as $prerequisite) {
                $pending[] = $prerequisite->id;
            }
        }

        return false;
    }
}
