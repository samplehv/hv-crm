<?php

namespace App\Http\Controllers;

use App\Models\AmcContract;
use App\Models\Client;
use App\Models\Project;
use App\Support\Audit;
use App\Support\Importer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Annual maintenance contracts (after-sales). */
class AmcController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['status' => ['nullable', Rule::in(['active', 'expiring', 'expired', 'renewed', 'cancelled'])]]);
        $status = $f['status'] ?? 'active';
        $q = AmcContract::visibleTo($request->user())->with('client:id,name', 'owner:id,name');
        if ($status === 'expiring') {
            $q->where('status', 'active')->where('end_on', '<=', today()->addDays(60));
        } else {
            $q->where('status', $status);
        }

        return view('amc.index', [
            'rows' => $q->orderBy('end_on')->paginate(50)->withQueryString(), 'status' => $status,
            'canCreate' => $request->user()->can('create', AmcContract::class),
            'value' => AmcContract::visibleTo($request->user())->where('status', 'active')->sum('value'),
        ]);
    }

    public function create(Request $request)
    {
        $this->authorize('create', AmcContract::class);
        $a = new AmcContract(['start_on' => today(), 'end_on' => today()->addYear()->subDay(), 'visits_per_year' => 4, 'kind' => 'comprehensive']);
        $a->client_id = (int) $request->query('client_id') ?: null;
        $a->project_id = (int) $request->query('project_id') ?: null;
        if ($a->project_id && ($p = Project::visibleTo($request->user())->find($a->project_id))) {
            $a->client_id = $p->client_id;
            $a->site = $p->name;
        }

        return view('amc.form', $this->formData($request, $a));
    }

    public function store(Request $request)
    {
        $this->authorize('create', AmcContract::class);
        $a = new AmcContract;
        $this->fill($request, $a);
        $a->owner_id = $request->user()->id;
        $a->branch_id = $request->user()->branch_id ?? $a->client?->branch_id;
        $a->status = 'active';
        $a->save();
        Audit::log('amc.created', $a);

        return redirect()->route('amc.show', $a)->with('status', 'AMC saved.');
    }

    public function show(Request $request, AmcContract $amc)
    {
        $this->authorize('view', $amc);
        $amc->load('client', 'project', 'owner', 'renewedFrom');

        return view('amc.show', [
            'a' => $amc, 'tickets' => $amc->tickets()->visibleTo($request->user())->with('assignee:id,name')->limit(50)->get(),
            'visits' => $amc->visitProgress(), 'canEdit' => $request->user()->can('update', $amc),
            'renewal' => AmcContract::visibleTo($request->user())->where('renewed_from_id', $amc->id)->first(),
        ]);
    }

    public function edit(Request $request, AmcContract $amc)
    {
        $this->authorize('update', $amc);

        return view('amc.form', $this->formData($request, $amc));
    }

    public function update(Request $request, AmcContract $amc)
    {
        $this->authorize('update', $amc);
        $this->fill($request, $amc);
        $status = $request->validate(['status' => ['required', Rule::in(['active', 'expired', 'cancelled'])]])['status'];
        if ($amc->status !== 'renewed') {
            $amc->status = $status;
        }
        $amc->save();
        Audit::log('amc.updated', $amc, ['fields' => array_keys($amc->getChanges())]);

        return redirect()->route('amc.show', $amc)->with('status', 'Saved.');
    }

    /** New contract for the next year; the old one is marked renewed. */
    public function renew(Request $request, AmcContract $amc)
    {
        $this->authorize('update', $amc);
        abort_if($amc->status === 'renewed' || $amc->status === 'cancelled', 422);
        $data = $request->validate(['value' => ['required', 'string', 'max:20']]);
        $value = Importer::money($data['value']);
        if ($value === null) {
            throw ValidationException::withMessages(['value' => 'Enter the renewal value in rupees, e.g. 2.4 L.']);
        }
        $new = DB::transaction(function () use ($amc, $value, $request) {
            // Re-check under a row lock so a double click can't create two renewals (F-22).
            $amc = AmcContract::whereKey($amc->id)->lockForUpdate()->first();
            abort_if($amc->status === 'renewed' || $amc->status === 'cancelled', 422);
            $n = $amc->replicate(['status', 'renewed_from_id', 'created_at', 'updated_at']);
            $n->start_on = $amc->end_on->copy()->addDay();
            $n->end_on = $amc->end_on->copy()->addYear();
            $n->value = $value;
            $n->status = 'active';
            $n->renewed_from_id = $amc->id;
            $n->owner_id = $amc->owner_id;
            $n->branch_id = $amc->branch_id;
            $n->save();
            $amc->forceFill(['status' => 'renewed'])->save();
            Audit::log('amc.renewed', $n, ['from' => $amc->id, 'by' => $request->user()->id]);

            return $n;
        });

        return redirect()->route('amc.show', $new)->with('status', 'Renewed until '.$new->end_on->format('d M Y').'.');
    }

    private function formData(Request $request, AmcContract $a): array
    {
        $user = $request->user();

        return [
            'a' => $a,
            'clients' => Client::visibleTo($user)->where('type', 'client')->orderBy('name')->get(['id', 'name']),
            'projects' => Project::visibleTo($user)->where('stage', 'won')->orderBy('name')->get(['id', 'name', 'client_id']),
        ];
    }

    private function fill(Request $request, AmcContract $a): void
    {
        $data = $request->validate([
            'client_id' => ['required', 'integer'],
            'project_id' => ['nullable', 'integer'],
            'contract_no' => ['nullable', 'string', 'max:60'],
            'site' => ['required', 'string', 'max:200'],
            'equipment' => ['nullable', 'string', 'max:500'],
            'kind' => ['required', Rule::in(array_keys(AmcContract::KINDS))],
            'start_on' => ['required', 'date'],
            'end_on' => ['required', 'date', 'after:start_on'],
            'value' => ['required', 'string', 'max:20'],
            'visits_per_year' => ['required', 'integer', 'min:0', 'max:52'],
            'notes' => ['nullable', 'string', 'max:2000'],
        ], ['end_on.after' => 'The end date must be after the start date.']);
        $user = $request->user();
        if (! Client::visibleTo($user)->whereKey((int) $data['client_id'])->exists()) {
            throw ValidationException::withMessages(['client_id' => 'Pick a client from the list.']);
        }
        if (! empty($data['project_id']) && ! Project::visibleTo($user)->whereKey((int) $data['project_id'])->where('client_id', (int) $data['client_id'])->exists()) {
            throw ValidationException::withMessages(['project_id' => 'Pick a project of this client.']);
        }
        $value = Importer::money($data['value']);
        if ($value === null) {
            throw ValidationException::withMessages(['value' => 'Enter the contract value in rupees, e.g. 2.4 L.']);
        }
        $a->fill(collect($data)->except('value')->all());
        $a->project_id = $data['project_id'] ?? null ?: null;
        $a->value = $value;
    }
}
