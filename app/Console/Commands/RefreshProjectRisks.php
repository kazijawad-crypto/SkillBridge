<?php

namespace App\Console\Commands;

use App\Models\Project;
use App\Services\NotificationService;
use App\Services\RiskScoringService;
use Illuminate\Console\Command;

class RefreshProjectRisks extends Command
{
    protected $signature = 'projects:refresh-risk';

    protected $description = 'Recalculate active project risk and notify clients and team leads of increases';

    public function handle(RiskScoringService $risk, NotificationService $notifications): int
    {
        Project::whereIn('status', ['open', 'in_progress'])->eachById(
            fn (Project $project) => $risk->refresh($project, $notifications)
        );

        return self::SUCCESS;
    }
}
