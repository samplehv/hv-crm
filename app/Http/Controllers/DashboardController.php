<?php

namespace App\Http\Controllers;

use App\Models\Guarantee;
use App\Models\Project;
use App\Models\Quote;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $open = Project::visibleTo($user)->whereNotIn('stage', ['won', 'lost']);
        $visibleIds = Project::visibleTo($user)->select('id');

        $tasks = Task::visibleTo($user)->with('project:id,name')->whereNull('done_at')
            ->where('assignee_id', $user->id)->where('due_on', '<=', today())->orderBy('due_on')->limit(12)->get();

        $pipeline = (int) (clone $open)->sum(DB::raw('coalesce(final_value, value)'));
        // Same rule as the Forecast report: stage probability, unless the owner chose a category.
        $commit = (int) (clone $open)->get(['id', 'pipeline', 'stage', 'value', 'final_value', 'forecast_override'])
            ->filter(fn ($p) => $p->forecast() === 'Commit')->sum(fn ($p) => (int) ($p->final_value ?? $p->value ?? 0));
        $wonMonth = Project::visibleTo($user)->where('stage', 'won')->where('closed_at', '>=', now()->startOfMonth());

        // Pipeline trend: open value created per week over the last 8 weeks (sparkline).
        $trend = [];
        for ($i = 7; $i >= 0; $i--) {
            $end = now()->startOfWeek()->subWeeks($i)->endOfWeek();
            $trend[] = (int) Project::visibleTo($user)->where('created_at', '<=', $end)
                ->where(fn ($w) => $w->whereNull('closed_at')->orWhere('closed_at', '>', $end))
                ->sum(DB::raw('coalesce(final_value, value)'));
        }

        return view('dashboard', [
            'tasks' => $tasks,
            'bids' => (clone $open)->with('client:id,name')->whereBetween('bid_due', [today(), today()->addDays(7)])->orderBy('bid_due')->limit(8)->get(),
            'approvals' => $user->hasPerm('quotes.approve')
                ? Quote::with('project:id,name')->where('status', 'pending')->whereIn('project_id', $visibleIds)->where('created_by', '!=', $user->id)->latest('submitted_at')->limit(6)->get()
                : collect(),
            'guarantees' => Guarantee::with('project:id,name')->where('status', 'active')->whereIn('project_id', $visibleIds)
                ->where('due_on', '<=', today()->addDays(30))->orderBy('due_on')->limit(6)->get(),
            'stale' => (clone $open)->with('client:id,name')->where(fn ($w) => $w->where('last_activity_at', '<', now()->subDays(config('crm.stale_days')))->orWhereNull('last_activity_at'))
                ->orderBy('last_activity_at')->limit(6)->get(),
            'pipeline' => $pipeline,
            'openCount' => (clone $open)->count(),
            'commit' => $commit,
            'wonValue' => (int) (clone $wonMonth)->sum(DB::raw('coalesce(final_value, value)')),
            'wonCount' => (clone $wonMonth)->count(),
            'trend' => $trend,
        ]);
    }
}
