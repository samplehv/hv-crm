<?php

namespace App\Support;

use App\Models\Project;
use App\Models\Target;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/** Targets vs achieved, and win/loss figures. Everything is limited to what $viewer can see. */
class Performance
{
    /** Indian financial year (April to March) containing $d. */
    public static function fy(?Carbon $d = null): array
    {
        $d ??= today();
        $start = Carbon::create($d->month >= 4 ? $d->year : $d->year - 1, 4, 1)->startOfDay();

        return [$start, $start->copy()->addYear()->subDay()->endOfDay()];
    }

    public static function fyLabel(Carbon $start): string
    {
        return 'FY '.$start->format('Y').'-'.$start->copy()->addYear()->format('y');
    }

    /** @return array{0: Carbon, 1: Carbon, 2: string} */
    public static function range(string $period, ?Carbon $today = null): array
    {
        $today ??= today();
        [$fyStart, $fyEnd] = self::fy($today);

        return match ($period) {
            'quarter' => (function () use ($today) {
                $m = (int) (floor(($today->month - 1) / 3) * 3) + 1;
                $s = Carbon::create($today->year, $m, 1)->startOfDay();

                return [$s, $s->copy()->addMonths(3)->subDay()->endOfDay(), 'This quarter ('.$s->format('M').'-'.$s->copy()->addMonths(2)->format('M Y').')'];
            })(),
            'fy' => [$fyStart, $fyEnd, self::fyLabel($fyStart)],
            'last_month' => [$today->copy()->subMonthNoOverflow()->startOfMonth(), $today->copy()->subMonthNoOverflow()->endOfMonth(), $today->copy()->subMonthNoOverflow()->format('F Y')],
            default => [$today->copy()->startOfMonth(), $today->copy()->endOfMonth(), $today->format('F Y')],
        };
    }

    /** People whose numbers $viewer may see: everyone (super), own branch (manager), self (engineer). */
    public static function people(User $viewer): Collection
    {
        return People::assignable($viewer)->whereNotIn('role', config('crm.super_roles'))->values();
    }

    /**
     * Per person: target, achieved (won orders, by close date) and orders won.
     *
     * @return Collection<int, object{user: User, target: int, orders_target: ?int, achieved: int, orders: int, pct: ?int}>
     */
    public static function targetsVsAchieved(User $viewer, Carbon $from, Carbon $to): Collection
    {
        $people = self::people($viewer);
        $ids = $people->pluck('id');
        $periods = [];
        for ($m = $from->copy()->startOfMonth(); $m->lte($to); $m->addMonth()) {
            $periods[] = $m->format('Y-m');
        }
        $targets = Target::whereIn('user_id', $ids)->whereIn('period', $periods)->groupBy('user_id')
            ->select('user_id', DB::raw('sum(value) as v'), DB::raw('sum(orders) as o'))->get()->keyBy('user_id');
        $won = Project::visibleTo($viewer)->where('stage', 'won')->whereBetween('closed_at', [$from, $to])->whereIn('owner_id', $ids)
            ->groupBy('owner_id')->select('owner_id', DB::raw('sum(coalesce(final_value, value)) as v'), DB::raw('count(*) as n'))->get()->keyBy('owner_id');

        return $people->map(function (User $u) use ($targets, $won) {
            $t = (int) ($targets[$u->id]->v ?? 0);
            $a = (int) ($won[$u->id]->v ?? 0);

            return (object) ['user' => $u, 'target' => $t, 'orders_target' => isset($targets[$u->id]) ? (int) $targets[$u->id]->o : null,
                'achieved' => $a, 'orders' => (int) ($won[$u->id]->n ?? 0), 'pct' => $t > 0 ? (int) round($a / $t * 100) : null];
        });
    }

    public const GROUPS = ['reason' => 'Lost reason', 'competitor' => 'Competitor', 'sector' => 'Client sector', 'product' => 'Requirement type', 'branch' => 'Branch', 'owner' => 'Owner', 'source' => 'Lead source'];

    /** Won / lost counts and values, grouped. Closed between $from and $to. */
    public static function winLoss(User $viewer, string $group, Carbon $from, Carbon $to): Collection
    {
        $q = Project::visibleTo($viewer)->whereIn('projects.stage', ['won', 'lost'])->whereBetween('projects.closed_at', [$from, $to]);
        [$col, $labelFn] = match ($group) {
            'competitor' => ['projects.winning_competitor_id', fn ($ids) => \App\Models\Client::whereIn('id', $ids)->pluck('name', 'id')],
            'sector' => ['clients.sector', null],
            'product' => ['projects.requirement_type', null],
            'branch' => ['projects.branch_id', fn ($ids) => \App\Models\Branch::whereIn('id', $ids)->pluck('name', 'id')],
            'owner' => ['projects.owner_id', fn ($ids) => User::whereIn('id', $ids)->pluck('name', 'id')],
            'source' => ['projects.source', null],
            default => ['projects.lost_reason', null],
        };
        if ($group === 'sector') {
            $q->leftJoin('clients', 'clients.id', '=', 'projects.client_id');
        }
        if (in_array($group, ['competitor', 'reason'], true)) {
            $q->where('projects.stage', 'lost'); // these only exist on lost projects
        }
        $rows = $q->groupBy($col)->select(DB::raw("$col as k"),
            DB::raw("sum(case when projects.stage = 'won' then 1 else 0 end) as won"),
            DB::raw("sum(case when projects.stage = 'lost' then 1 else 0 end) as lost"),
            DB::raw("sum(case when projects.stage = 'won' then coalesce(projects.final_value, projects.value, 0) else 0 end) as won_v"),
            DB::raw("sum(case when projects.stage = 'lost' then coalesce(projects.value, 0) else 0 end) as lost_v"))->get();
        $labels = $labelFn ? $labelFn($rows->pluck('k')->filter()) : collect();

        return $rows->map(fn ($r) => (object) [
            'label' => $r->k === null || $r->k === '' ? 'Not recorded' : ($labelFn ? ($labels[$r->k] ?? 'Unknown') : $r->k),
            'won' => (int) $r->won, 'lost' => (int) $r->lost, 'won_v' => (int) $r->won_v, 'lost_v' => (int) $r->lost_v,
            'rate' => ($r->won + $r->lost) > 0 ? (int) round($r->won / ($r->won + $r->lost) * 100) : null,
        ])->sortByDesc(fn ($r) => $r->won + $r->lost)->values();
    }

    /** Headline numbers for a period (monthly report and director tiles). */
    public static function summary(User $viewer, Carbon $from, Carbon $to): array
    {
        $vis = fn () => Project::visibleTo($viewer);
        $won = $vis()->where('stage', 'won')->whereBetween('closed_at', [$from, $to]);
        $lost = $vis()->where('stage', 'lost')->whereBetween('closed_at', [$from, $to]);
        $wonN = (clone $won)->count();
        $lostN = (clone $lost)->count();

        return [
            'new' => $vis()->whereBetween('created_at', [$from, $to])->count(),
            'new_value' => (int) $vis()->whereBetween('created_at', [$from, $to])->sum('value'),
            'won' => $wonN,
            'won_value' => (int) (clone $won)->sum(DB::raw('coalesce(final_value, value)')),
            'lost' => $lostN,
            'lost_value' => (int) (clone $lost)->sum('value'),
            'win_rate' => ($wonN + $lostN) > 0 ? (int) round($wonN / ($wonN + $lostN) * 100) : null,
            'open_value' => (int) $vis()->whereNotIn('stage', ['won', 'lost'])->sum(DB::raw('coalesce(final_value, value)')),
        ];
    }

    /**
     * Forecast of open projects by expected close month and category (Commit / Best Case / Pipeline),
     * with the probability-weighted value. Everything through Project::visibleTo.
     *
     * @return array{months: array, owners: Collection, totals: array, quarter: string}
     */
    public static function forecast(User $viewer, int $months = 6): array
    {
        $cats = ['Commit', 'Best Case', 'Pipeline'];
        $empty = fn (string $label) => ['label' => $label, 'Commit' => 0, 'Best Case' => 0, 'Pipeline' => 0, 'weighted' => 0, 'n' => 0];
        $start = today()->startOfMonth();
        $rows = ['overdue' => $empty('Close date passed')];
        for ($i = 0; $i < $months; $i++) {
            $m = $start->copy()->addMonths($i);
            $rows[$m->format('Y-m')] = $empty($m->format('F Y'));
        }
        $rows['later'] = $empty('Later');
        $rows['none'] = $empty('No close date');
        [$qFrom, $qTo, $qLabel] = self::range('quarter');
        $owners = [];

        $open = Project::visibleTo($viewer)->whereNotIn('stage', ['won', 'lost'])->with('owner:id,name')->get();
        foreach ($open as $p) {
            $cat = $p->forecast();
            if (! in_array($cat, $cats, true)) {
                continue; // Omitted
            }
            $v = (int) ($p->final_value ?? $p->value ?? 0);
            $key = ! $p->expected_close ? 'none' : ($p->expected_close->lt($start) ? 'overdue' : ($rows[$p->expected_close->format('Y-m')] ?? null ? $p->expected_close->format('Y-m') : 'later'));
            $rows[$key][$cat] += $v;
            $rows[$key]['weighted'] += (int) round($v * $p->probability() / 100);
            $rows[$key]['n']++;
            if ($p->expected_close && $p->expected_close->between($qFrom, $qTo)) {
                $o = $owners[$p->owner_id] ??= ['name' => $p->owner?->name ?? '—', 'Commit' => 0, 'Best Case' => 0, 'Pipeline' => 0, 'weighted' => 0];
                $o[$cat] += $v;
                $o['weighted'] += (int) round($v * $p->probability() / 100);
                $owners[$p->owner_id] = $o;
            }
        }
        $totals = $empty('Total');
        foreach ($rows as $r) {
            foreach ([...$cats, 'weighted', 'n'] as $k) {
                $totals[$k] += $r[$k];
            }
        }

        return ['months' => array_values($rows), 'owners' => collect($owners)->sortByDesc('Commit')->values(), 'totals' => $totals, 'quarter' => $qLabel];
    }
}
