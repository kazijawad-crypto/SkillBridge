<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Models\TeamMember;
use App\Models\User;
use App\Services\NotificationService;
use App\Services\TeamFormationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class TeamController extends Controller
{
    public function show(Request $request, Project $project, TeamFormationService $formation): View
    {
        $canManage = Gate::allows('update', $project);
        abort_unless($canManage || $project->hasTeamRole($request->user()), 403);
        $team = $project->team()->with('members.user')->first();
        $canManage = $canManage && $project->isActiveForCoordination();
        $recommendations = $canManage
            ? $formation->recommendations($project, $team?->members->whereIn('status', ['pending', 'accepted'])->pluck('user_id') ?? collect())
            : collect();

        return view('teams.show', compact('project', 'team', 'canManage', 'recommendations'));
    }

    public function save(Request $request, Project $project, TeamFormationService $formation, NotificationService $notifications): RedirectResponse
    {
        Gate::authorize('update', $project);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'candidates' => ['sometimes', 'array', 'max:3'],
            'candidates.*' => ['required', 'integer', 'distinct', Rule::exists('users', 'id')->where('role', 'freelancer')],
        ]);

        DB::transaction(function () use ($project, $data, $formation, $notifications) {
            $project = Project::lockForUpdate()->findOrFail($project->id);
            abort_unless($project->isActiveForCoordination(), 409);
            $team = $project->team()->updateOrCreate([], ['name' => $data['name']]);

            foreach (User::whereKey($data['candidates'] ?? [])->get() as $candidate) {
                $member = $team->members()->where('user_id', $candidate->id)->first();
                if ($member && $member->status !== 'declined') {
                    continue;
                }
                if ($formation->conflicts($project, $candidate)) {
                    throw ValidationException::withMessages(['candidates' => "{$candidate->name} has an active commitment on another project."]);
                }
                $team->members()->updateOrCreate(['user_id' => $candidate->id], ['role' => 'member', 'status' => 'pending']);
                $notifications->send($candidate, 'team_invitations', "Team invitation: {$project->title}", route('team-invitations.index', absolute: false));
            }
        });

        return back()->with('success', 'Team saved.');
    }

    public function invitations(Request $request): View
    {
        abort_unless($request->user()->isFreelancer(), 403);
        $invitations = TeamMember::where('user_id', $request->user()->id)
            ->with('team.project')->latest()->paginate(20);

        return view('teams.invitations', compact('invitations'));
    }

    public function respond(Request $request, TeamMember $member, TeamFormationService $formation): RedirectResponse
    {
        abort_unless($member->user_id === $request->user()->id && $request->user()->isFreelancer(), 403);
        $status = $request->validate(['status' => ['required', Rule::in(['accepted', 'declined'])]])['status'];

        DB::transaction(function () use ($member, $status, $formation) {
            User::lockForUpdate()->findOrFail($member->user_id);
            $project = Project::lockForUpdate()->findOrFail($member->team->project_id);
            $invitation = TeamMember::lockForUpdate()->findOrFail($member->id);
            abort_unless($invitation->status === 'pending', 409);
            if ($status === 'accepted') {
                abort_unless($project->isActiveForCoordination(), 409);
                if ($formation->conflicts($project, $member->user)) {
                    throw ValidationException::withMessages(['status' => 'You have an active commitment on another project.']);
                }
            }
            $invitation->update(['status' => $status]);
        }, attempts: 3);

        return back()->with('success', 'Invitation '.$status.'.');
    }

    public function role(Request $request, Project $project, TeamMember $member): RedirectResponse
    {
        Gate::authorize('update', $project);
        $data = $request->validate(['role' => ['required', Rule::in(['lead', 'member'])]]);
        abort_unless($project->isActiveForCoordination(), 409);
        abort_unless($member->team->project_id === $project->id && $member->status === 'accepted', 404);
        $member->update($data);

        return back()->with('success', 'Team role updated.');
    }

    public function destroy(Project $project): RedirectResponse
    {
        Gate::authorize('update', $project);
        DB::transaction(function () use ($project) {
            $project = Project::lockForUpdate()->findOrFail($project->id);
            abort_unless($project->isActiveForCoordination(), 409);
            $team = $project->team;
            if ($team) {
                $memberIds = $team->members()->where('status', 'accepted')->pluck('user_id')
                    ->reject(fn (int $id) => $id === $project->freelancer_id);
                Task::whereHas('milestone', fn ($query) => $query->where('project_id', $project->id))
                    ->where('status', '!=', 'done')->whereIn('assignee_id', $memberIds)->update(['assignee_id' => null]);
                $team->delete();
            }
        });

        return back()->with('success', 'Team disbanded.');
    }
}
