<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Task;
use App\Support\People;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class TaskController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $f = $request->validate(['show' => ['nullable', Rule::in(['mine', 'team', 'done'])]]);
        $show = $f['show'] ?? 'mine';
        $q = Task::visibleTo($user)->with(['project:id,name', 'assignee:id,name']);
        match ($show) {
            'team' => $q->whereNull('done_at'),
            'done' => $q->whereNotNull('done_at')->latest('done_at'),
            default => $q->whereNull('done_at')->where('assignee_id', $user->id),
        };
        $tasks = $q->orderByRaw('due_on is null')->orderBy('due_on')->paginate(50)->withQueryString();

        return view('tasks.index', ['tasks' => $tasks, 'show' => $show, 'assignable' => People::assignable($user)]);
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'title' => ['required', 'string', 'max:200'],
            'due_on' => ['nullable', 'date'],
            'project_id' => ['nullable', 'integer'],
            'assignee_id' => ['nullable', 'integer'],
        ]);
        $t = new Task(['title' => $data['title'], 'due_on' => $data['due_on'] ?? null]);
        if (! empty($data['project_id'])) {
            // Same answer for "doesn't exist" and "not yours", so IDs can't be probed (F-10).
            $project = Project::visibleTo($user)->find($data['project_id']);
            if (! $project || ! $user->can('update', $project)) {
                throw ValidationException::withMessages(['project_id' => 'Pick a project from the list.']);
            }
            $t->project_id = $project->id;
            $t->branch_id = $project->branch_id;
        } else {
            $t->branch_id = $user->branch_id;
        }
        $assignee = (int) ($data['assignee_id'] ?? $user->id);
        if (! People::assignable($user)->contains('id', $assignee)) {
            throw ValidationException::withMessages(['assignee_id' => 'Pick a person from the list.']);
        }
        $t->assignee_id = $assignee;
        $t->created_by = $user->id;
        $t->save();

        return back()->with('status', 'Task added.');
    }

    public function toggle(Request $request, Task $task)
    {
        $this->authorize('update', $task);
        $task->forceFill(['done_at' => $task->done_at ? null : now()])->save();
        $back = back()->with('status', $task->done_at ? 'Task done.' : 'Task reopened.');
        // Nothing left planned on this project? Ask for the next follow-up.
        $p = $task->done_at ? $task->project : null;
        if ($p && $p->isOpen() && $request->user()->can('update', $p) && ! $p->tasks()->whereNull('done_at')->exists()) {
            $back->with('next_step', ['id' => $p->id, 'name' => $p->name]);
        }

        return $back;
    }
}
