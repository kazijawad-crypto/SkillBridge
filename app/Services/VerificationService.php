<?php

namespace App\Services;

use App\Models\PortfolioItem;
use App\Models\User;
use App\Models\VerificationRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

class VerificationService
{
    public function submit(User $user, array $data): VerificationRequest
    {
        abort_unless($user->isFreelancer(), 403);
        $storedPaths = [];
        try {
            return DB::transaction(function () use ($user, $data, &$storedPaths) {
                User::whereKey($user->id)->lockForUpdate()->firstOrFail();
                $request = $user->verificationRequests()->where('kind', $data['kind'])->lockForUpdate()->first();
                if ($request && ! in_array($request->status, ['rejected', 'more_information', 'reverification_required'], true)) {
                    throw ValidationException::withMessages(['kind' => 'This request is already pending or approved.']);
                }
                if ((int) $data['submission'] !== ($request?->submission ?? 0)) {
                    throw ValidationException::withMessages(['submission' => 'This request has changed. Reload before submitting.']);
                }
                $documents = $data['documents'] ?? [];
                if (array_sum(array_map(fn ($file) => $file->getSize(), $documents)) > 7 * 1024 * 1024) {
                    throw ValidationException::withMessages(['documents' => 'Keep the combined document size below 7 MB.']);
                }
                $portfolioIds = $data['portfolio_item_ids'] ?? [];
                $hasOldEvidence = $request?->evidence()->exists() ?? false;
                $hasNewEvidence = count($documents) > 0 || ($data['kind'] !== 'identity' && count($portfolioIds) > 0);
                if (! $hasOldEvidence && ! $hasNewEvidence) {
                    throw ValidationException::withMessages(['documents' => 'Provide supporting evidence. Identity requests require an ID document.']);
                }
                $request ??= $user->verificationRequests()->make(['kind' => $data['kind']]);
                $request->fill(['status' => 'pending', 'notes' => $data['notes'], 'submission' => ($request->submission ?? 0) + 1, 'submitted_at' => now()])->save();
                $this->storeDocuments($request, $documents, $storedPaths);
                $this->snapshotPortfolio($user, $request, $portfolioIds, $storedPaths);

                return $request;
            });
        } catch (Throwable $exception) {
            Storage::disk('verification')->delete($storedPaths);
            throw $exception;
        }
    }

    public function review(User $reviewer, VerificationRequest $request, array $data): void
    {
        Gate::forUser($reviewer)->authorize('review', $request);
        DB::transaction(function () use ($reviewer, $request, $data) {
            User::whereKey($request->user_id)->lockForUpdate()->firstOrFail();
            $request = VerificationRequest::whereKey($request->id)->lockForUpdate()->firstOrFail();
            if ($request->status !== 'pending' || $request->submission !== (int) $data['submission']) {
                throw ValidationException::withMessages(['decision' => 'This submission has already changed or been reviewed. Reload the request.']);
            }
            $decision = $request->decisions()->create([
                'reviewer_id' => $reviewer->id, 'submission' => $request->submission,
                'decision' => $data['decision'], 'reason' => $data['reason'], 'submission_notes' => $request->notes,
            ]);
            $request->update(['status' => $data['decision']]);
            app(NotificationService::class)->send(
                $request->user, 'verification',
                VerificationRequest::KINDS[$request->kind].' verification: '.VerificationRequest::STATUSES[$data['decision']],
                route('verification.show', $request, absolute: false), 'verification-decision:'.$decision->id
            );
        });
    }

    public function requireNewIdentityReview(User $user): void
    {
        $request = $user->verificationRequests()->where('kind', 'identity')
            ->whereIn('status', ['pending', 'approved'])->lockForUpdate()->first();
        $request?->update(['status' => 'reverification_required']);
    }

    private function storeDocuments(VerificationRequest $request, array $documents, array &$storedPaths): void
    {
        foreach ($documents as $document) {
            $path = $document->store('verification/'.$request->user_id, 'verification');
            if ($path === false) {
                throw new \RuntimeException('The evidence could not be stored. Please try again.');
            }
            $storedPaths[] = $path;
            $request->evidence()->create([
                'submission' => $request->submission, 'kind' => 'document',
                'label' => Str::limit(basename(str_replace('\\', '/', $document->getClientOriginalName())), 200, ''), 'file_path' => $path,
            ]);
        }
    }

    private function snapshotPortfolio(User $user, VerificationRequest $request, array $portfolioIds, array &$storedPaths): void
    {
        foreach ($portfolioIds as $portfolioId) {
            $item = PortfolioItem::whereHas('freelancerProfile', fn ($query) => $query->where('user_id', $user->id))->lockForUpdate()->find($portfolioId);
            if (! $item) {
                throw ValidationException::withMessages(['portfolio_item_ids' => 'Choose only portfolio items you own.']);
            }
            $path = null;
            if ($item->file_path) {
                $path = 'verification/'.$user->id.'/'.Str::uuid().'.'.pathinfo($item->file_path, PATHINFO_EXTENSION);
                $contents = Storage::disk('public')->get($item->file_path);
                if ($contents === null || ! Storage::disk('verification')->put($path, $contents)) {
                    throw ValidationException::withMessages(['portfolio_item_ids' => 'A portfolio attachment is unavailable. Replace it before submitting.']);
                }
                $storedPaths[] = $path;
            }
            $request->evidence()->create([
                'submission' => $request->submission, 'kind' => 'portfolio', 'label' => $item->title,
                'portfolio_item_id' => $item->id, 'file_path' => $path,
                'snapshot' => $item->only(['title', 'type', 'description', 'url']),
            ]);
        }
    }
}
