<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Quote extends Model
{
    protected $fillable = ['discount_pct', 'valid_days', 'notes', 'place_of_supply'];

    protected function casts(): array
    {
        return ['submitted_at' => 'datetime', 'decided_at' => 'datetime', 'emailed_at' => 'datetime', 'discount_pct' => 'float'];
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

    /** Intra-state supply (same state as HV) = CGST + SGST; otherwise IGST. */
    public function isInterState(): bool
    {
        return ($this->place_of_supply ?: config('crm.company.state')) !== config('crm.company.state');
    }

    /**
     * GST by rate for the tax invoice style summary.
     *
     * @return array<int, array{rate: float, taxable: int, tax: int}>
     */
    public function gstBreakup(): array
    {
        $factor = 1 - ($this->discount_pct / 100);
        $rows = [];
        foreach ($this->items as $i) {
            $key = (string) (float) $i->gst_pct;
            $taxable = (int) round($i->qty * $i->rate * $factor);
            $rows[$key] ??= ['rate' => (float) $i->gst_pct, 'taxable' => 0, 'tax' => 0];
            $rows[$key]['taxable'] += $taxable;
            $rows[$key]['tax'] += (int) round($taxable * $i->gst_pct / 100);
        }
        ksort($rows, SORT_NUMERIC);

        return array_values($rows);
    }

    public function reference(): string
    {
        return 'HV/'.$this->project_id.'/'.$this->label();
    }

    public function emailedContact(): BelongsTo { return $this->belongsTo(Contact::class, 'emailed_contact_id'); }

    /**
     * Reasons this quote needs director/admin approval (empty = none needed).
     * $detail = false hides the margin figure, for people without quotes.margin
     * (the exact margin lets anyone work out HV's cost) and for the timeline.
     */
    public function approvalReasons(bool $detail = false, bool $pricing = true): array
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
        // Lines without a cost mean the margin can't be checked, so the director must look.
        $uncosted = $this->items->filter(fn ($i) => $i->rate > 0 && $i->qty > 0 && (int) $i->cost === 0)->count();
        // A costed line quoted at ₹0 is given away below cost (F-12).
        if (! $pricing) {
            return $r; // discount and total only (F-20)
        }
        $free = $this->items->filter(fn ($i) => $i->qty > 0 && $i->cost > 0 && (int) $i->rate === 0)->count();
        if ($free > 0) {
            $r[] = $detail ? $free.' costed line(s) priced at ₹0' : 'Needs director pricing review';
        }
        if ($uncosted > 0 || ($t['margin_pct'] === null && $t['taxable'] > 0)) {
            $r[] = $detail ? 'Cost missing on '.max(1, $uncosted).' line(s), so margin can\'t be checked' : 'Needs director pricing review';
        } elseif ($t['margin_pct'] !== null && $t['margin_pct'] < $rules['min_margin_pct']) {
            $r[] = $detail ? 'Margin '.$t['margin_pct'].'% is below '.$rules['min_margin_pct'].'%' : 'Needs director pricing review';
        }

        return $r;
    }
}
