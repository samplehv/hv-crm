<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quote extends Model
{
    protected $fillable = ['discount_pct', 'valid_days', 'notes'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'decided_at' => 'datetime', 'discount_pct' => 'float'];
    }

    public const STATUS = ['draft' => 'Draft', 'pending' => 'Waiting for approval', 'approved' => 'Approved', 'rejected' => 'Rejected', 'sent' => 'Sent to client'];

    public function project(): BelongsTo { return $this->belongsTo(Project::class); }
    public function items(): HasMany { return $this->hasMany(QuoteItem::class)->orderBy('position')->orderBy('id'); }
    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function decider(): BelongsTo { return $this->belongsTo(User::class, 'decided_by'); }

    public function label(): string
    {
        return 'R'.$this->revision;
    }

    public function isEditable(): bool
    {
        return in_array($this->status, ['draft', 'rejected'], true);
    }

    /** @return array{gross:int,discount:int,taxable:int,gst:int,total:int,cost:int,margin_pct:?float} */
    public function totals(): array
    {
        $gross = 0; $gst = 0; $cost = 0;
        $factor = 1 - ($this->discount_pct / 100);
        foreach ($this->items as $i) {
            $line = (int) round($i->qty * $i->rate);
            $gross += $line;
            $gst += (int) round($line * $factor * $i->gst_pct / 100);
            $cost += (int) round($i->qty * $i->cost);
        }
        $discount = (int) round($gross * $this->discount_pct / 100);
        $taxable = $gross - $discount;
        $margin = ($taxable > 0 && $cost > 0) ? round(($taxable - $cost) / $taxable * 100, 1) : null;

        return ['gross' => $gross, 'discount' => $discount, 'taxable' => $taxable, 'gst' => $gst, 'total' => $taxable + $gst, 'cost' => $cost, 'margin_pct' => $margin];
    }

    /** Reasons this quote needs director/admin approval (empty = none needed). */
    public function approvalReasons(): array
    {
        $r = [];
        $rules = config('crm.approval');
        $t = $this->totals();
        if ($this->discount_pct > $rules['max_discount_pct']) {
            $r[] = 'Discount '.rtrim(rtrim(number_format($this->discount_pct, 2), '0'), '.').'% is over '.$rules['max_discount_pct'].'%';
        }
        if ($t['total'] > $rules['max_total']) {
            $r[] = 'Total is over ₹50 lakh';
        }
        if ($t['margin_pct'] !== null && $t['margin_pct'] < $rules['min_margin_pct']) {
            $r[] = 'Margin '.$t['margin_pct'].'% is below '.$rules['min_margin_pct'].'%';
        }

        return $r;
    }
}
