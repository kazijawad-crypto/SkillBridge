<?php

namespace Tests\Feature;

use App\Models\Invoice;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\Review;
use App\Models\Skill;
use App\Models\User;
use App\Services\EscrowService;
use App\Services\TaskService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TeamRiskAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    public function test_recommended_freelancers_join_only_by_accepting_and_client_controls_roles(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $ui = User::factory()->create(['role' => 'freelancer', 'name' => 'Design Specialist']);
        $api = User::factory()->create(['role' => 'freelancer', 'name' => 'API Specialist']);
        $busy = User::factory()->create(['role' => 'freelancer', 'name' => 'Committed Freelancer']);
        $project = $this->project($client);
        $this->project($client, $busy);
        $milestone = $this->milestone($project);
        $design = Skill::create(['name' => 'Design']);
        $backend = Skill::create(['name' => 'API']);
        $project->skills()->attach([$design->id => ['min_proficiency' => 4], $backend->id => ['min_proficiency' => 4]]);
        $ui->userSkills()->create(['skill_id' => $design->id, 'proficiency' => 4]);
        $api->userSkills()->create(['skill_id' => $backend->id, 'proficiency' => 4]);
        foreach ([$ui, $api, $busy] as $candidate) {
            $candidate->freelancerProfile()->create(['availability' => 'full_time']);
        }

        $this->actingAs($client)->get(route('teams.show', $project))->assertOk()
            ->assertSee('100% match')->assertSee($ui->name)->assertSee($api->name)->assertDontSee($busy->name);
        $this->post(route('teams.save', $project), ['name' => 'Delivery', 'candidates' => [$busy->id]])
            ->assertSessionHasErrors('candidates');
        $this->assertDatabaseCount('teams', 0);
        $this->post(route('teams.save', $project), ['name' => 'Delivery', 'candidates' => [$ui->id, $api->id]])->assertRedirect();

        $team = $project->team()->firstOrFail();
        $invitation = $team->members()->where('user_id', $ui->id)->firstOrFail();
        $this->assertEquals(1, $ui->notifications()->where('type', 'team_invitations')->count());
        $this->actingAs($api)->patch(route('team-invitations.respond', $invitation), ['status' => 'accepted'])->assertForbidden();
        $this->actingAs($ui)->get(route('teams.show', $project))->assertForbidden();
        $this->get(route('team-invitations.index'))->assertOk()->assertSee('Delivery');
        $competingProject = $this->project($client, $ui);
        $this->patch(route('team-invitations.respond', $invitation), ['status' => 'accepted'])->assertSessionHasErrors('status');
        $competingProject->update(['status' => 'closed']);
        $this->patch(route('team-invitations.respond', $invitation), ['status' => 'accepted'])->assertRedirect();
        $this->patch(route('team-invitations.respond', $invitation), ['status' => 'declined'])->assertConflict();
        $this->get(route('teams.show', $project))->assertOk()->assertDontSee($api->name);
        $this->patch(route('teams.role', [$project, $invitation]), ['role' => 'lead'])->assertForbidden();

        $this->actingAs($client)->patch(route('teams.role', [$project, $invitation]), ['role' => 'lead'])->assertRedirect();
        $this->assertTrue(app(TaskService::class)->canManage($milestone, $ui));
        $this->assertSame([$ui->id], app(TaskService::class)->assignableUsers($milestone)->pluck('id')->values()->all());
        $this->actingAs($api)->patch(route('team-invitations.respond', $team->members()->where('user_id', $api->id)->firstOrFail()), ['status' => 'declined'])->assertRedirect();
        $this->actingAs($client)->delete(route('teams.destroy', $project))->assertRedirect();
        $this->assertDatabaseCount('team_members', 0);
    }

    public function test_risk_handles_dependencies_and_only_alerts_on_increases(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $lead = User::factory()->create(['role' => 'freelancer']);
        $member = User::factory()->create(['role' => 'freelancer']);
        $outsider = User::factory()->create(['role' => 'freelancer']);
        $project = $this->project($client);
        $team = $project->team()->create(['name' => 'Delivery']);
        $team->members()->create(['user_id' => $lead->id, 'role' => 'lead', 'status' => 'accepted']);
        $team->members()->create(['user_id' => $member->id, 'status' => 'accepted']);
        $milestone = $this->milestone($project);
        $first = $milestone->tasks()->create(['title' => 'First task', 'due_date' => today()->subDay(), 'status' => 'todo', 'priority' => 'high']);
        $second = $milestone->tasks()->create(['title' => 'Second task', 'due_date' => today()->addDay(), 'status' => 'todo', 'priority' => 'medium']);

        $this->actingAs($outsider)->get(route('projects.risk.show', $project))->assertForbidden();
        $url = route('projects.risk.dependency', $project);
        $this->actingAs($lead)->post($url, ['task_id' => $second->id, 'depends_on_id' => $first->id, 'action' => 'add'])->assertRedirect();
        $this->post($url, ['task_id' => $first->id, 'depends_on_id' => $second->id, 'action' => 'add'])->assertSessionHasErrors('depends_on_id');
        $this->actingAs($member)->post(route('projects.risk.report', $project), ['description' => 'Waiting for approval.'])->assertRedirect();
        $blocker = $project->blockers()->firstOrFail();
        $this->patch(route('projects.risk.resolve', [$project, $blocker]), ['resolution' => 'Approved.'])->assertForbidden();
        $this->get(route('projects.risk.show', $project))->assertOk()->assertSee('Second task depends on First task');
        $this->actingAs($lead)->get(route('risk.index'))->assertOk()->assertSee($project->title);

        $this->artisan('projects:refresh-risk')->assertSuccessful();
        $initial = $project->risk()->firstOrFail()->score;
        $this->assertGreaterThan(30, $initial);
        $this->artisan('projects:refresh-risk')->assertSuccessful();
        $this->assertEquals(1, $client->notifications()->where('type', 'project_risk')->count());
        $this->assertEquals(1, $lead->notifications()->where('type', 'project_risk')->count());
        $this->assertEquals(0, $member->notifications()->where('type', 'project_risk')->count());

        $this->patch(route('projects.risk.resolve', [$project, $blocker]), ['resolution' => 'Approved.'])->assertRedirect();
        $first->update(['status' => 'done']);
        $this->artisan('projects:refresh-risk')->assertSuccessful();
        $this->assertLessThan($initial, $project->risk()->firstOrFail()->score);
        $this->assertEquals(1, $client->notifications()->where('type', 'project_risk')->count());
    }

    public function test_filtered_analytics_and_csv_reflect_payment_dates_and_project_access(): void
    {
        $client = User::factory()->create(['role' => 'client']);
        $freelancer = User::factory()->create(['role' => 'freelancer']);
        $outsider = User::factory()->create(['role' => 'client']);
        $project = $this->project($client, $freelancer);
        Proposal::create([
            'project_id' => $project->id, 'freelancer_id' => $freelancer->id, 'bid_amount' => 500,
            'deadline' => today()->addDay(), 'cover_note' => 'Delivery proposal', 'status' => 'accepted', 'last_offer_by' => 'freelancer',
        ]);
        $this->actingAs($freelancer)->post(route('projects.invoices.store', $project), ['subtotal' => 500, 'tax_amount' => 0])->assertRedirect();
        $invoice = Invoice::where('project_id', $project->id)->firstOrFail();
        $this->travelTo(now()->subDays(2));
        $this->actingAs($client)->post(route('invoices.pay', $invoice), ['amount' => 150])->assertRedirect();
        $this->travelBack();
        $this->post(route('invoices.pay', $invoice), ['amount' => 200])->assertRedirect();

        $milestone = $this->milestone($project);
        $this->actingAs($freelancer)->post(route('projects.invoices.store', $project), [
            'subtotal' => 40, 'tax_amount' => 0, 'milestone_id' => $milestone->id,
        ])->assertRedirect();
        $milestoneInvoice = Invoice::where('milestone_id', $milestone->id)->firstOrFail();
        $this->actingAs($client)->post(route('invoices.pay', $milestoneInvoice), ['amount' => 40])->assertRedirect();
        $escrow = app(EscrowService::class);
        $escrow->fundMilestone($milestone, 80);
        $escrow->releaseMilestone($milestone);
        $this->patch(route('projects.complete', $project))->assertSessionHasErrors('completion');
        $milestone->update(['status' => 'completed']);
        $this->patch(route('projects.complete', $project))->assertRedirect(route('projects.show', $project));
        $completion = $project->completion()->firstOrFail();
        Review::create([
            'project_id' => $project->id, 'project_completion_id' => $completion->id, 'reviewer_id' => $client->id,
            'reviewee_id' => $freelancer->id, 'reviewer_role' => 'client', 'rating' => 4,
            'reviewed_at' => now(), 'submitted_at' => now(),
        ]);

        $filter = ['project_id' => $project->id, 'from' => today()->toDateString(), 'through' => today()->toDateString()];
        $this->get(route('analytics.index', $filter))->assertOk()->assertSee('Total spending')->assertSee('USD 280.00')->assertDontSee('Proposal conversion');
        $this->actingAs($freelancer)->get(route('analytics.index', $filter))->assertOk()
            ->assertSee('Earnings')->assertSee('USD 280.00')->assertSee('4.00 / 5')->assertSee('Proposal conversion');
        $csv = $this->get(route('analytics.export', $filter))->assertOk()->assertDownload('skillbridge-analytics.csv')->streamedContent();
        $this->assertStringContainsString('"Completed projects",1', $csv);
        $this->assertStringContainsString('"On-time delivery",100%', $csv);
        $this->assertStringContainsString('"Proposal conversion",100%', $csv);
        $this->assertStringContainsString('Earnings,"USD 280.00"', $csv);
        $this->assertStringNotContainsString('350.00', $csv);
        $this->actingAs($outsider)->get(route('analytics.export', $filter))->assertNotFound();
    }

    private function project(User $client, ?User $freelancer = null): Project
    {
        return Project::create([
            'client_id' => $client->id, 'freelancer_id' => $freelancer?->id, 'title' => fake()->sentence(3),
            'status' => $freelancer ? 'in_progress' : 'open', 'budget' => 1200, 'deadline' => today()->addDay(),
        ]);
    }

    private function milestone(Project $project): Milestone
    {
        return $project->milestones()->create([
            'title' => 'Delivery milestone', 'description' => 'Scope', 'acceptance_criteria' => 'Approved',
            'amount' => 100, 'due_date' => today()->addDay(), 'status' => 'pending', 'position' => 1,
        ]);
    }
}
