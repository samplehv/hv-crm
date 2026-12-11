<?php

namespace App\Http\Controllers;

use App\Models\Target;
use App\Models\User;
use App\Support\Audit;
use App\Support\Importer;
use App\Support\Performance;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/** Targets vs achieved for everyone you can see; targets can be set by director/admin, and by managers for their branch's engineers. */
class TargetController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $f = $request->validate(['period' => ['nullable', 'in:month,last_month,quarter,fy']]);
        $period = $f['period'] ?? 'month';
        [$from, $to, $label] = Performance::range($period);
        [$fyStart] = Performance::fy();
        $months = collect(range(0, 11))->map(fn ($i) => $fyStart->copy()->addMonths($i));
        $editable = $this->editable($user);

        return view('reports.targets', [
            'rows' => Performance::targetsVsAchieved($user, $from, $to),
            'period' => $period, 'label' => $label,
            'months' => $months, 'fyLabel' => Performance::fyLabel($fyStart),
            'editable' => $editable,
            'grid' => Target::whereIn('user_id', $editable->pluck('id'))->whereIn('period', $months->map->format('Y-m'))->get()->groupBy('user_id'),
        ]);
    }

    public function update(Request $request)
    {
        $user = $request->user();
        $editable = $this->editable($user)->keyBy('id');
        abort_if($editable->isEmpty(), 403);
        [$fyStart] = Performance::fy();
        $allowed = collect(range(0, 11))->map(fn ($i) => $fyStart->copy()->addMonths($i)->format('Y-m'))->all();
        $input = (array) $request->input('t', []);
        // 1) Parse and check every cell first. Nothing is saved if any cell is wrong.
        $cells = [];
        foreach ($input as $uid => $months) {
            if (! $editable->has((int) $uid) || ! is_array($months)) {
                throw ValidationException::withMessages(['t' => 'You can only set targets for people in your list.']);
            }
            foreach ($months as $period => $raw) {
                if (! in_array($period, $allowed, true) || ! is_string($raw) && ! is_null($raw)) {
                    throw ValidationException::withMessages(['t' => 'Unknown month.']);
                }
                $raw = trim((string) $raw);
                $value = $raw === '' ? 0 : Importer::money($raw);
                if ($value === null || $value > 1_000_00_00_000) {
                    throw ValidationException::withMessages(['t' => "\"$raw\" is not an amount. Use 25 L, 1.2 Cr or 2500000."]);
                }
                $cells[] = [(int) $uid, $period, $value];
            }
        }

        // 2) Save all cells and the audit entry together, or none at all.
        $changed = DB::transaction(function () use ($cells, $user) {
            $changed = 0;
            foreach ($cells as [$uid, $period, $value]) {
                $t = Target::where('user_id', $uid)->where('period', $period)->first() ?? new Target;
                if (($t->exists && (int) $t->value === $value) || (! $t->exists && $value === 0)) {
                    continue;
                }
                $t->user_id = $uid;
                $t->period = $period;
                $t->value = $value;
                $t->set_by = $user->id;
                $t->save();
                $changed++;
            }
            if ($changed) {
                Audit::log('targets.updated', null, ['cells' => $changed]);
            }

            return $changed;
        });

        return redirect()->route('targets.index')->with('status', $changed ? "Saved $changed target(s)." : 'No changes.');
    }

    /** Whose targets this user may set. */
    private function editable(User $user): Collection
    {
        if ($user->isSuper()) {
            return Performance::people($user);
        }
        if ($user->hasPerm('targets.set') && $user->branch_id) {
            return Performance::people($user)->where('role', 'sales_engineer')->where('branch_id', $user->branch_id)->values();
        }

        return collect();
    }
}
