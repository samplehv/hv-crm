<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Project;
use App\Models\ProjectShare;
use App\Models\User;
use App\Support\ActivityLogger;
use App\Support\Alerts;
use App\Support\Audit;
use App\Support\AutoAssign;
use App\Support\History;
use App\Support\People;
use App\Support\Recent;
use App\Models\SavedView;
use App\Models\Task;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProjectController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $filters = $request->validate([
            'view' => ['nullable', Rule::in(['open', 'mine', 'week', 'stale', 'nostep', 'won', 'lost', 'all'])],
            'pipeline' => ['nullable', Rule::in(array_keys(config('crm.pipelines')))],
            'stage' => ['nullable', 'string', 'max:30'],
            'owner' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'layout' => ['nullable', Rule::in(['list', 'board'])],
            'select' => ['nullable', 'boolean'],
        ]);
        $view = $filters['view'] ?? ($user->scope() === 'own' ? 'mine' : 'open');

        $q = Project::visibleTo($user)->with(['client', 'owner'])
            ->withMin(['tasks as next_due' => fn ($t) => $t->whereNull('done_at')], 'due_on')
            ->withCount(['tasks as open_tasks' => fn ($t) => $t->whereNull('done_at')]);
        match ($view) {
            'open' => $q->whereNotIn('stage', ['won', 'lost']),
            'mine' => $q->where('owner_id', $user->id)->whereNotIn('stage', ['won', 'lost']),
            'week' => $q->whereNotIn('stage', ['won', 'lost'])->whereBetween('bid_due', [today(), today()->addDays(7)]),
            'stale' => $q->whereNotIn('stage', ['won', 'lost'])->where(fn ($w) => $w->where('last_activity_at', '<', now()->subDays(config('crm.stale_days')))->orWhereNull('last_activity_at')),
            'nostep' => $q->whereNotIn('stage', ['won', 'lost'])->whereDoesntHave('tasks', fn ($t) => $t->whereNull('done_at')),
            'won' => $q->where('stage', 'won'),
            'lost' => $q->where('stage', 'lost'),
            default => $q,
        };
        if (! empty($filters['pipeline'])) {
            $q->where('pipeline', $filters['pipeline']);
        }
        if (! empty($filters['stage'])) {
            $q->where('stage', $filters['stage']);
        }
        if (! empty($filters['owner'])) {
            $q->where('owner_id', $filters['owner']);
        }
        if (! empty($filters['q'])) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $filters['q']).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('tender_ref', 'like', $term)
                ->orWhereIn('client_id', Client::visibleTo($user)->where('name', 'like', $term)->select('id')));
        }
        $layout = $filters['layout'] ?? 'list';
        $select = $layout === 'list' && ! empty($filters['select']) && $user->hasPerm('projects.reassign');
        $count = (clone $q)->count();
        $sum = (int) (clone $q)->sum(DB::raw('coalesce(final_value, value)'));
        $projects = $layout === 'board'
            ? $q->orderBy('bid_due')->limit(300)->get()
            : $q->orderByRaw('bid_due is null')->orderBy('bid_due')->orderByDesc('id')->paginate(30)->withQueryString();

        return view('projects.index', [
            'projects' => $projects, 'view' => $view, 'filters' => $filters, 'layout' => $layout,
            'owners' => People::assignable($user),
            'select' => $select,
            'savedViews' => SavedView::where('user_id', $user->id)->orderBy('name')->get(),
            'sum' => $sum,
            'count' => $count,
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('create', Project::class);

        return view('projects.form', $this->formData($request->user(), new Project([
            'pipeline' => $request->query('pipeline') === 'direct' ? 'direct' : 'tender',
            'client_id' => $request->integer('client') ?: null,
        ])));
    }

    public function store(Request $request)
    {
        $user = $request->user();
        $this->authorize('create', Project::class);
        $data = $this->validated($request, $user);

        $project = DB::transaction(function () use ($data, $user, $request) {
            $p = new Project($data);
            $p->stage = 'enquiry';
            $auto = $request->integer('auto_branch');
            if ($auto) {
                if (! AutoAssign::branches($user)->contains('id', $auto)) {
                    throw ValidationException::withMessages(['owner_id' => 'Pick a branch from the list.']);
                }
                $owner = AutoAssign::pick($auto);
                if (! $owner) {
                    throw ValidationException::withMessages(['owner_id' => 'No active sales person in that branch.']);
                }
                $p->owner_id = $owner->id;
                $p->branch_id = $owner->branch_id;
            } else {
                $this->assignOwner($p, $user, $request->integer('owner_id') ?: $user->id);
            }
            $p->last_activity_at = now();
            $p->save();
            History::created($p);
            Audit::log('project.created', $p, $auto ? ['auto_assigned' => $p->owner_id] : []);
            if ($p->owner_id !== $user->id) {
                Alerts::assigned($p);
            }

            return $p;
        });

        return redirect()->route('projects.show', $project)->with('status', 'Project created.');
    }

    public function show(Request $request, Project $project)
    {
        $this->authorize('view', $project);
        Recent::push($project);
        $project->load(['client', 'contact', 'consultant', 'owner', 'branch', 'surveyEngineer', 'winningCompetitor', 'shares.user', 'guarantees']);
        $user = $request->user();
        $target = $request->query('to');
        if (! is_string($target) || ! array_key_exists($target, $project->stages())) {
            $target = $project->nextStage();
        }

        return view('projects.show', [
            'p' => $project,
            'target' => $target,
            'missing' => $target ? $project->missingFor($target) : [],
            'activities' => $project->activities()->with('user', 'photos')->limit(50)->get(),
            'tasks' => $project->tasks()->with('assignee')->orderByRaw('done_at is not null')->orderBy('due_on')->get(),
            'quotes' => $project->quotes()->with('items')->get(),
            'documents' => $project->documents()->with('uploader:id,name')->get(),
            'canEdit' => $user->can('update', $project),
            'canShare' => $user->can('share', $project),
            'shareable' => $user->can('share', $project) ? People::shareable($user) : collect(),
            'assignable' => People::assignable($user),
            'competitors' => Client::visibleTo($user)->where('type', 'competitor')->orderBy('name')->get(['id', 'name']),
            'tab' => in_array($request->query('tab'), ['activity', 'details', 'tender', 'quotes', 'tasks', 'documents', 'access'], true) ? $request->query('tab') : 'activity',
        ]);
    }

    public function edit(Request $request, Project $project)
    {
        $this->authorize('update', $project);

        return view('projects.form', $this->formData($request->user(), $project));
    }

    public function update(Request $request, Project $project)
    {
        $user = $request->user();
        $this->authorize('update', $project);
        $data = $this->validated($request, $user, $project);
        if ($data['pipeline'] !== $project->pipeline && $project->stage !== 'enquiry') {
            unset($data['pipeline']); // switching pipeline is only allowed at Enquiry
        }
        DB::transaction(function () use ($project, $data, $user, $request) {
            $project->fill($data);
            $this->guardClosedFigures($project, $user);
            if ($request->filled('owner_id') && (int) $request->input('owner_id') !== $project->owner_id) {
                $this->authorize('reassign', $project);
                $this->assignOwner($project, $user, $request->integer('owner_id'));
            }
            $project->save();
            History::record($project);
            Audit::log('project.updated', $project, ['fields' => array_keys($project->getChanges())]);
        });

        return redirect()->route('projects.show', [$project, 'tab' => 'details'])->with('status', 'Saved.');
    }

    public function destroy(Request $request, Project $project)
    {
        $this->authorize('delete', $project);
        Audit::log('project.deleted', $project, ['name' => $project->name]);
        $project->delete();

        return redirect()->route('projects.index')->with('status', 'Project deleted.');
    }

    /** Fill stage-checklist fields inline from the project page. */
    public function fields(Request $request, Project $project)
    {
        $this->authorize('update', $project);
        $allowed = config('crm.inline_fields');
        $rules = array_intersect_key($this->rules($request->user()), array_flip($allowed));
        $data = $request->validate(array_map(fn ($r) => array_values(array_diff($r, ['required'])), $rules));
        $data = array_intersect_key($data, $request->only($allowed));
        if (isset($data['survey_engineer_id'])) {
            $this->assertAssignable($request->user(), (int) $data['survey_engineer_id'], 'survey_engineer_id');
        }
        $project->fill($data);
        foreach (['go_decision', 'handover_done'] as $b) {
            if ($request->has($b)) {
                $project->{$b} = $request->boolean($b);
            }
        }
        $this->guardClosedFigures($project, $request->user());
        $project->save();
        History::record($project);
        Audit::log('project.updated', $project, ['fields' => array_keys($project->getChanges())]);

        return redirect()->route('projects.show', [$project, 'to' => $request->input('to')])->with('status', 'Saved.');
    }

    public function stage(Request $request, Project $project)
    {
        $this->authorize('update', $project);
        if ($request->boolean('from_board')) {
            // Dropped on the board: if the move needs anything, open the project's checklist instead.
            try {
                return $this->changeStage($request, $project);
            } catch (ValidationException $e) {
                $to = $request->input('stage');
                $to = is_string($to) && array_key_exists($to, $project->stages()) ? $to : null;

                return redirect()->route('projects.show', array_filter([$project, 'to' => $to]))->withErrors($e->errors());
            }
        }

        return $this->changeStage($request, $project);
    }

    private function changeStage(Request $request, Project $project)
    {
        $data = $request->validate([
            'stage' => ['required', Rule::in(array_keys($project->stages()))],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        // A lost project comes back only through Reopen, which returns it to Enquiry (F-25).
        if ($project->stage === 'lost') {
            throw ValidationException::withMessages(['stage' => 'This project is lost. Reopen it first; it goes back to Enquiry.']);
        }
        // A won deal is closed: only the director or admin may move it again (F-10).
        if ($project->stage === 'won' && $data['stage'] !== 'won' && ! $request->user()->isSuper()) {
            throw ValidationException::withMessages(['stage' => 'This project is won. Only the director or admin can reopen it.']);
        }
        $keys = array_keys($project->stages());
        $backward = array_search($data['stage'], $keys, true) < array_search($project->stage, $keys, true);
        if ($backward && blank($data['note'] ?? null) && $project->stage !== 'lost') {
            throw ValidationException::withMessages(['note' => 'Add a short reason for moving the project back.']);
        }
        if (! $backward && $missing = $project->missingFor($data['stage'])) {
            $labels = array_map(fn ($k) => config("crm.field_labels.$k", $k), $missing);
            throw ValidationException::withMessages(['stage' => 'Fill these first: '.implode(', ', $labels).'.']);
        }
        $this->moveTo($project, $data['stage'], $data['note'] ?? null);

        return redirect()->route('projects.show', $project)->with('status', 'Moved to '.$project->stageLabel().'.');
    }

    /** Quick view for the side panel on the Projects list and board. */
    public function peek(Request $request, Project $project)
    {
        $this->authorize('view', $project);
        $project->load(['client:id,name', 'contact:id,name,designation,erased_at', 'owner:id,name']);

        return view('projects.peek', [
            'p' => $project,
            'activities' => $project->activities()->with('user:id,name')->limit(3)->get(),
            'tasks' => $project->tasks()->whereNull('done_at')->with('assignee:id,name')->orderByRaw('due_on is null')->orderBy('due_on')->limit(3)->get(),
        ]);
    }

    /** Managers: reassign many projects, or add the same follow-up to each. */
    public function bulk(Request $request)
    {
        $user = $request->user();
        abort_unless($user->hasPerm('projects.reassign'), 403);
        $data = $request->validate([
            'ids' => ['required', 'array', 'min:1', 'max:100'],
            'ids.*' => ['integer'],
            'action' => ['required', Rule::in(['reassign', 'task'])],
            'owner_id' => ['required_if:action,reassign', 'nullable', 'integer'],
            'title' => ['required_if:action,task', 'nullable', 'string', 'max:200'],
            'due_on' => ['nullable', 'date'],
        ]);
        if ($data['action'] === 'reassign') {
            $this->assertAssignable($user, (int) $data['owner_id'], 'owner_id');
        }
        $projects = Project::visibleTo($user)->whereKey($data['ids'])->when($data['action'] === 'task', fn ($q) => $q->with('owner:id,is_active'))->get();
        $done = 0;
        DB::transaction(function () use ($projects, $data, $user, &$done) {
            foreach ($projects as $p) {
                if ($data['action'] === 'reassign') {
                    if (! $user->can('reassign', $p) || $p->owner_id === (int) $data['owner_id']) {
                        continue;
                    }
                    $this->assignOwner($p, $user, (int) $data['owner_id']);
                    $p->save();
                    History::record($p);
                    Audit::log('project.updated', $p, ['fields' => ['owner_id', 'branch_id'], 'bulk' => true]);
                    if ($p->owner_id !== $user->id) {
                        Alerts::assigned($p);
                    }
                } else {
                    if (! $user->can('update', $p)) {
                        continue;
                    }
                    $t = new Task(['title' => $data['title'], 'due_on' => $data['due_on'] ?? null]);
                    $t->project_id = $p->id;
                    $t->branch_id = $p->branch_id;
                    // A deactivated owner can't act on it, so it lands with the manager (F-30).
                    $t->assignee_id = $p->owner?->is_active ? $p->owner_id : $user->id;
                    $t->created_by = $user->id;
                    $t->save();
                }
                $done++;
            }
        });
        if ($data['action'] === 'task' && $done > 0) {
            Audit::log('task.bulk_created', null, ['count' => $done, 'project_ids' => $projects->pluck('id')->all()]);
        }
        $skipped = count($data['ids']) - $done;

        return redirect()->route('projects.index', ['layout' => 'list', 'select' => 1])
            ->with('status', ($data['action'] === 'reassign' ? "Reassigned $done" : "Added a task to $done").' '.Str::plural('project', $done).'.'.($skipped ? " $skipped skipped." : ''));
    }

    public function lost(Request $request, Project $project)
    {
        $this->authorize('update', $project);
        // A won deal can't be marked lost (then reopened) by a non-super: that would get round
        // the won stage lock (F-10) and the locked figures (C-2).
        if ($project->stage === 'won' && ! $request->user()->isSuper()) {
            throw ValidationException::withMessages(['lost_reason' => 'This project is won. Only the director or admin can change that.']);
        }
        $data = $request->validate([
            'lost_reason' => ['required', Rule::in(config('crm.lost_reasons'))],
            'winning_competitor_id' => ['nullable', 'integer'],
            'l1_rate' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'note' => ['nullable', 'string', 'max:1000'],
        ]);
        People::ensureVisible($request->user(), ['winning_competitor_id' => [Client::class, $data['winning_competitor_id'] ?? null]]);
        $project->fill(collect($data)->except('note')->all());
        $this->moveTo($project, 'lost', $data['note'] ?? null);

        return redirect()->route('projects.show', $project)->with('status', 'Marked as lost.');
    }

    public function reopen(Request $request, Project $project)
    {
        $this->authorize('update', $project);
        abort_unless($project->stage === 'lost', 422);
        $project->lost_reason = null;
        $this->moveTo($project, 'enquiry', 'Reopened');

        return redirect()->route('projects.show', $project)->with('status', 'Project reopened.');
    }

    public function logActivity(Request $request, Project $project)
    {
        $this->authorize('update', $project);
        ActivityLogger::log($request, $project);

        return redirect()->route('projects.show', $project)->with('status', 'Logged.');
    }

    public function share(Request $request, Project $project)
    {
        $user = $request->user();
        $this->authorize('share', $project);
        $data = $request->validate(['user_id' => ['required', 'integer'], 'can_edit' => ['nullable', 'boolean']]);
        $target = People::shareable($user)->firstWhere('id', $data['user_id']);
        if (! $target) {
            throw ValidationException::withMessages(['user_id' => 'You can only share with people in your list.']);
        }
        $share = $project->shares()->firstOrNew(['user_id' => $target->id]);
        $share->can_edit = $request->boolean('can_edit');
        $share->granted_by = $user->id;
        $share->save();
        Audit::log('project.shared', $project, ['with_user_id' => $target->id, 'can_edit' => $share->can_edit]);

        return redirect()->route('projects.show', [$project, 'tab' => 'access'])->with('status', 'Shared with '.$target->name.'.');
    }

    public function unshare(Request $request, Project $project, ProjectShare $share)
    {
        $this->authorize('share', $project);
        abort_unless($share->project_id === $project->id, 404);
        Audit::log('project.unshared', $project, ['with_user_id' => $share->user_id]);
        $share->delete();

        return redirect()->route('projects.show', [$project, 'tab' => 'access'])->with('status', 'Access removed.');
    }

    // ---------------------------------------------------------------------

    private function moveTo(Project $project, string $stage, ?string $note): void
    {
        DB::transaction(function () use ($project, $stage, $note) {
            $from = $project->stageLabel();
            $project->stage = $stage;
            $project->closed_at = in_array($stage, ['won', 'lost'], true) ? now() : null;
            $project->last_activity_at = now();
            $project->save();
            History::record($project);
            $a = $project->activities()->make(['type' => 'stage', 'body' => $from.' → '.$project->stageLabel().($note ? ' · '.$note : '')]);
            $a->user_id = auth()->id();
            $a->save();
            Audit::log('project.stage', $project, ['to' => $stage]);
        });
    }

    /**
     * A won project's figures feed targets and incentives, so after the win only
     * the director or admin may change them (C-2). Other fields stay editable.
     */
    private function guardClosedFigures(Project $project, User $user): void
    {
        if ($project->getOriginal('stage') !== 'won' || $user->isSuper()) {
            return;
        }
        $locked = array_intersect(array_keys($project->getDirty()), config('crm.won_locked_fields'));
        if ($locked) {
            $labels = array_map(fn ($k) => config("crm.field_labels.$k", str_replace('_', ' ', $k)), $locked);
            throw ValidationException::withMessages([reset($locked) => 'This project is won. Only the director or admin can change: '.implode(', ', $labels).'.']);
        }
    }

    private function assignOwner(Project $p, User $actor, int $ownerId): void
    {
        $this->assertAssignable($actor, $ownerId, 'owner_id');
        if ($ownerId !== $actor->id && ! $actor->hasPerm('projects.reassign')) {
            throw ValidationException::withMessages(['owner_id' => 'You can only create projects for yourself.']);
        }
        $owner = User::findOrFail($ownerId);
        $p->owner_id = $owner->id;
        $p->branch_id = $owner->branch_id;
    }

    private function assertAssignable(User $actor, int $id, string $field): void
    {
        if (! People::assignable($actor)->contains('id', $id)) {
            throw ValidationException::withMessages([$field => 'Pick a person from the list.']);
        }
    }

    private function rules(User $user): array
    {
        return [
            'name' => ['required', 'string', 'max:200'],
            'pipeline' => ['required', Rule::in(array_keys(config('crm.pipelines')))],
            'client_id' => ['required', 'integer'],
            'contact_id' => ['nullable', 'integer'],
            'consultant_id' => ['nullable', 'integer'],
            'source' => ['nullable', Rule::in(config('crm.sources'))],
            'requirement_type' => ['nullable', Rule::in(config('crm.requirement_types'))],
            'value' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'expected_close' => ['nullable', 'date'],
            'tender_portal' => ['nullable', Rule::in(config('crm.portals'))],
            'tender_ref' => ['nullable', 'string', 'max:80'],
            'go_decision' => ['nullable', 'boolean'],
            'prebid_date' => ['nullable', 'date'],
            'bid_due' => ['nullable', 'date'],
            'survey_date' => ['nullable', 'date'],
            'survey_engineer_id' => ['nullable', 'integer'],
            'bid_submitted_on' => ['nullable', 'date'],
            'technical_result' => ['nullable', Rule::in(array_keys(config('crm.technical_results')))],
            'clarifications' => ['nullable', 'string', 'max:2000'],
            'l1_position' => ['nullable', Rule::in(config('crm.l1_positions'))],
            'final_value' => ['nullable', 'integer', 'min:0', 'max:99999999999'],
            'loa_number' => ['nullable', 'string', 'max:80'],
            'loa_date' => ['nullable', 'date'],
            'po_number' => ['nullable', 'string', 'max:80'],
            'handover_done' => ['nullable', 'boolean'],
            'forecast_override' => ['nullable', Rule::in(config('crm.forecast_categories'))],
        ];
    }

    private function validated(Request $request, User $user, ?Project $project = null): array
    {
        $request->merge(['value' => $this->digits($request->input('value')), 'final_value' => $this->digits($request->input('final_value'))]);
        $data = $request->validate($this->rules($user) + ['owner_id' => ['nullable', 'integer'], 'auto_branch' => ['nullable', 'integer']]);
        People::ensureVisible($user, [
            'client_id' => [Client::class, $data['client_id'] ?? null],
            'consultant_id' => [Client::class, $data['consultant_id'] ?? null],
            'contact_id' => [Contact::class, $data['contact_id'] ?? null],
        ]);
        if (! empty($data['survey_engineer_id'])) {
            $this->assertAssignable($user, (int) $data['survey_engineer_id'], 'survey_engineer_id');
        }
        $data['go_decision'] = $request->has('go_decision') ? $request->boolean('go_decision') : null;
        $data['handover_done'] = $request->boolean('handover_done');
        unset($data['owner_id'], $data['auto_branch']);

        return $data;
    }

    private function digits(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        $d = preg_replace('/[^\d]/', '', (string) $v);

        return $d === '' ? 'x' : $d; // 'x' fails the integer rule with a clear message
    }

    private function formData(User $user, Project $project): array
    {
        $clients = Client::visibleTo($user)->orderBy('name')->get(['id', 'name', 'type']);

        return [
            'p' => $project,
            'clients' => $clients->where('type', 'client'),
            'consultants' => $clients->where('type', 'consultant'),
            'contacts' => Contact::visibleTo($user)->whereNull('erased_at')->with('client:id,name')->orderBy('name')->get(['id', 'name', 'client_id']),
            'assignable' => People::assignable($user),
            'canReassign' => $user->hasPerm('projects.reassign'),
            'autoBranches' => $project->exists ? collect() : AutoAssign::branches($user),
        ];
    }
}
