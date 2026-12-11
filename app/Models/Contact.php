<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A person. Holds personal data (DPDP Act), so visibility is tighter than for
 * clients: engineers see contacts they own or that sit on projects they see.
 */
class Contact extends Model
{
    protected $fillable = ['client_id', 'name', 'designation', 'phone', 'email', 'source', 'purpose', 'collected_on'];

    protected function casts(): array
    {
        return ['collected_on' => 'date', 'consent_withdrawn_at' => 'datetime', 'erased_at' => 'datetime', 'whatsapp_consent_at' => 'datetime'];
    }

    public function scopeVisibleTo(Builder $q, User $user): Builder
    {
        $scope = $user->scope();
        if ($scope === 'all') {
            return $q;
        }

        return $q->where(function (Builder $w) use ($user, $scope) {
            $w->where($this->qualifyColumn('owner_id'), $user->id)
                ->orWhereIn($this->qualifyColumn('id'), Project::visibleTo($user)->whereNotNull('contact_id')->select('contact_id'));
            if ($scope === 'branch' && $user->branch_id) {
                $w->orWhere($this->qualifyColumn('branch_id'), $user->branch_id);
            }
        });
    }

    public function isEditableBy(User $user): bool
    {
        // Contacts follow the clients.edit permission, like Client::isEditableBy (F-6).
        if ($this->erased_at || ! $user->hasPerm('clients.edit')) {
            return false;
        }

        return match ($user->scope()) {
            'all' => true,
            'branch' => $this->owner_id === $user->id || ($user->branch_id && $this->branch_id === $user->branch_id),
            default => $this->owner_id === $user->id,
        };
    }

    public function canBeContacted(): bool
    {
        return ! $this->consent_withdrawn_at && ! $this->erased_at;
    }

    public function whatsappNumber(): ?string
    {
        $d = preg_replace('/\D/', '', (string) $this->phone);

        return $d ? (strlen($d) === 10 ? '91'.$d : $d) : null;
    }

    /**
     * Click-to-chat links with a prefilled message, one per template (J10-J12).
     * Empty unless the contact can be contacted and their WhatsApp consent is recorded.
     *
     * @return array<string, array{label: string, url: string}>
     */
    public function whatsappTemplates(User $me, ?Project $project = null): array
    {
        $num = $this->whatsappNumber();
        if (! $num || ! $this->canBeContacted() || ! $this->whatsapp_consent_at) {
            return [];
        }
        $vars = ['{name}' => $this->name, '{project}' => $project?->name ?? 'your project', '{me}' => $me->name, '{company}' => config('crm.company_name')];
        $out = [];
        foreach (config('crm.whatsapp_templates') as $k => $t) {
            $out[$k] = ['label' => $t['label'], 'url' => 'https://wa.me/'.$num.'?text='.rawurlencode(strtr($t['text'], $vars))];
        }

        return $out;
    }

    public function displayPhone(): ?string
    {
        $d = preg_replace('/\D/', '', (string) $this->phone);
        if (strlen($d) === 12 && str_starts_with($d, '91')) {
            $d = substr($d, 2);
        }

        return strlen($d) === 10 ? '+91 '.substr($d, 0, 5).' '.substr($d, 5) : $this->phone;
    }

    public function client(): BelongsTo { return $this->belongsTo(Client::class); }
    public function owner(): BelongsTo { return $this->belongsTo(User::class, 'owner_id'); }
    public function projects(): HasMany { return $this->hasMany(Project::class); }
    public function activities(): HasMany { return $this->hasMany(Activity::class)->latest(); }
}
