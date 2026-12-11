<?php

namespace App\Models;

use App\Models\Concerns\OwnedRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Annual maintenance contract. ASSUMPTION (K-questions): comprehensive / non-comprehensive, visits per year. */
class AmcContract extends Model
{
    use OwnedRecord;

    protected $fillable = ['client_id', 'project_id', 'contract_no', 'site', 'equipment', 'kind', 'start_on', 'end_on', 'value', 'visits_per_year', 'notes'];

    public const KINDS = ['comprehensive' => 'Comprehensive (parts included)', 'non_comprehensive' => 'Non-comprehensive (labour only)'];
    public const STATUS = ['active' => 'Active', 'expired' => 'Expired', 'renewed' => 'Renewed', 'cancelled' => 'Cancelled'];

    protected function casts(): array
    {
        return ['start_on' => 'date', 'end_on' => 'date', 'value' => 'integer', 'visits_per_year' => 'integer'];
    }

    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function tickets(): HasMany { return $this->hasMany(ServiceTicket::class)->latest(); }
    public function renewedFrom(): BelongsTo { return $this->belongsTo(self::class, 'renewed_from_id'); }

    public function daysLeft(): int
    {
        return (int) today()->diffInDays($this->end_on, false);
    }

    /** Preventive visits due so far in this contract, pro rata, vs done. */
    public function visitProgress(): array
    {
        $total = max(1, (int) $this->start_on->diffInDays($this->end_on));
        $elapsed = min($total, max(0, (int) $this->start_on->diffInDays(today(), false)));
        $due = (int) floor($this->visits_per_year * ($total / 365) * ($elapsed / $total));
        $done = $this->tickets()->where('kind', 'pm_visit')->whereIn('status', ['resolved', 'closed'])->count();

        return ['due' => $due, 'done' => $done, 'planned' => (int) round($this->visits_per_year * $total / 365)];
    }

    public function label(): string
    {
        return ($this->contract_no ?: 'AMC #'.$this->id).' · '.$this->site;
    }
}
