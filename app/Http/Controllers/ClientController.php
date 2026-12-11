<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Support\Audit;
use App\Support\Duplicates;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class ClientController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['type' => ['nullable', Rule::in(array_keys(Client::TYPES))], 'q' => ['nullable', 'string', 'max:100']]);
        $user = $request->user();
        // Counts only what this person can see, so shared clients don't leak other branches' work (F-7).
        $q = Client::visibleTo($user)->withCount([
            'projects' => fn ($p) => $p->visibleTo($user),
            'contacts' => fn ($c) => $c->visibleTo($user)->whereNull('erased_at'),
        ]);
        $q->where('type', $f['type'] ?? 'client');
        if (! empty($f['q'])) {
            $q->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $f['q']).'%');
        }

        return view('clients.index', ['clients' => $q->orderBy('name')->paginate(30)->withQueryString(), 'type' => $f['type'] ?? 'client', 'f' => $f]);
    }

    public function create(Request $request)
    {
        $this->authorize('create', Client::class);

        return view('clients.form', ['c' => new Client(['type' => $request->query('type', 'client')])]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Client::class);
        $data = $this->validated($request);
        Duplicates::guardClient($request->user(), $data, $request->boolean('confirm_duplicate'));
        $c = new Client($data);
        $c->owner_id = $request->user()->id;
        $c->branch_id = $request->user()->branch_id;
        $c->save();
        Audit::log('client.created', $c);

        return redirect()->route('clients.show', $c)->with('status', 'Saved.');
    }

    public function show(Request $request, Client $client)
    {
        $this->authorize('view', $client);
        \App\Support\Recent::push($client);
        $user = $request->user();
        $projects = $client->type === 'consultant' ? $client->specified() : ($client->type === 'competitor' ? $client->wins() : $client->projects());
        $projects = $projects->visibleTo($user)->with('owner:id,name')->latest()->get();
        $closed = $projects->whereIn('stage', ['won', 'lost']);

        return view('clients.show', [
            'c' => $client,
            'projects' => $projects,
            'contacts' => $client->contacts()->visibleTo($user)->whereNull('erased_at')->get(),
            'winRate' => $closed->count() ? round($closed->where('stage', 'won')->count() / $closed->count() * 100) : null,
            'canEdit' => $user->can('update', $client),
        ]);
    }

    public function edit(Client $client)
    {
        $this->authorize('update', $client);

        return view('clients.form', ['c' => $client]);
    }

    public function update(Request $request, Client $client)
    {
        $this->authorize('update', $client);
        $data = $this->validated($request);
        Duplicates::guardClient($request->user(), $data, $request->boolean('confirm_duplicate'), $client->id);
        $client->update($data);
        Audit::log('client.updated', $client, ['fields' => array_keys($client->getChanges())]);

        return redirect()->route('clients.show', $client)->with('status', 'Saved.');
    }

    private function validated(Request $request): array
    {
        $request->merge(['gstin' => $request->filled('gstin') ? strtoupper(trim($request->input('gstin'))) : null]);

        return $request->validate([
            'name' => ['required', 'string', 'max:160'],
            'type' => ['required', Rule::in(array_keys(Client::TYPES))],
            'sector' => ['nullable', Rule::in(config('crm.sectors'))],
            'city' => ['nullable', 'string', 'max:80'],
            'gstin' => ['nullable', 'regex:/^\d{2}[A-Z]{5}\d{4}[A-Z][A-Z\d]Z[A-Z\d]$/'],
            'address' => ['nullable', 'string', 'max:300'],
        ], ['gstin.regex' => 'Enter a 15-character GSTIN, for example 07AAACH1234A1Z5.']);
    }
}
