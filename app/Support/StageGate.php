<?php

namespace App\Support;

use App\Models\Project;

/** Which requirements are still missing before a project can enter a stage. */
class StageGate
{
    public static function requirementsFor(Project $p, string $stage): array
    {
        if ($stage === 'lost') {
            return config('crm.lost.requires');
        }

        return $p->stages()[$stage]['requires'] ?? [];
    }

    public static function isMet(Project $p, string $key): bool
    {
        return match ($key) {
            'quote' => $p->quotes()->exists(),
            'approved_quote' => $p->quotes()->whereIn('status', ['approved', 'sent'])->exists(),
            'emd' => $p->guarantees()->where('kind', 'EMD')->exists(),
            'pbg' => $p->guarantees()->where('kind', 'PBG')->exists(),
            'go_decision' => $p->go_decision === true,
            'handover_done' => $p->handover_done === true,
            'technical_result' => $p->technical_result === 'cleared',
            default => str_starts_with($key, 'doc:')
                ? $p->documents()->where('category', substr($key, 4))->exists()
                : filled($p->{$key}),
        };
    }

    /** Missing requirement keys for entering $stage, including every skipped stage before it. */
    public static function missing(Project $p, string $stage): array
    {
        return array_values(array_filter(self::needed($p, $stage), fn ($k) => ! self::isMet($p, $k)));
    }

    /** All requirement keys for entering $stage from the current stage. */
    public static function needed(Project $p, string $stage): array
    {
        $keys = array_keys($p->stages());
        $target = array_search($stage, $keys, true);
        $needed = [];
        if ($stage === 'lost') {
            $needed = self::requirementsFor($p, 'lost');
        } elseif ($target !== false) {
            $current = array_search($p->stage, $keys, true);
            // Outside the stage list (for example Lost): every stage up to the target applies (F-25).
            $from = $current === false ? 0 : ($target <= $current ? $target : $current + 1);
            for ($i = $from; $i <= $target; $i++) {
                $needed = array_merge($needed, self::requirementsFor($p, $keys[$i]));
            }
        }

        return array_values(array_unique($needed));
    }
}
