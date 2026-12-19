<?php

namespace App\Services;

use App\Models\InvoicePaymentEntry;
use App\Models\MilestonePayment;
use App\Models\Project;
use App\Models\Proposal;
use App\Models\Review;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class AnalyticsService
{
    public function projects(User $user, bool $includeApplications = true): Builder
    {
        if ($user->isClient()) {
            return Project::where('client_id', $user->id);
        }

        return Project::where(function (Builder $query) use ($user, $includeApplications) {
            $query->where('freelancer_id', $user->id)
                ->orWhereHas('team.members', fn (Builder $members) => $members->where('user_id', $user->id)->where('status', 'accepted'));
            if ($includeApplications) {
                $query->orWhereHas('proposals', fn (Builder $proposals) => $proposals->where('freelancer_id', $user->id))
                    ->orWhereHas('reviews', fn (Builder $reviews) => $reviews->where('reviewee_id', $user->id))
                    ->orWhereHas('account', fn (Builder $accounts) => $accounts->where('freelancer_id', $user->id))
                    ->orWhereHas('escrowLedgers', fn (Builder $ledgers) => $ledgers->where('payee_id', $user->id));
            }
        });
    }

    public function report(User $user, array $filters): array
    {
        $projectId = $filters['project_id'] ?? null;
        $from = isset($filters['from']) ? Carbon::parse($filters['from'])->startOfDay() : null;
        $through = isset($filters['through']) ? Carbon::parse($filters['through'])->endOfDay() : null;
        $ids = $this->projects($user)->when($projectId, fn (Builder $query) => $query->whereKey($projectId))->select('id');

        $completed = $this->projects($user, includeApplications: false)
            ->whereIn('id', clone $ids)->with('completion')
            ->where(fn (Builder $query) => $query->where('status', 'completed')
                ->orWhereHas('completion', fn (Builder $completion) => $completion->where('completion_status', 'completed')))
            ->get()->map(function (Project $project) {
                $completedAt = $project->completion?->completed_at ?? $project->updated_at;

                return [$project, $completedAt];
            })->filter(fn (array $row) => $row[1] && (! $from || $row[1]->gte($from)) && (! $through || $row[1]->lte($through)));

        $datedDeliveries = $completed->filter(fn (array $row) => $row[0]->deadline !== null);
        $onTime = $datedDeliveries->filter(fn (array $row) => $row[1]->lte($row[0]->deadline->copy()->endOfDay()))->count();

        $payments = MilestonePayment::where('status', 'released')
            ->whereHas('escrowLedger', fn (Builder $ledger) => $ledger->whereIn('project_id', clone $ids)
                ->where($user->isClient() ? 'payer_id' : 'payee_id', $user->id))
            ->with('escrowLedger');
        $this->dateRange($payments, 'released_at', $from, $through);

        $invoicePayments = InvoicePaymentEntry::whereHas('invoice', function (Builder $invoice) use ($ids, $user) {
            $invoice->whereIn('project_id', clone $ids)->where('status', '!=', 'void')
                ->whereHas('account', fn (Builder $accounts) => $accounts->where($user->isClient() ? 'client_id' : 'freelancer_id', $user->id))
                ->whereDoesntHave('milestone.milestonePayments', fn (Builder $payment) => $payment->where('status', 'released'));
        })->with('invoice.account');
        $this->dateRange($invoicePayments, 'recorded_at', $from, $through);
        $entries = $invoicePayments->get();
        $totals = $entries->groupBy(fn (InvoicePaymentEntry $entry) => $entry->invoice->account->currency)
            ->map(fn ($group) => $group->sum('amount'));
        $escrowTotal = $payments->sum('amount');
        if ($escrowTotal > 0) {
            $totals->put('USD', $totals->get('USD', 0) + $escrowTotal);
        }

        $reviews = Review::whereIn('project_id', clone $ids)->where('reviewee_id', $user->id);
        $this->dateRange($reviews, 'reviewed_at', $from, $through);
        $rating = $reviews->avg('rating');

        $rows = [
            ['Completed projects', $completed->count()],
            ['On-time delivery', $datedDeliveries->isEmpty() ? 'No dated deliveries' : round(100 * $onTime / $datedDeliveries->count(), 1).'%'],
            ['Average rating received', $rating === null ? 'No ratings' : number_format((float) $rating, 2).' / 5'],
        ];
        $moneyLabel = $user->isClient() ? 'Total spending' : 'Earnings';
        foreach ($totals->isEmpty() ? collect(['USD' => 0]) : $totals->sortKeys() as $currency => $amount) {
            $rows[] = [$moneyLabel, $currency.' '.number_format($amount, 2, '.', '')];
        }

        if ($user->isFreelancer()) {
            $proposals = Proposal::whereIn('project_id', clone $ids)->where('freelancer_id', $user->id);
            $this->dateRange($proposals, 'created_at', $from, $through);
            $submitted = (clone $proposals)->count();
            $accepted = $proposals->where('status', 'accepted')->count();
            $rows[] = ['Proposal conversion', $submitted === 0 ? 'No proposals' : round(100 * $accepted / $submitted, 1).'%'];
        }

        return ['rows' => $rows, 'includesLegacyPayments' => $entries->contains('is_legacy_balance', 1)];
    }

    private function dateRange(Builder $query, string $column, ?Carbon $from, ?Carbon $through): void
    {
        $query->when($from, fn (Builder $query) => $query->where($column, '>=', $from))
            ->when($through, fn (Builder $query) => $query->where($column, '<=', $through));
    }
}
