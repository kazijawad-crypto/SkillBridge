<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Project extends Model
{
    protected $fillable = [
        'client_id', 'freelancer_id', 'title', 'description', 'budget', 'deadline', 'status',
        'category', 'experience_level', 'work_arrangement',
    ];

    /** Treat deadline as a date object, so views can call ->format(). */
    protected function casts(): array
    {
        return [
            'deadline' => 'date',
            'budget' => 'decimal:2',
        ];
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(User::class, 'client_id');
    }

    public function freelancer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'freelancer_id');
    }

    public function milestones(): HasMany
    {
        return $this->hasMany(Milestone::class);
    }

    public function proposals()
    {
        return $this->hasMany(Proposal::class);
    }

    public function escrowLedgers(): HasMany
    {
        return $this->hasMany(EscrowLedger::class);
    }

    public function team(): HasOne
    {
        return $this->hasOne(Team::class);
    }

    public function risk(): HasOne
    {
        return $this->hasOne(ProjectRisk::class);
    }

    public function completion(): HasOne
    {
        return $this->hasOne(ProjectCompletion::class);
    }

    public function account(): HasOne
    {
        return $this->hasOne(ProjectAccount::class);
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function blockers(): HasMany
    {
        return $this->hasMany(Blocker::class);
    }

    public function hasTeamRole(User $user, ?string $role = null): bool
    {
        return $this->team?->members()->where('user_id', $user->id)->where('status', 'accepted')
            ->when($role, fn (Builder $members) => $members->where('role', $role))->exists() ?? false;
    }

    public function isActiveForCoordination(): bool
    {
        return in_array($this->status, ['open', 'in_progress'], true)
            && $this->completion?->completion_status !== ProjectCompletion::STATUS_COMPLETED;
    }

    public function canMarkComplete(): bool
    {
        return $this->isActiveForCoordination()
            && ($this->freelancer_id !== null || $this->team?->members()->where('status', 'accepted')->exists())
            && ! $this->milestones()->where('status', '!=', 'completed')->exists();
    }

    /** Skills required for this project (pivot: project_skills). */
    public function skills(): BelongsToMany
    {
        return $this->belongsToMany(Skill::class, 'project_skills')
            ->withPivot('min_proficiency');
    }

    // ── Scopes ────────────────────────────────────────────────────────────────

    /** Only projects with status = 'open'. */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', 'open');
    }

    public function discussions()
    {
        return $this->hasMany(Discussion::class);
    }

    public function files()
    {
        return $this->hasMany(ProjectFile::class);
    }
}
