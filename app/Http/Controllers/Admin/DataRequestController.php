<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Contact;
use App\Models\DataRequest;
use App\Support\Audit;
use Illuminate\Http\Request;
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

    public function close(DataRequest $dataRequest)
    {
        $dataRequest->forceFill(['status' => 'closed', 'closed_at' => now()])->save();
        Audit::log('data_request.closed', $dataRequest);

        return back()->with('status', 'Closed.');
    }
}
