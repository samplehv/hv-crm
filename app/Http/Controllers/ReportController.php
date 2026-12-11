<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\ProjectChange;
use App\Support\Audit;
use App\Support\Performance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReportController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $f = $request->validate(['pipeline' => ['nullable', Rule::in(array_keys(config('crm.pipelines')))]]);
        $pipeline = $f['pipeline'] ?? 'tender';
        $base = fn () => Project::visibleTo($user)->where('pipeline', $pipeline);

        $byStage = $base()->whereNotIn('stage', ['won', 'lost'])->groupBy('stage')
            ->select('stage', DB::raw('count(*) as n'), DB::raw('sum(coalesce(final_value, value)) as v'))->get()->keyBy('stage');
        $lost = Project::visibleTo($user)->where('stage', 'lost')->where('closed_at', '>=', now()->subMonths(12))
            ->groupBy('lost_reason')->select('lost_reason', DB::raw('count(*) as n'), DB::raw('sum(coalesce(final_value, value)) as v'))->orderByDesc('n')->get();
        $competitors = Project::visibleTo($user)->where('stage', 'lost')->whereNotNull('winning_competitor_id')
            ->groupBy('winning_competitor_id')->select('winning_competitor_id', DB::raw('count(*) as n'))->with('winningCompetitor:id,name')->orderByDesc('n')->limit(8)->get();
        $closed = Project::visibleTo($user)->whereIn('stage', ['won', 'lost'])->where('closed_at', '>=', now()->subMonths(12))
            ->join('clients', 'clients.id', '=', 'projects.client_id')
            ->groupBy('clients.sector')->select('clients.sector', DB::raw("sum(case when projects.stage = 'won' then 1 else 0 end) as won"), DB::raw('count(*) as n'))->get();
        $consultants = Project::visibleTo($user)->whereNotNull('consultant_id')->groupBy('consultant_id')
            ->select('consultant_id', DB::raw('count(*) as n'), DB::raw("sum(case when stage = 'won' then 1 else 0 end) as won"), DB::raw('sum(coalesce(final_value, value)) as v'))
            ->with('consultant:id,name')->orderByDesc('n')->limit(8)->get();
        $owners = Project::visibleTo($user)->whereNotIn('stage', ['won', 'lost'])->groupBy('owner_id')
            ->select('owner_id', DB::raw('count(*) as n'), DB::raw('sum(coalesce(final_value, value)) as v'))->with('owner:id,name')->orderByDesc('v')->get();

        return view('reports.index', compact('byStage', 'lost', 'competitors', 'closed', 'consultants', 'owners', 'pipeline'));
    }

    /** Forecast by close month and category (Commit / Best Case / Pipeline). */
    public function forecast(Request $request)
    {
        return view('reports.forecast', Performance::forecast($request->user()));
    }

    /** Win/loss analysis (J17), grouped by reason, competitor, sector, product, branch, owner or source. */
    public function winloss(Request $request)
    {
        $f = $request->validate(['group' => ['nullable', Rule::in(array_keys(Performance::GROUPS))], 'period' => ['nullable', 'in:month,last_month,quarter,fy']]);
        $group = $f['group'] ?? 'reason';
        $period = $f['period'] ?? 'fy';
        [$from, $to, $label] = Performance::range($period);

        return view('reports.winloss', [
            'rows' => Performance::winLoss($request->user(), $group, $from, $to),
            'summary' => Performance::summary($request->user(), $from, $to),
            'group' => $group, 'period' => $period, 'label' => $label,
        ]);
    }

    /** Printable monthly report (browser: Print > Save as PDF). Defaults to last month. */
    public function monthly(Request $request)
    {
        $f = $request->validate(['month' => ['nullable', 'date_format:Y-m']]);
        $m = isset($f['month']) ? \Illuminate\Support\Carbon::createFromFormat('!Y-m', $f['month']) : today()->subMonthNoOverflow()->startOfMonth();
        $from = $m->copy()->startOfMonth();
        $to = $m->copy()->endOfMonth();
        $user = $request->user();
        Audit::log('report.monthly_viewed', null, ['month' => $from->format('Y-m')]);

        return view('reports.monthly', [
            'from' => $from, 'to' => $to,
            'summary' => Performance::summary($user, $from, $to),
            'targets' => Performance::targetsVsAchieved($user, $from, $to),
            'reasons' => Performance::winLoss($user, 'reason', $from, $to),
            'won' => Project::visibleTo($user)->with('client:id,name', 'owner:id,name')->where('stage', 'won')->whereBetween('closed_at', [$from, $to])->orderByDesc(DB::raw('coalesce(final_value, value)'))->limit(15)->get(),
            'lost' => Project::visibleTo($user)->with('client:id,name', 'winningCompetitor:id,name')->where('stage', 'lost')->whereBetween('closed_at', [$from, $to])->orderByDesc('value')->limit(15)->get(),
            'guarantees' => \App\Models\Guarantee::with('project:id,name')->where('status', 'active')->whereIn('project_id', Project::visibleTo($user)->select('id'))
                ->whereBetween('due_on', [$to->copy()->addDay()->toDateString(), $to->copy()->addMonthNoOverflow()->endOfMonth()->toDateString()])->orderBy('due_on')->get(),
        ]);
    }

    /** "What changed this week" for the Monday sales review. */
    public function week(Request $request)
    {
        $f = $request->validate(['weeks_ago' => ['nullable', 'integer', 'min:0', 'max:52']]);
        $ago = (int) ($f['weeks_ago'] ?? 0);
        $from = now()->startOfWeek()->subWeeks($ago);
        $to = (clone $from)->endOfWeek();
        $changes = ProjectChange::with(['project.owner', 'project.client', 'user'])
            ->whereIn('project_id', Project::visibleTo($request->user())->select('id'))
            ->whereBetween('created_at', [$from, $to])->orderBy('created_at')->get()->groupBy('project_id');

        $tiles = ['new' => 0, 'new_value' => 0, 'won' => 0, 'lost' => 0, 'pushed' => 0];
        foreach ($changes as $rows) {
            foreach ($rows as $c) {
                if ($c->field === 'created') { $tiles['new']++; $tiles['new_value'] += (int) $c->project?->value; }
                if ($c->field === 'stage' && $c->new_value === 'won') { $tiles['won']++; }
                if ($c->field === 'stage' && $c->new_value === 'lost') { $tiles['lost']++; }
                if (in_array($c->field, ['expected_close', 'bid_due'], true) && $c->old_value && $c->new_value > $c->old_value) { $tiles['pushed']++; }
            }
        }

        return view('reports.week', compact('changes', 'from', 'to', 'ago', 'tiles'));
    }

    /** CSV export (opens in Excel). Permission-gated, rate limited and always logged. */
    public function export(Request $request): StreamedResponse
    {
        $user = $request->user();
        $rows = Project::visibleTo($user)->with('client:id,name', 'owner:id,name', 'branch:id,name')->orderBy('id')->get();
        Audit::log('export.projects', null, ['rows' => $rows->count()]);
        $name = 'hv-crm-projects-'.now()->format('Y-m-d-His').'.csv';

        return response()->streamDownload(function () use ($rows) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['ID', 'Project', 'Client', 'Pipeline', 'Stage', 'Value (Rs)', 'Final value (Rs)', 'Tender ID', 'Bid due', 'Owner', 'Branch', 'Created']);
            foreach ($rows as $p) {
                fputcsv($out, array_map([self::class, 'safeCell'], [
                    $p->id, $p->name, $p->client?->name, $p->pipeline, $p->stageLabel(), $p->value, $p->final_value,
                    $p->tender_ref, $p->bid_due?->format('Y-m-d'), $p->owner?->name, $p->branch?->name, $p->created_at?->format('Y-m-d'),
                ]));
            }
            fclose($out);
        }, $name, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /** Stops CSV formula injection when the file is opened in Excel. */
    public static function safeCell(mixed $v): string
    {
        $s = (string) $v;

        // Also catches formulas hidden behind leading spaces or line breaks (F-9).
        return preg_match('/^\s*[=+\-@]|^[\t\r\n]/', $s) ? "'".$s : $s;
    }
}
