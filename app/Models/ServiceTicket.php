<?php

namespace App\Models;

use App\Models\Concerns\OwnedRecord;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A service complaint or a planned preventive-maintenance (PM) visit. */
class ServiceTicket extends Model
{
    use OwnedRecord;

    protected $fillable = ['client_id', 'amc_contract_id', 'contact_id', 'kind', 'title', 'description', 'priority'];

    public const KINDS = ['complaint' => 'Complaint', 'pm_visit' => 'PM visit'];
    public const STATUS = ['open' => 'Open', 'in_progress' => 'In progress', 'resolved' => 'Resolved', 'closed' => 'Closed'];
    public const PRIORITY = ['critical' => 'Critical', 'high' => 'High', 'normal' => 'Normal', 'low' => 'Low'];

    protected function casts(): array
    {
        return ['due_at' => 'datetime', 'resolved_at' => 'datetime'];
    }

    protected function assigneeColumns(): array
    {
        return ['assigned_to'];
    }

    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function contract(): BelongsTo { return $this->belongsTo(AmcContract::class, 'amc_contract_id'); }
    public function contact(): BelongsTo { return $this->belongsTo(Contact::class); }
    public function assignee(): BelongsTo { return $this->belongsTo(User::class, 'assigned_to'); }

    public function isOpen(): bool
    {
        return in_array($this->status, ['open', 'in_progress'], true);
    }

    public function isOverdue(): bool
    {
        return $this->isOpen() && $this->due_at && $this->due_at->isPast();
    }

    /** Response target from priority (config crm.service.sla_hours). */
    public static function dueFrom(string $priority, ?\Illuminate\Support\Carbon $from = null): \Illuminate\Support\Carbon
    {
        return ($from ?? now())->copy()->addHours((int) (config('crm.service.sla_hours')[$priority] ?? 48));
    }
}
