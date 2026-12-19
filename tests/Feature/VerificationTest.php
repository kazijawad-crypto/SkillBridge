<?php

namespace Tests\Feature;

use App\Models\FreelancerProfile;
use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class VerificationTest extends TestCase
{
    use RefreshDatabase;

    private User $freelancer;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('verification');
        Storage::fake('public');
        $this->freelancer = User::factory()->create(['role' => 'freelancer']);
        $this->admin = User::factory()->create(['role' => 'admin']);
    }

    private function submitIdentity(): VerificationRequest
    {
        $this->actingAs($this->freelancer)->post(route('verification.store'), [
            'kind' => 'identity', 'submission' => 0, 'notes' => 'Please verify my private identity evidence.',
            'documents' => [UploadedFile::fake()->create('identity.pdf', 30, 'application/pdf')],
            'user_id' => $this->admin->id, 'status' => 'approved',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return $this->freelancer->verificationRequests()->where('kind', 'identity')->firstOrFail();
    }

    private function review(VerificationRequest $request, string $decision): void
    {
        $this->actingAs($this->admin)->post(route('verification.review', $request), [
            'submission' => $request->submission, 'decision' => $decision,
            'reason' => 'The submitted evidence was examined by the reviewer.',
        ])->assertSessionHasNoErrors()->assertRedirect();
    }

    public function test_guests_and_wrong_roles_cannot_submit_or_review(): void
    {
        $this->get(route('verification.index'))->assertRedirect('/login');
        $this->post(route('verification.store'))->assertRedirect('/login');
        $this->get(route('admin.verification.index'))->assertRedirect('/login');
        $request = VerificationRequest::factory()->create();
        foreach (['client', 'freelancer'] as $role) {
            $user = User::factory()->create(['role' => $role]);
            $this->actingAs($user)->get(route('admin.verification.index'))->assertForbidden();
            $this->post(route('verification.review', $request), ['submission' => 1, 'decision' => 'approved', 'reason' => 'An unauthorized approval attempt.'])->assertForbidden();
        }
        $this->actingAs(User::factory()->create(['role' => 'client']))->post(route('verification.store'), [])->assertForbidden();
        $this->actingAs($this->admin)->get(route('verification.create'))->assertForbidden();
    }

    public function test_identity_evidence_is_private_and_request_ownership_cannot_be_spoofed(): void
    {
        $request = $this->submitIdentity();
        $this->assertSame($this->freelancer->id, $request->user_id);
        $this->assertSame('pending', $request->status);
        $evidence = $request->evidence()->sole();
        Storage::disk('verification')->assertExists($evidence->file_path);
        Storage::disk('public')->assertMissing($evidence->file_path);
        $this->get(route('verification.show', $request))->assertOk()->assertSee('Pending review')->assertSee('identity.pdf');
        $this->get(route('verification.evidence', [$request, $evidence]))->assertDownload()->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->actingAs($this->admin)->get(route('verification.evidence', [$request, $evidence]))->assertDownload();
        $this->actingAs(User::factory()->create(['role' => 'freelancer']))->get(route('verification.show', $request))->assertForbidden();
        $this->get(route('verification.evidence', [$request, $evidence]))->assertForbidden();
        $this->actingAs($this->freelancer);
        $other = VerificationRequest::factory()->create(['user_id' => $this->freelancer->id, 'kind' => 'portfolio']);
        $this->get(route('verification.evidence', [$other, $evidence]))->assertNotFound();
    }

    public function test_evidence_limits_and_required_identity_document_are_validated(): void
    {
        $this->actingAs($this->freelancer)->post(route('verification.store'), ['kind' => 'identity', 'submission' => 0, 'notes' => 'Please verify my identity.'])
            ->assertSessionHasErrors('documents');
        foreach ([
            [UploadedFile::fake()->create('script.html', 5, 'text/html')],
            [UploadedFile::fake()->create('large.pdf', 5121, 'application/pdf')],
            array_map(fn () => UploadedFile::fake()->create('evidence.pdf', 1, 'application/pdf'), range(1, 6)),
        ] as $documents) {
            $this->post(route('verification.store'), ['kind' => 'identity', 'submission' => 0, 'notes' => 'Please verify my identity.', 'documents' => $documents])->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('verification_requests', 0);
        $this->assertCount(0, Storage::disk('verification')->allFiles());
    }

    public function test_initial_portfolio_submission_requires_evidence_and_only_owned_items(): void
    {
        $other = User::factory()->create(['role' => 'freelancer']);
        $profile = FreelancerProfile::create(['user_id' => $other->id]);
        $item = $profile->portfolioItems()->create(['title' => 'Private other work', 'type' => 'project']);
        $this->actingAs($this->freelancer);
        $data = ['kind' => 'portfolio', 'submission' => 0, 'notes' => 'Please verify this portfolio.'];
        $this->post(route('verification.store'), $data)->assertSessionHasErrors('documents');
        $this->post(route('verification.store'), $data + ['portfolio_item_ids' => [$item->id], 'documents' => [UploadedFile::fake()->create('certificate.pdf', 5, 'application/pdf')]])->assertSessionHasErrors('portfolio_item_ids');
        $this->assertDatabaseCount('verification_requests', 0);
        $this->assertCount(0, Storage::disk('verification')->allFiles());
    }

    public function test_approval_records_reason_notifies_owner_and_shows_only_approved_badges(): void
    {
        $request = $this->submitIdentity();
        $client = User::factory()->create(['role' => 'client']);
        $this->actingAs($client)->get(route('freelancers.show', $this->freelancer))->assertOk()->assertDontSee('Identity verified');
        $this->review($request, 'approved');
        $this->assertDatabaseHas('verification_decisions', ['verification_request_id' => $request->id, 'reviewer_id' => $this->admin->id, 'decision' => 'approved', 'submission' => 1]);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame(1, $this->freelancer->notifications()->where('type', 'verification')->count());
        $this->actingAs($client)->get(route('freelancers.show', $this->freelancer))->assertOk()->assertSee('Identity verified')->assertDontSee('identity.pdf')->assertDontSee('Please verify my private identity evidence.');
        $this->actingAs($this->freelancer)->get(route('verification.create', ['kind' => 'identity']))->assertOk()->assertDontSee('Submit for review');
    }

    public function test_information_request_and_rejection_allow_resubmission_without_erasing_history(): void
    {
        $request = $this->submitIdentity();
        $this->review($request, 'more_information');
        $this->actingAs($this->freelancer)->get(route('verification.show', $request))->assertOk()->assertSee('Add information and resubmit');
        $this->post(route('verification.store'), ['kind' => 'identity', 'submission' => 1, 'notes' => 'Here is the additional information you requested.'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $request->refresh();
        $this->assertSame(2, $request->submission);
        $this->assertSame(1, $request->evidence()->count());
        $this->review($request, 'rejected');
        $this->actingAs($this->freelancer)->post(route('verification.store'), [
            'kind' => 'identity', 'submission' => 2, 'notes' => 'Here is my corrected identity document.',
            'documents' => [UploadedFile::fake()->create('corrected.pdf', 40, 'application/pdf')],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $request->refresh();
        $this->assertSame(3, $request->submission);
        $this->assertSame(2, $request->evidence()->count());
        $this->assertSame(2, $request->decisions()->count());
        $this->assertSame('Please verify my private identity evidence.', $request->decisions()->where('submission', 1)->sole()->submission_notes);
        $this->review($request, 'approved');
        $this->assertSame(3, $request->decisions()->count());
    }

    public function test_duplicate_stale_and_invalid_decisions_cannot_overwrite_history(): void
    {
        $request = $this->submitIdentity();
        $this->actingAs($this->admin);
        foreach ([
            ['decision' => 'approved', 'reason' => '', 'submission' => 1],
            ['decision' => 'unknown', 'reason' => 'A sufficiently detailed explanation.', 'submission' => 1],
            ['decision' => 'approved', 'reason' => 'A sufficiently detailed explanation.', 'submission' => 2],
        ] as $data) {
            $this->post(route('verification.review', $request), $data)->assertSessionHasErrors();
        }
        $this->assertDatabaseCount('verification_decisions', 0);
        $this->review($request, 'rejected');
        $this->actingAs($this->freelancer)->post(route('verification.store'), ['kind' => 'identity', 'submission' => 1, 'notes' => 'Here is a corrected explanation.'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('verification.review', $request), ['decision' => 'approved', 'reason' => 'A sufficiently detailed explanation.', 'submission' => 1])->assertSessionHasErrors('decision');
        $this->assertDatabaseCount('verification_decisions', 1);
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_pending_or_approved_requests_cannot_be_replaced(): void
    {
        $request = $this->submitIdentity();
        $this->post(route('verification.store'), ['kind' => 'identity', 'submission' => 1, 'notes' => 'A duplicate submission attempt.'])->assertSessionHasErrors('kind');
        $this->review($request, 'approved');
        $this->actingAs($this->freelancer)->post(route('verification.store'), ['kind' => 'identity', 'submission' => 1, 'notes' => 'Another duplicate submission attempt.'])->assertSessionHasErrors('kind');
        $this->assertDatabaseCount('verification_requests', 1);
        $this->assertSame(1, $request->evidence()->count());
    }

    public function test_verification_preference_suppresses_alert_without_blocking_the_decision(): void
    {
        $request = $this->submitIdentity();
        $this->freelancer->notificationPreference()->create(['verification' => false]);
        $this->review($request, 'approved');
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame(0, $this->freelancer->notifications()->count());
    }

    public function test_owner_status_pages_and_admin_queue_filters_render(): void
    {
        $request = $this->submitIdentity();
        $this->get(route('verification.index'))->assertOk()->assertSee('Pending review');
        $this->get(route('verification.create', ['kind' => 'portfolio']))->assertOk()->assertSee('Link your portfolio items');
        $this->actingAs($this->admin)->get(route('admin.verification.index'))->assertOk()->assertSee($this->freelancer->name);
        $this->get(route('admin.verification.index', ['status' => 'approved']))->assertOk()->assertDontSee($this->freelancer->name);
        $this->get(route('admin.verification.index', ['status' => 'invalid']))->assertSessionHasErrors('status');
        $this->review($request, 'approved');
        $this->get(route('admin.verification.index', ['status' => 'approved']))->assertOk()->assertSee($this->freelancer->name);
    }

    public function test_missing_evidence_returns_not_found(): void
    {
        $request = $this->submitIdentity();
        $evidence = $request->evidence()->sole();
        Storage::disk('verification')->delete($evidence->file_path);
        $this->get(route('verification.evidence', [$request, $evidence]))->assertNotFound();
    }

    public function test_portfolio_snapshots_survive_source_edits_and_deletion(): void
    {
        $profile = FreelancerProfile::create(['user_id' => $this->freelancer->id]);
        Storage::disk('public')->put('portfolio/certificate.pdf', 'original document contents');
        $item = $profile->portfolioItems()->create(['title' => 'Original work', 'description' => 'Original submitted description', 'type' => 'project', 'url' => 'https://example.com/work', 'file_path' => 'portfolio/certificate.pdf']);
        $this->actingAs($this->freelancer)->post(route('verification.store'), [
            'kind' => 'portfolio', 'submission' => 0, 'notes' => 'Please verify my portfolio work.',
            'portfolio_item_ids' => [$item->id],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $request = $this->freelancer->verificationRequests()->sole();
        $evidence = $request->evidence()->sole();
        $this->assertSame('original document contents', Storage::disk('verification')->get($evidence->file_path));
        $item->update(['title' => 'Edited work', 'description' => 'Edited description']);
        Storage::disk('public')->delete('portfolio/certificate.pdf');
        $item->delete();
        $this->assertNull($evidence->fresh()->portfolio_item_id);
        $this->get(route('verification.show', $request))->assertOk()->assertSee('Original submitted description')->assertDontSee('Edited description');
        $this->get(route('verification.evidence', [$request, $evidence]))->assertDownload();
        $this->review($request, 'approved');
        $this->actingAs($this->freelancer)->get(route('freelancers.show', $this->freelancer))->assertOk()->assertSee('Portfolio verified');
    }

    public function test_combined_document_limit_and_stale_resubmissions_are_rejected(): void
    {
        $this->actingAs($this->freelancer)->post(route('verification.store'), [
            'kind' => 'identity', 'submission' => 0, 'notes' => 'Please verify my identity evidence.',
            'documents' => array_map(fn () => UploadedFile::fake()->create('id.pdf', 2048, 'application/pdf'), range(1, 4)),
        ])->assertSessionHasErrors('documents');
        $this->assertDatabaseCount('verification_requests', 0);
        $request = $this->submitIdentity();
        $this->review($request, 'rejected');
        $this->actingAs($this->freelancer)->post(route('verification.store'), [
            'kind' => 'identity', 'submission' => 0, 'notes' => 'This form contains a stale submission.',
        ])->assertSessionHasErrors('submission');
        $this->assertSame(1, $request->fresh()->submission);
    }

    public function test_account_deletion_removes_private_verification_files(): void
    {
        $request = $this->submitIdentity();
        $evidence = $request->evidence()->sole();
        $this->delete(route('profile.destroy'), ['password' => 'password'])->assertRedirect('/');
        Storage::disk('verification')->assertMissing($evidence->file_path);
        $this->assertDatabaseMissing('verification_requests', ['id' => $request->id]);
    }

    public function test_duplicate_submission_preserves_approved_identity_and_evidence(): void
    {
        $request = $this->submitIdentity();
        $this->review($request, 'approved');

        $this->actingAs($this->freelancer)->post(route('verification.store'), [
            'kind' => 'identity', 'submission' => 1, 'notes' => 'Please replace my identity document.',
            'documents' => [UploadedFile::fake()->create('replacement.pdf', 5, 'application/pdf')],
        ])->assertSessionHasErrors('kind');

        $this->assertDatabaseCount('verification_requests', 1);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame(1, $request->evidence()->count());
        $this->assertSame(1, $request->decisions()->count());
    }

    public function test_invalid_old_input_redisplays_usable_forms(): void
    {
        FreelancerProfile::create(['user_id' => $this->freelancer->id])->portfolioItems()->create(['title' => 'Own work', 'type' => 'project']);
        $form = route('verification.create', ['kind' => 'portfolio']);
        $this->actingAs($this->freelancer)->from($form)->post(route('verification.store'), [
            'kind' => 'portfolio', 'submission' => 0, 'notes' => ['invalid'], 'portfolio_item_ids' => 'invalid',
        ])->assertSessionHasErrors(['notes', 'portfolio_item_ids']);
        $this->get($form)->assertOk()->assertSee('Own work');
        $request = $this->submitIdentity();
        $this->actingAs($this->admin)->from(route('verification.show', $request))->post(route('verification.review', $request), [
            'submission' => 1, 'decision' => 'approved', 'reason' => ['invalid'],
        ])->assertSessionHasErrors('reason');
        $this->get(route('verification.show', $request))->assertOk()->assertSee('Review evidence');
        $this->assertSame('pending', $request->fresh()->status);
    }

    public function test_name_change_requires_reverification_and_retains_previous_decisions(): void
    {
        $request = $this->submitIdentity();
        $this->review($request, 'approved');
        $portfolio = $this->freelancer->verificationRequests()->create([
            'kind' => 'portfolio', 'status' => 'approved', 'submission' => 1,
            'notes' => 'Approved portfolio evidence.', 'submitted_at' => now(),
        ]);
        $this->actingAs($this->freelancer)->patch(route('profile.update'), [
            'name' => 'A different name', 'email' => $this->freelancer->email,
        ])->assertSessionHasNoErrors();
        $this->assertSame('reverification_required', $request->fresh()->status);
        $this->get(route('profile.edit'))->assertOk()->assertSee('Your name changed, so your identity needs a new review.');
        $this->get(route('profile.edit'))->assertOk()->assertSee('Your name changed, so your identity needs a new review.')
            ->assertSee(route('verification.create', ['kind' => 'identity']), false);
        $this->assertSame('approved', $portfolio->fresh()->status);
        $this->assertSame(1, $request->decisions()->count());
        $this->assertSame('approved', $request->decisions()->sole()->decision);
        $this->get(route('freelancers.show', $this->freelancer))->assertOk()->assertDontSee('Identity verified')->assertSee('Portfolio verified');
        $this->get(route('verification.show', $request))->assertOk()->assertSee('Add information and resubmit');
        $this->get(route('verification.create', ['kind' => 'identity']))->assertOk()->assertSee('Resubmit for review');
        $this->post(route('verification.store'), [
            'kind' => 'identity', 'submission' => 1, 'notes' => 'Please review the identity evidence with my corrected name.',
        ])->assertSessionHasNoErrors();
        $request->refresh();
        $this->assertSame(2, $request->submission);
        $this->review($request, 'approved');
        $this->assertSame(2, $request->decisions()->count());
        $this->actingAs($this->freelancer)->get(route('freelancers.show', $this->freelancer))->assertOk()->assertSee('Identity verified');
    }

    public function test_name_change_blocks_stale_pending_review_but_unchanged_name_keeps_approval(): void
    {
        $request = $this->submitIdentity();
        $this->patch(route('profile.update'), ['name' => 'Corrected name', 'email' => $this->freelancer->email])->assertSessionHasNoErrors();
        $this->actingAs($this->admin)->post(route('verification.review', $request), [
            'submission' => 1, 'decision' => 'approved', 'reason' => 'Approval from an outdated review form.',
        ])->assertSessionHasErrors('decision');
        $this->assertSame(0, $request->decisions()->count());
        $this->actingAs($this->freelancer)->post(route('verification.store'), [
            'kind' => 'identity', 'submission' => 1, 'notes' => 'Please review my corrected identity.',
        ])->assertSessionHasNoErrors();
        $request->refresh();
        $this->review($request, 'approved');
        $this->actingAs($this->freelancer)->patch(route('profile.update'), [
            'name' => 'Corrected name', 'email' => 'changed-email@example.com',
        ])->assertSessionHasNoErrors();
        $this->assertSame('approved', $request->fresh()->status);
    }
}
