<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contact;
use App\Models\DataRequest;
use App\Support\Audit;
use App\Support\Duplicates;
use App\Support\People;
use App\Support\Redactor;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ContactController extends Controller
{
    public function index(Request $request)
    {
        // Search terms come only from a POST body, never the URL (F-8).
        $f = ['q' => $request->isMethod('post') ? mb_substr(trim((string) $request->post('q', '')), 0, 100) : ''];
        $q = Contact::visibleTo($request->user())->whereNull('erased_at')->with('client:id,name');
        if ($f['q'] !== '') {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $f['q']).'%';
            $q->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('designation', 'like', $term));
        }

        $contacts = $f['q'] !== '' ? $q->orderBy('name')->limit(100)->get() : $q->orderBy('name')->paginate(30);

        return view('contacts.index', ['contacts' => $contacts, 'f' => $f]);
    }

    public function create(Request $request)
    {
        $this->authorize('create', Contact::class);

        return view('contacts.form', ['c' => new Contact(['client_id' => $request->integer('client') ?: null, 'collected_on' => today()]), 'clients' => $this->clients($request)]);
    }

    public function store(Request $request)
    {
        $this->authorize('create', Contact::class);
        $data = $this->validated($request);
        Duplicates::guardContact($request->user(), $data, $request->boolean('confirm_duplicate'));
        $c = new Contact($data);
        $c->owner_id = $request->user()->id;
        $c->branch_id = $request->user()->branch_id;
        $c->save();
        Audit::log('contact.created', $c);

        return redirect()->route('contacts.show', $c)->with('status', 'Saved.');
    }

    public function show(Request $request, Contact $contact)
    {
        $this->authorize('view', $contact);
        if ($contact->erased_at) {
            abort(404);
        }
        \App\Support\Recent::push($contact);
        // DPDP: record who opened personal data, once per contact per session (F-11).
        $seen = $request->session()->get('contacts_viewed', []);
        if (! in_array($contact->id, $seen, true)) {
            Audit::log('contact.viewed', $contact);
            $request->session()->put('contacts_viewed', array_slice([...$seen, $contact->id], -500));
        }

        return view('contacts.show', [
            'c' => $contact->load('client', 'owner'),
            'projects' => $contact->projects()->visibleTo($request->user())->get(),
            'canEdit' => $request->user()->can('update', $contact),
            'canErase' => $request->user()->can('erase', $contact),
        ]);
    }

    public function edit(Request $request, Contact $contact)
    {
        $this->authorize('update', $contact);

        return view('contacts.form', ['c' => $contact, 'clients' => $this->clients($request)]);
    }

    public function update(Request $request, Contact $contact)
    {
        $this->authorize('update', $contact);
        $data = $this->validated($request);
        Duplicates::guardContact($request->user(), $data, $request->boolean('confirm_duplicate'), $contact->id);
        $contact->update($data);
        Audit::log('contact.updated', $contact, ['fields' => array_keys($contact->getChanges())]);

        return redirect()->route('contacts.show', $contact)->with('status', 'Saved.');
    }

    /** DPDP: the person withdrew consent. Calls, WhatsApp and email are turned off. */
    public function withdraw(Request $request, Contact $contact)
    {
        $this->authorize('update', $contact);
        // Withdrawal covers WhatsApp too, so that agreement is cleared (F-31).
        $contact->forceFill(['consent_withdrawn_at' => now(), 'whatsapp_consent_at' => null, 'whatsapp_consent_by' => null])->save();
        Audit::log('contact.consent_withdrawn', $contact);

        return back()->with('status', 'Consent withdrawal recorded. Contact actions are now off.');
    }

    /** DPDP (J12): record or remove the contact's agreement to receive WhatsApp messages. */
    public function whatsappConsent(Request $request, Contact $contact)
    {
        $this->authorize('update', $contact);
        $give = $request->boolean('consent');
        abort_if($give && ! $contact->canBeContacted(), 422);
        $contact->forceFill(['whatsapp_consent_at' => $give ? now() : null, 'whatsapp_consent_by' => $give ? $request->user()->id : null])->save();
        Audit::log($give ? 'contact.whatsapp_consent' : 'contact.whatsapp_consent_removed', $contact);

        return back()->with('status', $give ? 'WhatsApp consent recorded. Message templates are now available.' : 'WhatsApp consent removed.');
    }

    /** DPDP erasure: personal fields are wiped; a tombstone row remains. */
    public function erase(Request $request, Contact $contact)
    {
        $this->authorize('erase', $contact);
        $request->validate(['confirm_name' => ['required', 'string']]);
        if (! hash_equals(mb_strtolower(trim($contact->name)), mb_strtolower(trim($request->input('confirm_name'))))) {
            throw ValidationException::withMessages(['confirm_name' => 'Type the contact’s name exactly to confirm.']);
        }
        DB::transaction(function () use ($contact, $request) {
            // Mentions typed into notes, tasks, tickets etc. go too, not just linked rows (C-3).
            $redacted = Redactor::person($contact->name, $contact->phone, $contact->email);
            $contact->forceFill([
                'name' => 'Erased contact #'.$contact->id, 'designation' => null, 'phone' => null, 'email' => null,
                'erased_at' => now(), 'consent_withdrawn_at' => $contact->consent_withdrawn_at ?? now(), 'whatsapp_consent_at' => null, 'whatsapp_consent_by' => null,
            ])->save();
            $contact->activities()->update(['body' => null]);
            $dr = new DataRequest(['kind' => 'erasure', 'due_on' => today(), 'note' => 'Erased from contact page']);
            $dr->contact_id = $contact->id;
            $dr->status = 'closed';
            $dr->closed_at = now();
            $dr->logged_by = $request->user()->id;
            $dr->save();
            Audit::log('contact.erased', $contact, ['redacted_rows' => $redacted]);
        });

        return redirect()->route('contacts.index')->with('status', 'Contact erased.');
    }

    private function clients(Request $request)
    {
        return Client::visibleTo($request->user())->orderBy('name')->get(['id', 'name']);
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'client_id' => ['nullable', 'integer'],
            'name' => ['required', 'string', 'max:120'],
            'designation' => ['nullable', 'string', 'max:120'],
            'phone' => ['nullable', 'string', 'max:20', 'regex:/^\+?[\d\s-]{10,16}$/'],
            'email' => ['nullable', 'email:rfc', 'max:190'],
            'source' => ['required', Rule::in(config('crm.contact_sources'))],
            'purpose' => ['nullable', 'string', 'max:160'],
            'collected_on' => ['nullable', 'date', 'before_or_equal:today'],
        ], ['phone.regex' => 'Enter a 10-digit mobile number, with +91 if you like.']);
        People::ensureVisible($request->user(), ['client_id' => [Client::class, $data['client_id'] ?? null]]);
        if (! empty($data['phone'])) {
            $d = preg_replace('/\D/', '', $data['phone']);
            $data['phone'] = '+'.(strlen($d) === 10 ? '91'.$d : $d);
        }
        $data['purpose'] = ($data['purpose'] ?? null) ?: 'Sales follow-up for HVAC projects';

        return $data;
    }
}
