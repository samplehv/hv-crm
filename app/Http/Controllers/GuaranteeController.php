<?php

namespace App\Http\Controllers;

use App\Models\Guarantee;
use App\Models\Project;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class GuaranteeController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['kind' => ['nullable', Rule::in(['EMD', 'PBG'])], 'status' => ['nullable', Rule::in(array_keys(Guarantee::STATUS))]]);
        $kind = $f['kind'] ?? 'EMD';
        $q = Guarantee::with('project.client', 'project.owner')->where('kind', $kind)
            ->whereIn('project_id', Project::visibleTo($request->user())->select('id'));
        $q->where('status', $f['status'] ?? 'active');

        return view('guarantees.index', ['rows' => $q->orderBy('due_on')->get(), 'kind' => $kind, 'status' => $f['status'] ?? 'active']);
    }

    public function store(Request $request, Project $project)
    {
        $this->authorize('update', $project);
        $request->merge(['amount' => preg_replace('/[^\d]/', '', (string) $request->input('amount'))]);
        $data = $request->validate([
            'kind' => ['required', Rule::in(['EMD', 'PBG'])],
            'amount' => ['required', 'integer', 'min:0', 'max:9999999999'],
            'mode' => ['nullable', Rule::in(config('crm.guarantee_modes'))],
            'bank' => ['nullable', 'string', 'max:80'],
            'number' => ['nullable', 'string', 'max:60'],
            'issued_on' => ['nullable', 'date'],
            'due_on' => ['nullable', 'date'],
        ]);
        $g = $project->guarantees()->create($data);
        Audit::log('guarantee.created', $g, ['project_id' => $project->id]);

        return redirect()->route('projects.show', [$project, 'tab' => 'tender'])->with('status', $g->kind.' recorded.');
    }

    public function update(Request $request, Guarantee $guarantee)
    {
        $this->authorize('update', $guarantee->project);
        $data = $request->validate(['status' => ['required', Rule::in(array_keys(Guarantee::STATUS))]]);
        $guarantee->update($data);
        Audit::log('guarantee.status', $guarantee, $data);

        return back()->with('status', 'Updated.');
    }
}
