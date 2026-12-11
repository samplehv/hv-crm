<?php

namespace App\Support;

use App\Models\Project;
use App\Models\ProjectChange;

/** Records project field changes for the weekly "what changed" review. */
class History
{
    private const TRACKED = ['stage', 'value', 'final_value', 'expected_close', 'bid_due', 'owner_id', 'forecast_override'];

    public static function record(Project $p, ?int $userId = null): void
    {
        $userId ??= auth()->id();
        $previous = $p->getPrevious();
        foreach (self::TRACKED as $f) {
            if ($p->wasChanged($f)) {
                $old = $previous[$f] ?? null;
                $new = $p->getAttribute($f);
                $p->changes()->create([
                    'field' => $f,
                    'old_value' => self::str($old),
                    'new_value' => self::str($new),
                    'user_id' => $userId,
                ]);
            }
        }
    }

    public static function created(Project $p, ?int $userId = null): void
    {
        $p->changes()->create(['field' => 'created', 'new_value' => $p->stage, 'user_id' => $userId ?? auth()->id()]);
    }

    private static function str(mixed $v): ?string
    {
        if ($v instanceof \DateTimeInterface) {
            return $v->format('Y-m-d');
        }

        return $v === null ? null : mb_substr((string) $v, 0, 200);
    }
}
