<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\DataRequest;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** DPDP Act: log of access, correction, erasure and withdrawal requests with due dates. */
class DataRequestController extends Controller
{
    public function index()
    {
        return view('admin.data-requests', [
            'rows' => DataRequest::with('contact:id,name,erased_at', 'logger:id,name')->orderByRaw('closed_at is not null')->orderBy('due_on')->get(),
            'contacts' => Contact::whereNull('erased_at')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $data = $request->validate([
            'contact_id' => ['nullable', 'integer', 'exists:contacts,id'],
            'kind' => ['required', Rule::in(array_keys(DataRequest::KINDS))],
            'note' => ['nullable', 'string', 'max:500'],
        ]);
        $dr = new DataRequest(['kind' => $data['kind'], 'note' => $data['note'] ?? null, 'due_on' => today()->addDays(30)]);
        $dr->contact_id = $data['contact_id'] ?? null;
        $dr->logged_by = $request->user()->id;
        $dr->save();
        Audit::log('data_request.created', $dr, ['kind' => $dr->kind]);

        return back()->with('status', 'Request logged. It is due in 30 days.');
    }

    /**
     * DPDP Act s.11 (right to access): everything the CRM holds about one person,
     * as a JSON download for the admin to send them. Admin/director only, audited,
     * and logged as a closed "Access" request (F-31).
     */
    public function export(Request $request, Contact $contact)
    {
        abort_if($contact->erased_at, 404);
        $contact->load(['client:id,name', 'projects:id,contact_id,name,pipeline,stage,created_at', 'activities' => fn ($q) => $q->select('id', 'contact_id', 'project_id', 'type', 'outcome', 'body', 'created_at')]);

        $data = [
            'exported_at' => now()->toIso8601String(),
            'data_fiduciary' => config('crm.company.legal_name'),
            'person' => [
                'name' => $contact->name, 'designation' => $contact->designation,
                'phone' => $contact->phone, 'email' => $contact->email,
                'organisation' => $contact->client?->name,
            ],
            'source_and_consent' => [
                'source' => $contact->source, 'purpose' => $contact->purpose,
                'collected_on' => $contact->collected_on?->toDateString(),
                'consent_withdrawn_at' => $contact->consent_withdrawn_at?->toIso8601String(),
                'whatsapp_consent_at' => $contact->whatsapp_consent_at?->toIso8601String(),
            ],
            'projects' => $contact->projects->map(fn ($p) => ['name' => $p->name, 'stage' => $p->stageLabel(), 'since' => $p->created_at?->toDateString()])->values(),
            'interactions' => $contact->activities->map(fn ($a) => ['date' => $a->created_at?->toIso8601String(), 'type' => $a->type, 'outcome' => $a->outcome, 'note' => $a->body])->values(),
        ];

        DB::transaction(function () use ($contact, $request) {
            // Close the open access request for this person, or log one as done.
            $dr = DataRequest::where('contact_id', $contact->id)->where('kind', 'access')->where('status', '!=', 'closed')->oldest('id')->first();
            if (! $dr) {
                $dr = new DataRequest(['kind' => 'access', 'due_on' => today(), 'note' => 'Data exported']);
                $dr->contact_id = $contact->id;
                $dr->logged_by = $request->user()->id;
            }
            $dr->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
            Audit::log('contact.data_exported', $contact);
        });

        return response()->streamDownload(
            fn () => print(json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)),
            'personal-data-contact-'.$contact->id.'.json',
            ['Content-Type' => 'application/octet-stream', 'Cache-Control' => 'no-store'],
        );
    }

    public function close(DataRequest $dataRequest)
    {
        $dataRequest->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        Audit::log('data_request.closed', $dataRequest);

        return back()->with('status', 'Closed.');
    }
}
