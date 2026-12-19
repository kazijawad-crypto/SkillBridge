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

        [$completed, $deliveryRate] = $this->deliveryStats($user, $ids, $from, $through);
        [$totals, $includesLegacyPayments] = $this->paymentTotals($user, $ids, $from, $through);

        $reviews = Review::whereIn('project_id', clone $ids)->where('reviewee_id', $user->id);
        $this->dateRange($reviews, 'reviewed_at', $from, $through);
        $rating = $reviews->avg('rating');

        $rows = [
            ['Completed projects', $completed],
            ['On-time delivery', $deliveryRate],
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

        return compact('rows', 'includesLegacyPayments');
    }

    private function dateRange(Builder $query, string $column, ?Carbon $from, ?Carbon $through): void
    {
        $query->when($from, fn (Builder $query) => $query->where($column, '>=', $from))
            ->when($through, fn (Builder $query) => $query->where($column, '<=', $through));
    }

    private function deliveryStats(User $user, Builder $ids, ?Carbon $from, ?Carbon $through): array
    {
        $projects = $this->projects($user, includeApplications: false)
            ->whereIn('id', clone $ids)->with('completion')
            ->where(fn (Builder $query) => $query->where('status', 'completed')
                ->orWhereHas('completion', fn (Builder $completion) => $completion->where('completion_status', 'completed')))
            ->get();

        $completed = 0;
        $dated = 0;
        $onTime = 0;
        foreach ($projects as $project) {
            $date = $project->completion?->completed_at ?? $project->updated_at;
            if (! $date || ($from && $date->lt($from)) || ($through && $date->gt($through))) {
                continue;
            }
            $completed++;
            if (! $project->deadline) {
                continue;
            }
            $dated++;
            if ($date->lte($project->deadline->copy()->endOfDay())) {
                $onTime++;
            }
        }

        $rate = $dated === 0 ? 'No dated deliveries' : round(100 * $onTime / $dated, 1).'%';

        return [$completed, $rate];
    }

    private function paymentTotals(User $user, Builder $ids, ?Carbon $from, ?Carbon $through): array
    {
        $payments = MilestonePayment::where('status', 'released')
            ->whereHas('escrowLedger', fn (Builder $ledger) => $ledger->whereIn('project_id', clone $ids)
                ->where($user->isClient() ? 'payer_id' : 'payee_id', $user->id));
        $this->dateRange($payments, 'released_at', $from, $through);

        // A released milestone already contributes to escrow earnings.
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

        return [$totals, $entries->contains('is_legacy_balance', 1)];
    }
}
