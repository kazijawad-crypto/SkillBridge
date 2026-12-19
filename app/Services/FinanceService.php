<?php

namespace App\Services;

use App\Models\ExpenseItem;
use App\Models\Invoice;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\ProjectAccount;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class FinanceService
{
    public function getOrCreateAccount(Project $project): ProjectAccount
    {
        $budgetTotal = (float) ($project->budget ?? $project->budget_total ?? 0);
        $clientId = $project->client_id ?? $project->user_id;
        $freelancerId = $project->freelancer_id ?? null;

        return ProjectAccount::firstOrCreate(
            ['project_id' => $project->id],
            [
                'client_id' => $clientId,
                'freelancer_id' => $freelancerId,
                'currency' => $project->currency ?? 'USD',
                'budget_total' => round($budgetTotal, 2),
                'total_invoiced' => 0,
                'total_paid' => 0,
                'approved_expenses_total' => 0,
                'outstanding_balance' => 0,
            ]
        );
    }

    public function generateInvoice(
        Project $project,
        User $issuer,
        float $subtotal,
        float $taxAmount = 0.0,
        ?string $dueDate = null,
        ?string $notes = null,
        ?Milestone $milestone = null,
        string $status = Invoice::STATUS_ISSUED
    ): Invoice {
        if ($subtotal <= 0) {
            throw ValidationException::withMessages([
                'subtotal' => 'Invoice subtotal must be greater than zero.',
            ]);
        }

        if ($taxAmount < 0) {
            throw ValidationException::withMessages([
                'tax_amount' => 'Tax amount cannot be negative.',
            ]);
        }

        return DB::transaction(function () use (
            $project,
            $issuer,
            $subtotal,
            $taxAmount,
            $dueDate,
            $notes,
            $milestone,
            $status
        ) {
            $account = $this->getOrCreateAccount($project);
            $totalAmount = round($subtotal + $taxAmount, 2);
            $issuedAt = $status === Invoice::STATUS_DRAFT ? null : now();

            $invoice = Invoice::create([
                'project_account_id' => $account->id,
                'project_id' => $project->id,
                'milestone_id' => $milestone?->id,
                'issued_by' => $issuer->id,
                'invoice_number' => $this->generateUniqueInvoiceNumber(),
                'subtotal' => round($subtotal, 2),
                'tax_amount' => round($taxAmount, 2),
                'total_amount' => $totalAmount,
                'amount_paid' => 0,
                'status' => $status,
                'issued_at' => $issuedAt,
                'due_date' => $dueDate,
                'notes' => $notes,
            ]);

            $this->recalculateAccount($account);

            return $invoice->fresh();
        });
    }

    public function recordPayment(Invoice $invoice, float $paymentAmount): Invoice
    {
        if ($paymentAmount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Payment amount must be greater than zero.',
            ]);
        }

        if ($invoice->status === Invoice::STATUS_VOID) {
            throw ValidationException::withMessages([
                'invoice' => 'Cannot record a payment against a void invoice.',
            ]);
        }

        return DB::transaction(function () use ($invoice, $paymentAmount) {
            $lockedInvoice = Invoice::whereKey($invoice->id)->lockForUpdate()->firstOrFail();

            $remaining = round((float) $lockedInvoice->total_amount - (float) $lockedInvoice->amount_paid, 2);
            if ($paymentAmount > $remaining + 0.0001) {
                throw ValidationException::withMessages([
                    'amount' => "Payment cannot exceed the remaining invoice balance ({$remaining}).",
                ]);
            }

            $newPaid = round((float) $lockedInvoice->amount_paid + $paymentAmount, 2);
            $newStatus = $newPaid >= (float) $lockedInvoice->total_amount - 0.0001
                ? Invoice::STATUS_PAID
                : Invoice::STATUS_PARTIALLY_PAID;

            $lockedInvoice->update([
                'amount_paid' => $newPaid,
                'status' => $newStatus,
                'issued_at' => $lockedInvoice->issued_at ?? now(),
            ]);

            $lockedInvoice->paymentEntries()->create(['amount' => $paymentAmount, 'recorded_at' => now()]);

            $account = $lockedInvoice->account ?? $this->getOrCreateAccount($lockedInvoice->project);
            $this->recalculateAccount($account);

            return $lockedInvoice->fresh();
        });
    }

    public function createExpense(
        Project $project,
        User $submitter,
        string $title,
        string $category,
        float $amount,
        ?string $receiptNote = null
    ): ExpenseItem {
        if ($amount <= 0) {
            throw ValidationException::withMessages([
                'amount' => 'Expense amount must be greater than zero.',
            ]);
        }

        return DB::transaction(function () use ($project, $submitter, $title, $category, $amount, $receiptNote) {
            $account = $this->getOrCreateAccount($project);

            $expense = ExpenseItem::create([
                'project_account_id' => $account->id,
                'project_id' => $project->id,
                'submitted_by' => $submitter->id,
                'reviewed_by' => null,
                'title' => $title,
                'category' => $category,
                'amount' => round($amount, 2),
                'status' => ExpenseItem::STATUS_PENDING,
                'receipt_note' => $receiptNote,
                'reviewed_at' => null,
            ]);

            $this->recalculateAccount($account);

            return $expense->fresh();
        });
    }

    public function reviewExpense(ExpenseItem $expense, User $reviewer, string $decision): ExpenseItem
    {
        if (! in_array($decision, [ExpenseItem::STATUS_APPROVED, ExpenseItem::STATUS_REJECTED], true)) {
            throw ValidationException::withMessages([
                'status' => 'Expense decision must be either approved or rejected.',
            ]);
        }

        return DB::transaction(function () use ($expense, $reviewer, $decision) {
            $lockedExpense = ExpenseItem::whereKey($expense->id)->lockForUpdate()->firstOrFail();

            $lockedExpense->update([
                'status' => $decision,
                'reviewed_by' => $reviewer->id,
                'reviewed_at' => now(),
            ]);

            $account = $lockedExpense->account ?? $this->getOrCreateAccount($lockedExpense->project);
            $this->recalculateAccount($account);

            return $lockedExpense->fresh();
        });
    }

    public function recalculateAccount(ProjectAccount $account): ProjectAccount
    {
        $project = $account->project;

        $totalInvoiced = (float) Invoice::where('project_account_id', $account->id)
            ->where('status', '!=', Invoice::STATUS_VOID)
            ->sum('total_amount');

        $totalPaid = (float) Invoice::where('project_account_id', $account->id)
            ->where('status', '!=', Invoice::STATUS_VOID)
            ->sum('amount_paid');

        $approvedExpensesTotal = (float) ExpenseItem::where('project_account_id', $account->id)
            ->where('status', ExpenseItem::STATUS_APPROVED)
            ->sum('amount');

        $outstandingBalance = round(max(0, ($totalInvoiced + $approvedExpensesTotal) - $totalPaid), 2);
        $budgetTotal = round((float) ($project?->budget ?? $project?->budget_total ?? $account->budget_total ?? 0), 2);

        $account->update([
            'client_id' => $project?->client_id ?? $account->client_id,
            'freelancer_id' => $project?->freelancer_id ?? $account->freelancer_id,
            'budget_total' => $budgetTotal,
            'total_invoiced' => round($totalInvoiced, 2),
            'total_paid' => round($totalPaid, 2),
            'approved_expenses_total' => round($approvedExpensesTotal, 2),
            'outstanding_balance' => $outstandingBalance,
        ]);

        return $account->fresh();
    }

    private function generateUniqueInvoiceNumber(): string
    {
        do {
            $number = 'INV-' . now()->format('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        } while (Invoice::where('invoice_number', $number)->exists());

        return $number;
    }
}