<?php

namespace App\Http\Controllers;

use App\Models\AmcContract;
use App\Models\Client;
use App\Models\ServiceTicket;
use App\Support\Audit;
use App\Support\People;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Service complaints and preventive-maintenance (PM) visits. */
class ServiceController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['view' => ['nullable', Rule::in(['open', 'overdue', 'mine', 'done'])], 'kind' => ['nullable', Rule::in(array_keys(ServiceTicket::KINDS))]]);
        $view = $f['view'] ?? 'open';
        $user = $request->user();
        $q = ServiceTicket::visibleTo($user)->with('client:id,name', 'assignee:id,name', 'contract:id,contract_no,site');
        match ($view) {
            'overdue' => $q->whereIn('status', ['open', 'in_progress'])->where('due_at', '<', now()),
            'mine' => $q->whereIn('status', ['open', 'in_progress'])->where('assigned_to', $user->id),
            'done' => $q->whereIn('status', ['resolved', 'closed']),
            default => $q->whereIn('status', ['open', 'in_progress']),
        };
        if (! empty($f['kind'])) {
            $q->where('kind', $f['kind']);
        }
        $view === 'done' ? $q->latest('resolved_at') : $q->orderByRaw("case priority when 'critical' then 0 when 'high' then 1 when 'normal' then 2 else 3 end")->orderBy('due_at');

        return view('service.index', [
            'rows' => $q->paginate(50)->withQueryString(), 'view' => $view, 'kind' => $f['kind'] ?? null,
            'canCreate' => $user->can('create', ServiceTicket::class),
            'overdue' => ServiceTicket::visibleTo($user)->whereIn('status', ['open', 'in_progress'])->where('due_at', '<', now())->count(),
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('create', ServiceTicket::class);
        $t = new ServiceTicket(['kind' => $request->query('kind') === 'pm_visit' ? 'pm_visit' : 'complaint', 'priority' => 'normal']);
        if ($amcId = (int) $request->query('amc_id')) {
            $amc = AmcContract::visibleTo($request->user())->find($amcId);
            $t->amc_contract_id = $amc?->id;
            $t->client_id = $amc?->client_id;
            if ($amc && $t->kind === 'pm_visit') {
                $t->title = 'Preventive maintenance visit · '.$amc->site;
            }
        }
        $t->assigned_to = $request->user()->id;

        return view('service.form', $this->formData($request, $t));
    }

    public function store(Request $request)
    {
        $this->authorize('create', ServiceTicket::class);
        $t = new ServiceTicket;
        $this->fill($request, $t);
        $t->status = 'open';
        $t->owner_id = $request->user()->id;
        $t->branch_id = $request->user()->branch_id ?? $t->client?->branch_id;
        $t->due_at = ServiceTicket::dueFrom($t->priority);
        $t->save();
        Audit::log('service.created', $t, ['priority' => $t->priority]);

        return redirect()->route('service.show', $t)->with('status', 'Ticket #'.$t->id.' opened. Response due '.$t->due_at->format('d M, g:i a').'.');
    }

    public function show(Request $request, ServiceTicket $ticket)
    {
        $this->authorize('view', $ticket);
        $ticket->load('client', 'contract', 'assignee', 'owner');
        $canEdit = $request->user()->can('update', $ticket);

        return view('service.show', ['t' => $ticket, 'canEdit' => $canEdit, 'people' => $canEdit ? People::assignable($request->user()) : collect()]);
    }

    public function edit(Request $request, ServiceTicket $ticket)
    {
        $this->authorize('update', $ticket);

        return view('service.form', $this->formData($request, $ticket));
    }

    public function update(Request $request, ServiceTicket $ticket)
    {
        $this->authorize('update', $ticket);
        $oldPriority = $ticket->priority;
        $this->fill($request, $ticket);
        if ($ticket->priority !== $oldPriority && $ticket->isOpen()) {
            $ticket->due_at = ServiceTicket::dueFrom($ticket->priority, $ticket->created_at);
        }
        $ticket->save();
        Audit::log('service.updated', $ticket, ['fields' => array_keys($ticket->getChanges())]);

        return redirect()->route('service.show', $ticket)->with('status', 'Saved.');
    }

    /** Status change from the ticket page: start, resolve (needs a note), close, reopen. */
    public function status(Request $request, ServiceTicket $ticket)
    {
        $this->authorize('update', $ticket);
        $data = $request->validate([
            'status' => ['required', Rule::in(array_keys(ServiceTicket::STATUS))],
            // A note is needed to resolve or close, unless one is already recorded (F-24).
            'resolution' => ['nullable', 'string', 'max:2000', Rule::requiredIf(fn () => in_array($request->input('status'), ['resolved', 'closed'], true) && blank($ticket->resolution))],
            'assigned_to' => ['nullable', 'integer'],
        ], ['resolution.required' => 'Say what was done before resolving or closing.']);
        if (! empty($data['assigned_to'])) {
            if (! People::assignable($request->user())->contains('id', (int) $data['assigned_to'])) {
                throw ValidationException::withMessages(['assigned_to' => 'Pick someone from the list.']);
            }
            $ticket->assigned_to = (int) $data['assigned_to'];
        }
        $ticket->status = $data['status'];
        if (in_array($data['status'], ['resolved', 'closed'], true)) {
            $ticket->resolved_at ??= now();
            if (filled($data['resolution'] ?? null)) {
                $ticket->resolution = $data['resolution'];
            }
        } else {
            $ticket->resolved_at = null;
        }
        $ticket->save();
        Audit::log('service.status', $ticket, ['status' => $ticket->status]);

        return redirect()->route('service.show', $ticket)->with('status', 'Ticket is now '.strtolower(ServiceTicket::STATUS[$ticket->status]).'.');
    }

    private function formData(Request $request, ServiceTicket $t): array
    {
        $user = $request->user();

        return [
            't' => $t,
            'clients' => Client::visibleTo($user)->where('type', 'client')->orderBy('name')->get(['id', 'name']),
            'contracts' => AmcContract::visibleTo($user)->where('status', 'active')->with('client:id,name')->orderBy('site')->get(),
            'people' => People::assignable($user),
        ];
    }

    private function fill(Request $request, ServiceTicket $t): void
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer'],
            'amc_contract_id' => ['nullable', 'integer'],
            'kind' => ['required', Rule::in(array_keys(ServiceTicket::KINDS))],
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:4000'],
            'priority' => ['required', Rule::in(array_keys(ServiceTicket::PRIORITY))],
            'assigned_to' => ['nullable', 'integer'],
        ]);
        $user = $request->user();
        if (! Client::visibleTo($user)->whereKey((int) $data['client_id'])->exists()) {
            throw ValidationException::withMessages(['client_id' => 'Pick a client from the list.']);
        }
        if (! empty($data['amc_contract_id']) && ! AmcContract::visibleTo($user)->whereKey((int) $data['amc_contract_id'])->where('client_id', (int) $data['client_id'])->exists()) {
            throw ValidationException::withMessages(['amc_contract_id' => 'That AMC belongs to a different client.']);
        }
        if (! empty($data['assigned_to']) && ! People::assignable($user)->contains('id', (int) $data['assigned_to'])) {
            throw ValidationException::withMessages(['assigned_to' => 'Pick someone from the list.']);
        }
        $t->fill(collect($data)->only(['client_id', 'kind', 'title', 'description', 'priority'])->all());
        $t->amc_contract_id = $data['amc_contract_id'] ?? null ?: null;
        $t->assigned_to = $data['assigned_to'] ?? null ?: null;
    }
}
