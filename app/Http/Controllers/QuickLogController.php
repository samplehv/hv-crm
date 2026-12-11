<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Support\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** One-screen logging for the field team: pick a project, tap a type, save. */
class QuickLogController extends Controller
{
    public function create(Request $request)
    {
        $user = $request->user();
        $projects = Project::visibleTo($user)->with('client:id,name')->whereNotIn('stage', ['won', 'lost'])
            ->orderByDesc('last_activity_at')->limit(150)->get()->filter(fn ($p) => $p->isEditableBy($user))->values();

        return view('log.create', ['projects' => $projects, 'type' => $request->query('type') === 'site_visit' ? 'site_visit' : 'call']);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $project = Project::visibleTo($user)->find($request->integer('project_id'));
        if (! $project || ! $user->can('update', $project)) {
            throw ValidationException::withMessages(['project_id' => 'Pick a project from the list.']);
        }
        $this->authorize('update', $project);
        ActivityLogger::log($request, $project);

        return redirect()->route('log.create')->with('status', 'Logged on '.$project->name.'.');
    }
}
