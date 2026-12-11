<?php

namespace App\Support;

use App\Mail\AlertsSummaryMail;
use App\Mail\UrgentAlertMail;
use App\Models\Alert;
use App\Models\AmcContract;
use App\Models\ServiceTicket;
use App\Models\Guarantee;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;

/**
 * Creates alerts (bell icon) from the data and emails them.
 * Each alert has a dedupe key, so running this every hour never repeats one.
 * Alerts carry project names only, never contact personal data.
 */
class Alerts
{
    /** @return int number of new alerts */
    public static function generate(?Carbon $now = null): int
    {
        $now ??= now();
        $today = $now->copy()->startOfDay();
        $week = $now->format('o-W');
        $cfg = config('crm.alerts');
        $count = 0;
        $supers = User::where('is_active', true)->whereIn('role', config('crm.super_roles'))->get();

        // 1. Bids due soon -> owner. Urgent (emailed at once) within 24 hours.
        $bids = Project::with('owner')->whereNotIn('stage', ['won', 'lost', 'bid_submitted', 'technical', 'l1', 'negotiation'])
            ->whereNotNull('bid_due')->whereBetween('bid_due', [$today->toDateString(), $today->copy()->addDays($cfg['bid_due_days'])->toDateString()])->get();
        foreach ($bids as $p) {
            $days = (int) $today->diffInDays($p->bid_due, false);
            $when = $days === 0 ? 'today' : ($days === 1 ? 'tomorrow' : "in $days days");
            $count += self::add($p->owner, 'bid_due', "bid:{$p->id}:".$today->toDateString(), $p, "Bid due $when: {$p->name}", 'Bid due '.$p->bid_due->format('d M Y'), $days <= 1);
        }

        // 2. EMD / PBG due at 30, 15, 7, 1 days and on the day -> owner + director/admin.
        $guarantees = Guarantee::with('project.owner')->where('status', 'active')->whereNotNull('due_on')
            ->where('due_on', '<=', $today->copy()->addDays(max($cfg['guarantee_days']))->toDateString())->get();
        foreach ($guarantees as $g) {
            $days = (int) $today->diffInDays($g->due_on, false);
            if (! in_array($days, [...$cfg['guarantee_days'], 0], true) && ! ($days < 0 && $now->isMonday())) {
                continue;
            }
            $what = $g->kind === 'PBG' ? 'PBG expires' : 'EMD refund due';
            $when = $days < 0 ? 'overdue by '.abs($days).' days' : ($days === 0 ? 'today' : "in $days days");
            $title = "$what $when: {$g->project->name}";
            $detail = $g->kind.' '.Money::short($g->amount).', '.$g->due_on->format('d M Y');
            foreach (collect([$g->project->owner])->merge($supers)->filter()->unique('id') as $u) {
                $count += self::add($u, 'guarantee_due', "g:{$g->id}:{$days}:".($days < 0 ? $week : ''), $g->project, $title, $detail, $days <= 1);
            }
        }

        // 3. No activity for 14 days -> owner (weekly). After 21 days -> branch manager too.
        $staleBefore = $now->copy()->subDays(config('crm.stale_days'));
        $stale = Project::with('owner')->whereNotIn('stage', ['won', 'lost'])
            ->where(fn ($w) => $w->where('last_activity_at', '<', $staleBefore)->orWhere(fn ($x) => $x->whereNull('last_activity_at')->where('created_at', '<', $staleBefore)))->get();
        foreach ($stale as $p) {
            $last = $p->last_activity_at ?? $p->created_at;
            $days = (int) $last->diffInDays($now);
            $count += self::add($p->owner, 'stale', "stale:{$p->id}:$week", $p, "No activity for $days days: {$p->name}", 'Log a call or visit to keep it moving');
            if ($days >= $cfg['escalate_stale_days'] && $p->branch_id) {
                $managers = User::where('is_active', true)->where('role', 'sales_manager')->where('branch_id', $p->branch_id)->get();
                foreach ($managers as $m) {
                    $count += self::add($m, 'escalation', "esc:{$p->id}:$week", $p, "{$p->owner?->name}'s project has had no activity for $days days: {$p->name}", 'Escalated after '.$cfg['escalate_stale_days'].' days');
                }
            }
        }

        // 4. Overdue tasks -> assignee (once a day).
        $tasks = Task::with('assignee', 'project')->whereNull('done_at')->whereNotNull('due_on')->where('due_on', '<', $today->toDateString())->get();
        foreach ($tasks as $t) {
            $count += self::add($t->assignee, 'task_overdue', "task:{$t->id}:".$today->toDateString(), $t->project, 'Overdue task: '.\Illuminate\Support\Str::limit($t->title, 120), collect([$t->project?->name, 'was due '.$t->due_on->format('d M Y')])->filter()->implode(' · '));
        }

        // 5. AMC ending at 60, 30, 15, 7 days and on the day -> owner + branch managers. Weekly once ended.
        $amcDays = config('crm.service.amc_renewal_days');
        $amcs = AmcContract::with('client:id,name', 'owner')->where('status', 'active')->where('end_on', '<=', $today->copy()->addDays(max($amcDays))->toDateString())->get();
        foreach ($amcs as $a) {
            $days = (int) $today->diffInDays($a->end_on, false);
            if (! in_array($days, $amcDays, true) && ! ($days < 0 && $now->isMonday())) {
                continue;
            }
            $when = $days < 0 ? 'ended '.abs($days).' days ago' : ($days === 0 ? 'ends today' : "ends in $days days");
            $people = collect([$a->owner]);
            if ($a->branch_id) {
                $people = $people->merge(User::where('is_active', true)->where('role', 'sales_manager')->where('branch_id', $a->branch_id)->get());
            }
            foreach ($people->filter()->unique('id') as $u) {
                $count += self::add($u, 'amc_renewal', "amc:{$a->id}:{$days}:".($days < 0 ? $week : ''), null, "AMC $when: {$a->client?->name} · {$a->site}",
                    'Value '.Money::short($a->value).'. Renew or close it.', $days <= 7, route('amc.show', $a, false));
            }
        }

        // 6. Service tickets past their response time -> assignee (or owner); critical ones urgent. Once a day.
        $late = ServiceTicket::with('assignee', 'owner', 'client:id,name')->whereIn('status', ['open', 'in_progress'])->whereNotNull('due_at')->where('due_at', '<', $now)->get();
        foreach ($late as $t) {
            $count += self::add($t->assignee ?? $t->owner, 'service_overdue', "svc:{$t->id}:".$today->toDateString(), null,
                'Service ticket overdue: #'.$t->id.' '.\Illuminate\Support\Str::limit($t->title, 100), $t->client?->name.' · was due '.$t->due_at->format('d M, g:i a'),
                $t->priority === 'critical', route('service.show', $t, false));
        }

        return $count;
    }

    /** One email per person with everything not yet emailed. */
    public static function sendSummaries(): int
    {
        $sent = 0;
        $users = User::where('is_active', true)->whereHas('alerts', fn ($q) => $q->whereNull('emailed_at')->whereNull('read_at'))->get();
        foreach ($users as $u) {
            $alerts = $u->alerts()->whereNull('emailed_at')->whereNull('read_at')->with('project:id,name')->limit(50)->get();
            Mail::to($u->email)->send(new AlertsSummaryMail($u, $alerts));
            Alert::whereIn('id', $alerts->pluck('id'))->update(['emailed_at' => now()]);
            $sent++;
        }

        return $sent;
    }

    /** Tell the owner a new project was given to them. */
    public static function assigned(Project $p): int
    {
        return self::add($p->owner, 'assigned', "assigned:{$p->id}:{$p->owner_id}", $p, "New project assigned to you: {$p->name}");
    }

    private static function add(?User $user, string $kind, string $key, ?Project $project, string $title, ?string $detail = null, bool $urgent = false, ?string $link = null): int
    {
        if (! $user || ! $user->is_active) {
            return 0;
        }
        if (Alert::where('user_id', $user->id)->where('dedupe_key', $key)->exists()) {
            return 0;
        }
        $a = new Alert(['kind' => $kind, 'dedupe_key' => $key, 'project_id' => $project?->id, 'title' => mb_substr($title, 0, 200), 'detail' => $detail, 'urgent' => $urgent]);
        $a->user_id = $user->id;
        $a->link = $link;
        try {
            $a->save();
        } catch (QueryException) {
            return 0; // created by a parallel run
        }
        if ($urgent) {
            Mail::to($user->email)->send(new UrgentAlertMail($a));
            $a->forceFill(['emailed_at' => now()])->save();
        }

        return 1;
    }
}
