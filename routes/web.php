<?php

use App\Http\Controllers\AnalyticsController;
use App\Http\Controllers\RiskController;
use App\Http\Controllers\TeamController;
use App\Http\Controllers\EscrowController;
use App\Http\Controllers\FreelancerProfileController;
use App\Http\Controllers\FreelancerPublicProfileController;
use App\Http\Controllers\LandingController;
use App\Http\Controllers\MatchingController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\MilestoneController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PortfolioController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\ProjectController;
use App\Http\Controllers\ProjectDiscoveryController;
use App\Http\Controllers\RecommendationController;
use App\Http\Controllers\SavedSearchController;
use App\Http\Controllers\SkillEndorsementController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\VerificationReviewController;
use App\Http\Controllers\ReputationController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ReviewController;
use App\Http\Controllers\InvoiceController;
use App\Http\Controllers\DisputeController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Web Routes
|--------------------------------------------------------------------------
|
| SkillBridge web routes. The root path serves the landing page via LandingController.
|
*/

Route::get('/', [LandingController::class, 'index'])->name('home');

Route::get('/dashboard', function () {
    return view('dashboard');
})->middleware(['auth', 'verified'])->name('dashboard');

Route::middleware('auth')->group(function () {

    Route::get('/projects/{project}/team', [TeamController::class, 'show'])->name('teams.show');
    Route::post('/projects/{project}/team', [TeamController::class, 'save'])->name('teams.save');
    Route::delete('/projects/{project}/team', [TeamController::class, 'destroy'])->name('teams.destroy');
    Route::patch('/projects/{project}/team/{member}/role', [TeamController::class, 'role'])->name('teams.role');
    Route::get('/team-invitations', [TeamController::class, 'invitations'])->name('team-invitations.index');
    Route::patch('/team-invitations/{member}', [TeamController::class, 'respond'])->name('team-invitations.respond');

    Route::get('/project-risk', [RiskController::class, 'index'])->name('risk.index');
    Route::get('/projects/{project}/risk', [RiskController::class, 'show'])->name('projects.risk.show');
    Route::post('/projects/{project}/risk/blockers', [RiskController::class, 'report'])->name('projects.risk.report');
    Route::patch('/projects/{project}/risk/blockers/{blocker}', [RiskController::class, 'resolve'])->name('projects.risk.resolve');
    Route::post('/projects/{project}/risk/dependencies', [RiskController::class, 'dependency'])->name('projects.risk.dependency');

    Route::get('/analytics', [AnalyticsController::class, 'index'])->name('analytics.index');
    Route::get('/analytics/export', [AnalyticsController::class, 'export'])->name('analytics.export');

    Route::get('/verification', [VerificationController::class, 'index'])->name('verification.index');
    Route::get('/verification/create', [VerificationController::class, 'create'])->name('verification.create');
    Route::post('/verification', [VerificationController::class, 'store'])->middleware('throttle:10,1')->name('verification.store');
    Route::get('/verification/{verificationRequest}', [VerificationController::class, 'show'])->name('verification.show');
    Route::get('/verification/{verificationRequest}/evidence/{evidence}', [VerificationController::class, 'download'])->name('verification.evidence');
    Route::get('/admin/verification', [VerificationReviewController::class, 'index'])->name('admin.verification.index');
    Route::post('/admin/verification/{verificationRequest}/decision', [VerificationReviewController::class, 'store'])->name('verification.review');

    Route::get('/messages', [MessageController::class, 'index'])->name('messages.index');
    Route::get('/messages/create', [MessageController::class, 'create'])->name('messages.create');
    Route::post('/messages', [MessageController::class, 'store'])->middleware('throttle:30,1')->name('messages.store');
    Route::get('/messages/{conversation}', [MessageController::class, 'show'])->name('messages.show');
    Route::get('/messages/{conversation}/poll', [MessageController::class, 'show'])->name('messages.poll');
    Route::post('/messages/{conversation}', [MessageController::class, 'send'])->middleware('throttle:30,1')->name('messages.send');
    Route::patch('/messages/{conversation}/{message}', [MessageController::class, 'update'])->name('messages.update');
    Route::delete('/messages/{conversation}/{message}', [MessageController::class, 'destroy'])->name('messages.destroy');

    Route::get('/notifications', [NotificationController::class, 'index'])->name('notifications.index');
    Route::get('/notifications/poll', [NotificationController::class, 'index'])->name('notifications.poll');
    Route::get('/notifications/count', [NotificationController::class, 'count'])->name('notifications.count');
    Route::get('/notifications/preferences', [NotificationController::class, 'preferences'])->name('notifications.preferences');
    Route::patch('/notifications/preferences', [NotificationController::class, 'updatePreferences'])->name('notifications.preferences.update');
    Route::patch('/notifications/read-all', [NotificationController::class, 'readAll'])->name('notifications.read-all');
    Route::patch('/notifications/{notification}/read', [NotificationController::class, 'read'])->name('notifications.read');

    // ── Breeze profile ────────────────────────────────────────────────────────
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');

    // Reputation Controller YeezyBoy
    Route::get('/profile/reputation/{user?}', [ReputationController::class, 'show'])->name('profile.reputation');
    Route::post('/profile/reputation/{user?}/recalculate', [ReputationController::class, 'recalculate'])->name('profile.reputation.recalculate');
    Route::get('/admin/metrics', [ReputationController::class, 'adminMetrics'])->name('admin.metrics');


    // ── Project discovery (all authenticated users) ───────────────────────────
    // Registered BEFORE the client resource so /projects resolves here, not to index()
    Route::get('/projects', [ProjectDiscoveryController::class, 'index'])->name('projects.index');

    // ── Client project management ─────────────────────────────────────────────
    // /projects/create must be before /projects/{project} to avoid clash
    Route::get('/projects/create', [ProjectController::class, 'create'])->name('projects.create');
    Route::post('/projects', [ProjectController::class, 'store'])->name('projects.store');
    Route::get('/projects/{project}', [ProjectController::class, 'show'])->name('projects.show');
    Route::get('/projects/{project}/edit', [ProjectController::class, 'edit'])->name('projects.edit');
    Route::patch('/projects/{project}', [ProjectController::class, 'update'])->name('projects.update');
    Route::patch('/projects/{project}/complete', [ProjectController::class, 'complete'])->name('projects.complete');
    Route::patch('/projects/{project}/close', [ProjectController::class, 'close'])->name('projects.close');
    Route::get('/projects/{project}/matches', [MatchingController::class, 'index'])->name('projects.matches.index');

    // Client's own project list (separate from discovery)
    Route::get('/my-projects', [ProjectController::class, 'index'])->name('my-projects.index');

    // ── Milestones (Walid's module — untouched) ───────────────────────────────
    Route::resource('projects.milestones', MilestoneController::class)->except('show');

    // ── Escrow & milestone payments (R11 / F11) ─────────────────────────────
    Route::get('/projects/{project}/escrow', [EscrowController::class, 'show'])
        ->name('projects.escrow.show');
    Route::post('/projects/{project}/escrow/assign-freelancer', [EscrowController::class, 'assignFreelancer'])
        ->name('projects.escrow.assign-freelancer');
    Route::post('/projects/{project}/milestones/{milestone}/escrow/fund', [EscrowController::class, 'fund'])
        ->name('projects.milestones.escrow.fund');
    Route::post('/projects/{project}/milestones/{milestone}/escrow/release', [EscrowController::class, 'release'])
        ->name('projects.milestones.escrow.release');
    Route::post('/projects/{project}/milestones/{milestone}/escrow/refund', [EscrowController::class, 'refund'])
        ->name('projects.milestones.escrow.refund');

    // ── Freelancer profile & skills ───────────────────────────────────────────
    Route::get('/freelancer/profile', [FreelancerProfileController::class, 'edit'])->name('freelancer.profile.edit');
    Route::patch('/freelancer/profile', [FreelancerProfileController::class, 'update'])->name('freelancer.profile.update');
    Route::post('/freelancer/skills', [FreelancerProfileController::class, 'addSkill'])->name('freelancer.skills.add');
    Route::delete('/freelancer/skills/{userSkill}', [FreelancerProfileController::class, 'removeSkill'])->name('freelancer.skills.remove');

    // ── Portfolio (freelancer) ────────────────────────────────────────────────
    Route::resource('portfolio', PortfolioController::class)->except('show');

    // ── Skill endorsements ────────────────────────────────────────────────────
    Route::post('/endorsements', [SkillEndorsementController::class, 'store'])->name('endorsements.store');
    Route::delete('/endorsements/{skillEndorsement}', [SkillEndorsementController::class, 'destroy'])->name('endorsements.destroy');

    // ── Public freelancer profiles ────────────────────────────────────────────
    Route::get('/freelancers/{user}', [FreelancerPublicProfileController::class, 'show'])->name('freelancers.show');

    // ── Saved searches (freelancer) ───────────────────────────────────────────
    Route::resource('saved-searches', SavedSearchController::class)
        ->only(['index', 'store', 'update', 'destroy'])
        ->parameters(['saved-searches' => 'savedSearch']);
    Route::patch('/saved-searches/{savedSearch}/toggle', [SavedSearchController::class, 'toggle'])
        ->name('saved-searches.toggle');

    // ── Project recommendations (freelancer) ──────────────────────────────────
    Route::get('/recommendations', [RecommendationController::class, 'index'])
        ->name('recommendations.index');

    // Project Invoices & Operational Expenses (R13)
    Route::get('/projects/{project}/invoices', [InvoiceController::class, 'index'])->name('projects.invoices.index');
    Route::post('/projects/{project}/invoices', [InvoiceController::class, 'store'])->name('projects.invoices.store');
    Route::post('/invoices/{invoice}/pay', [InvoiceController::class, 'pay'])->name('invoices.pay');

    Route::get('/projects/{project}/expenses', [ExpenseController::class, 'index'])->name('projects.expenses.index');
    Route::post('/projects/{project}/expenses', [ExpenseController::class, 'store'])->name('projects.expenses.store');
    Route::patch('/expenses/{expense}/review', [ExpenseController::class, 'review'])->name('expenses.review');

    // Post-project client & freelancer reviews (R14)
    Route::get('/projects/{project}/reviews', [ReviewController::class, 'display'])->name('projects.reviews.display');
    Route::get('/projects/{project}/reviews/create', [ReviewController::class, 'create'])->name('projects.reviews.create');
    Route::post('/projects/{project}/reviews', [ReviewController::class, 'store'])->name('projects.reviews.store');

    // Dispute resolution & arbitration workflow (R15 / F15)
    Route::get('/projects/{project}/disputes', [DisputeController::class, 'index'])->name('projects.disputes.index');
    Route::post('/projects/{project}/disputes', [DisputeController::class, 'store'])->name('projects.disputes.store');
    Route::get('/projects/{project}/disputes/{dispute}', [DisputeController::class, 'show'])->name('projects.disputes.show');
    Route::post('/projects/{project}/disputes/{dispute}/evidence', [DisputeController::class, 'storeEvidence'])->name('projects.disputes.evidence.store');
    Route::get('/projects/{project}/disputes/{dispute}/arbitration', [DisputeController::class, 'arbitration'])->name('projects.disputes.arbitration');
    Route::post('/projects/{project}/disputes/{dispute}/reviewer', [DisputeController::class, 'assignReviewer'])->name('projects.disputes.reviewer.assign');
    Route::post('/projects/{project}/disputes/{dispute}/resolve', [DisputeController::class, 'resolve'])->name('projects.disputes.resolve');
    Route::get('/projects/{project}/disputes/{dispute}/evidence/{evidence}/file', [DisputeController::class, 'downloadEvidence'])
        ->name('projects.disputes.evidence.file');
});



// F6: Proposals and negotiation (Member 2)
Route::middleware('auth')->group(function () {
    Route::get('projects/{project}/proposals', [\App\Http\Controllers\ProposalController::class, 'index'])->name('projects.proposals.index');
    Route::get('projects/{project}/proposals/create', [\App\Http\Controllers\ProposalController::class, 'create'])->name('projects.proposals.create');
    Route::post('projects/{project}/proposals', [\App\Http\Controllers\ProposalController::class, 'store'])->name('projects.proposals.store');

    Route::get('proposals/{proposal}', [\App\Http\Controllers\ProposalController::class, 'show'])->name('proposals.show');
    Route::get('proposals/{proposal}/edit', [\App\Http\Controllers\ProposalController::class, 'edit'])->name('proposals.edit');
    Route::put('proposals/{proposal}', [\App\Http\Controllers\ProposalController::class, 'update'])->name('proposals.update');
    Route::post('proposals/{proposal}/counter', [\App\Http\Controllers\ProposalController::class, 'counter'])->name('proposals.counter');
    Route::patch('proposals/{proposal}/status', [\App\Http\Controllers\ProposalController::class, 'transition'])->name('proposals.transition');
});



// F8: Task assignment and progress tracking (Member 2)
Route::middleware('auth')->group(function () {
    Route::get('milestones/{milestone}/tasks', [\App\Http\Controllers\TaskController::class, 'index'])->name('milestones.tasks.index');
    Route::get('milestones/{milestone}/tasks/create', [\App\Http\Controllers\TaskController::class, 'create'])->name('milestones.tasks.create');
    Route::post('milestones/{milestone}/tasks', [\App\Http\Controllers\TaskController::class, 'store'])->name('milestones.tasks.store');

    Route::get('tasks/{task}/edit', [\App\Http\Controllers\TaskController::class, 'edit'])->name('tasks.edit');
    Route::put('tasks/{task}', [\App\Http\Controllers\TaskController::class, 'update'])->name('tasks.update');
    Route::delete('tasks/{task}', [\App\Http\Controllers\TaskController::class, 'destroy'])->name('tasks.destroy');
});

require __DIR__.'/auth.php';


// F9: Deliverable submission and revision (Member 2)
Route::middleware('auth')->group(function () {
    Route::get('milestones/{milestone}/deliverables', [\App\Http\Controllers\DeliverableController::class, 'index'])->name('milestones.deliverables.index');
    Route::get('milestones/{milestone}/deliverables/create', [\App\Http\Controllers\DeliverableController::class, 'create'])->name('milestones.deliverables.create');
    Route::post('milestones/{milestone}/deliverables', [\App\Http\Controllers\DeliverableController::class, 'store'])->name('milestones.deliverables.store');

    Route::get('deliverables/{deliverable}', [\App\Http\Controllers\DeliverableController::class, 'show'])->name('deliverables.show');
    Route::post('deliverables/{deliverable}/versions', [\App\Http\Controllers\DeliverableController::class, 'resubmit'])->name('deliverables.resubmit');
    Route::post('deliverables/{deliverable}/review', [\App\Http\Controllers\DeliverableController::class, 'review'])->name('deliverables.review');

    Route::get('versions/{version}/download', [\App\Http\Controllers\DeliverableController::class, 'download'])->name('versions.download');
});


// F10: Project discussion and file sharing (Member 2), discussions part
Route::middleware('auth')->group(function () {
    Route::get('projects/{project}/discussions', [\App\Http\Controllers\DiscussionController::class, 'index'])->name('projects.discussions.index');
    Route::post('projects/{project}/discussions', [\App\Http\Controllers\DiscussionController::class, 'store'])->name('projects.discussions.store');

    Route::get('discussions/{discussion}', [\App\Http\Controllers\DiscussionController::class, 'show'])->name('discussions.show');
    Route::put('discussions/{discussion}', [\App\Http\Controllers\DiscussionController::class, 'update'])->name('discussions.update');
    Route::delete('discussions/{discussion}', [\App\Http\Controllers\DiscussionController::class, 'destroy'])->name('discussions.destroy');

    Route::post('discussions/{discussion}/comments', [\App\Http\Controllers\DiscussionController::class, 'comment'])->name('discussions.comments.store');
    Route::put('comments/{comment}', [\App\Http\Controllers\DiscussionController::class, 'updateComment'])->name('comments.update');
    Route::delete('comments/{comment}', [\App\Http\Controllers\DiscussionController::class, 'destroyComment'])->name('comments.destroy');
});


// F10: Project discussion and file sharing (Member 2), files part
Route::middleware('auth')->group(function () {
    Route::get('projects/{project}/files', [\App\Http\Controllers\ProjectFileController::class, 'index'])->name('projects.files.index');
    Route::post('projects/{project}/files', [\App\Http\Controllers\ProjectFileController::class, 'store'])->name('projects.files.store');
    Route::get('files/{file}/download', [\App\Http\Controllers\ProjectFileController::class, 'download'])->name('files.download');
    Route::delete('files/{file}', [\App\Http\Controllers\ProjectFileController::class, 'destroy'])->name('files.destroy');
});