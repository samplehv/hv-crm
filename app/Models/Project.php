<?php

namespace App\Models;

use App\Support\StageGate;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Project extends Model
{
    // owner_id, branch_id, stage and closed_at are set explicitly by controllers
    // after authorization, never mass-assigned from a request.
    protected $fillable = [
        'name', 'pipeline', 'client_id', 'contact_id', 'consultant_id', 'source', 'requirement_type', 'value',
        'expected_close', 'tender_portal', 'tender_ref', 'go_decision', 'prebid_date', 'bid_due', 'survey_date',
        'survey_engineer_id', 'bid_submitted_on', 'technical_result', 'clarifications', 'l1_position', 'final_value',
        'loa_number', 'loa_date', 'po_number', 'handover_done', 'lost_reason', 'winning_competitor_id', 'l1_rate', 'forecast_override',
    ];

    protected function casts(): array
    {
        return [
            'expected_close' => 'date', 'prebid_date' => 'date', 'bid_due' => 'date', 'survey_date' => 'date',
            'bid_submitted_on' => 'date', 'loa_date' => 'date', 'closed_at' => 'datetime', 'last_activity_at' => 'datetime',
            'go_decision' => 'boolean', 'handover_done' => 'boolean', 'boq_attached' => 'boolean',
            'value' => 'integer', 'final_value' => 'integer', 'l1_rate' => 'integer',
        ];
    }

    /** Only the projects this user may see. Every project query in the app goes through this. */
    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        $scope = $user->scope();
        if ($scope === 'all') {
            return $q;
        }
        $shared = ProjectShare::select('project_id')->where('user_id', $user->id);

        // Columns are qualified so the scope is safe inside joins.
        return $q->where(function (Builder $w) use ($user, $scope, $shared) {
            $w->where($this->qualifyColumn('owner_id'), $user->id)->orWhereIn($this->qualifyColumn('id'), $shared);
            if ($scope === 'branch' && $user->branch_id) {
                $w->orWhere($this->qualifyColumn('branch_id'), $user->branch_id);
            }
        });
    }

    public function isVisibleTo(User $user): bool
    {
        return static::visibleTo($user)->whereKey($this->id)->exists();
    }

    public function isEditableBy(User $user): bool
    {
        if (! $user->is_active) {
            return false;
        }
        $scope = $user->scope();
        if ($scope === 'all') {
            return true;
        }
        if ($this->owner_id === $user->id) {
            return true;
        }
        if ($scope === 'branch' && $user->branch_id && $this->branch_id === $user->branch_id) {
            return true;
        }

        return $this->shares()->where('user_id', $user->id)->where('can_edit', true)->exists();
    }

    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function consultant(): BelongsTo { return $this->belongsTo(Client::class, 'consultant_id'); }
    public function winningCompetitor(): BelongsTo { return $this->belongsTo(Client::class, 'winning_competitor_id'); }
    public function contact(): BelongsTo { return $this->belongsTo(Contact::class); }
    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function surveyEngineer(): BelongsTo { return $this->belongsTo(User::class, 'survey_engineer_id'); }
    public function branch(): BelongsTo { return $this->belongsTo(Branch::class); }
    public function activities(): HasMany { return $this->hasMany(Activity::class)->latest(); }
    public function tasks(): HasMany { return $this->hasMany(Task::class); }
    public function quotes(): HasMany { return $this->hasMany(Quote::class)->orderByDesc('revision'); }
    public function guarantees(): HasMany { return $this->hasMany(Guarantee::class); }
    public function documents(): HasMany { return $this->hasMany(Document::class)->latest('id'); }
    public function shares(): HasMany { return $this->hasMany(ProjectShare::class); }
    public function changes(): HasMany { return $this->hasMany(ProjectChange::class); }

    public function stages(): array
    {
        return config("crm.pipelines.{$this->pipeline}.stages", []);
    }

    public function stageLabel(): string
    {
        if ($this->stage === 'lost') {
            return 'Lost';
        }

        return $this->stages()[$this->stage]['label'] ?? $this->stage;
    }

    public function stageNumber(): int
    {
        $i = array_search($this->stage, array_keys($this->stages()), true);

        return $i === false ? 0 : $i + 1;
    }

    public function probability(): int
    {
        return $this->stage === 'lost' ? 0 : ($this->stages()[$this->stage]['p'] ?? 0);
    }

    public function forecast(): string
    {
        if ($this->stage === 'won') {
            return 'Closed';
        }
        if ($this->stage === 'lost') {
            return 'Omitted';
        }
        if ($this->forecast_override) {
            return $this->forecast_override;
        }
        $p = $this->probability();

        return $p >= 80 ? 'Commit' : ($p >= 50 ? 'Best Case' : 'Pipeline');
    }

    public function isOpen(): bool
    {
        return ! in_array($this->stage, ['won', 'lost'], true);
    }

    public function isStale(): bool
    {
        $last = $this->last_activity_at ?? $this->created_at;

        return $this->isOpen() && $last && $last->lt(now()->subDays(config('crm.stale_days')));
    }

    public function nextStage(): ?string
    {
        $keys = array_keys($this->stages());
        $i = array_search($this->stage, $keys, true);

        return ($i === false || ! isset($keys[$i + 1])) ? null : $keys[$i + 1];
    }

    public function missingFor(string $stage): array
    {
        return StageGate::missing($this, $stage);
    }

    public function displayValue(): ?int
    {
        return $this->final_value ?: $this->value;
    }
}
