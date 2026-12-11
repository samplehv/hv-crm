<?php

namespace App\Http\Controllers;

use App\Mail\QuoteMail;
use App\Models\Contact;
use App\Models\Product;
use App\Models\Project;
use App\Models\Quote;
use App\Support\Audit;
use App\Support\QuotePdf;
use Illuminate\Support\Facades\Mail;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class QuoteController extends Controller
{
    /** New revision. Copies the lines of the latest revision so R1 starts from R0. */
    public function store(Request $request, Project $project)
    {
        $this->authorize('update', $project);
        $quote = DB::transaction(function () use ($project, $request) {
            $latest = $project->quotes()->with('items')->first();
            $q = new Quote(['discount_pct' => $latest->discount_pct ?? 0, 'valid_days' => $latest->valid_days ?? 30, 'place_of_supply' => $latest->place_of_supply ?? null]);
            $q->project_id = $project->id;
            $q->revision = $latest ? $latest->revision + 1 : 0;
            $q->created_by = $request->user()->id;
            $q->save();
            foreach ($latest?->items ?? [] as $i) {
                $q->items()->create($i->only(['section', 'description', 'make', 'hsn', 'unit', 'qty', 'rate', 'cost', 'gst_pct', 'position', 'product_id']));
            }
            Audit::log('quote.created', $q, ['project_id' => $project->id]);

            return $q;
        });

        return redirect()->route('quotes.show', $quote)->with('status', $quote->label().' created.');
    }

    public function show(Request $request, Quote $quote)
    {
        $this->authorize('view', $quote);
        $quote->load('items', 'project.client', 'creator', 'decider');

        return view('quotes.show', [
            'q' => $quote,
            't' => $quote->totals(),
            // On a draft, people without margin rights see only the non-secret rules; the margin
            // check runs when they submit, so the banner can't be used to probe hidden costs (F-20).
            'reasons' => $quote->approvalReasons($request->user()->hasPerm('quotes.margin'), $request->user()->hasPerm('quotes.margin') || ! $quote->isEditable()),
            'canEdit' => $request->user()->can('update', $quote),
            'canApprove' => $request->user()->can('approve', $quote),
            'canSeeMargin' => $request->user()->hasPerm('quotes.margin'),
            'canSend' => $quote->status === 'approved' && $request->user()->can('update', $quote->project),
            'canEmail' => $request->user()->can('email', $quote),
            'emailTo' => $this->emailableContacts($request, $quote),
            'products' => $request->user()->can('update', $quote) ? Product::where('active', true)->orderBy('section')->orderBy('name')->get() : collect(),
        ]);
    }

    public function update(Request $request, Quote $quote)
    {
        $this->authorize('update', $quote);
        $canMargin = $request->user()->hasPerm('quotes.margin');
        $data = $request->validate([
            'discount_pct' => ['required', 'numeric', 'min:0', 'max:60'],
            'valid_days' => ['required', 'integer', 'min:1', 'max:180'],
            'notes' => ['nullable', 'string', 'max:2000'],
            'place_of_supply' => ['nullable', Rule::in(config('crm.states'))],
            'items' => ['array', 'max:300'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.product_id' => ['nullable', 'integer'],
            'items.*.hsn' => ['nullable', 'regex:/^\d{4,8}$/'],
            'items.*.section' => ['required', 'string', 'max:60'],
            'items.*.description' => ['nullable', 'string', 'max:300'],
            'items.*.make' => ['nullable', 'string', 'max:80'],
            'items.*.unit' => ['required', Rule::in(config('crm.units'))],
            'items.*.qty' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'items.*.rate' => ['nullable', 'integer', 'min:0', 'max:9999999999'],
            'items.*.cost' => ['nullable', 'integer', 'min:0', 'max:9999999999'],
            'items.*.gst_pct' => ['required', Rule::in(array_map('strval', config('crm.gst_rates')))],
        ]);
        $products = Product::where('active', true)->whereIn('id', collect($data['items'] ?? [])->pluck('product_id')->filter()->map(fn ($v) => (int) $v)->unique())->get()->keyBy('id');
        DB::transaction(function () use ($quote, $data, $canMargin, $products) {
            $old = $quote->items()->get()->keyBy('id');
            $quote->update(collect($data)->only(['discount_pct', 'valid_days', 'notes', 'place_of_supply'])->all());
            $quote->items()->delete();
            $pos = 0;
            foreach ($data['items'] ?? [] as $key => $row) {
                if (blank($row['description'] ?? null)) {
                    continue; // empty spare rows
                }
                // People without margin rights never send cost. An existing line keeps its stored cost
                // (a manager may have set a project-specific one, F-19); only a NEW line picked from the
                // active price list takes the list cost, while it is still that item.
                $product = $products->get((int) ($row['product_id'] ?? 0));
                $product = $product && $this->sameItem($product->name, $product->make, $product->unit, $row) ? $product : null;
                $prev = $old->get((int) ($row['id'] ?? 0));
                if ($canMargin) {
                    $cost = (int) ($row['cost'] ?? 0);
                } elseif ($prev && $this->sameItem($prev->description, $prev->make, $prev->unit, $row)) {
                    $cost = (int) $prev->cost;
                } else {
                    // No matching id (stripped, or the line was removed and re-added): never let that lower
                    // a cost already on this quote for the same item (F-19 re-check).
                    $kept = $old->filter(fn ($o) => ($product && $o->product_id === $product->id) || $this->sameItem($o->description, $o->make, $o->unit, $row))->max('cost');
                    $cost = max($product ? $product->cost : 0, (int) $kept);
                }
                $quote->items()->create([
                    'product_id' => $product?->id, 'hsn' => $row['hsn'] ?? null,
                    'section' => $row['section'], 'description' => $row['description'], 'make' => $row['make'] ?? null,
                    'unit' => $row['unit'], 'qty' => $row['qty'] ?? 0, 'rate' => $row['rate'] ?? 0, 'cost' => $cost,
                    'gst_pct' => $row['gst_pct'], 'position' => $pos++,
                ]);
            }
            Audit::log('quote.updated', $quote);
        });

        return redirect()->route('quotes.show', $quote)->with('status', 'Saved.');
    }

    /** Send for approval, or approve automatically when inside the limits. */
    public function submit(Request $request, Quote $quote)
    {
        $this->authorize('submit', $quote);
        $quote->load('items');
        if ($quote->items->isEmpty()) {
            throw ValidationException::withMessages(['items' => 'Add at least one line first.']);
        }
        // A ₹0 quote can't be approved automatically or pass the stage gate (F-12).
        if ($quote->totals()['taxable'] <= 0) {
            throw ValidationException::withMessages(['items' => 'The quote total is ₹0. Add rates first.']);
        }
        $reasons = $quote->approvalReasons();
        // Someone without margin rights pricing a price-list line below its list rate goes to the director (F-20).
        if (! $request->user()->hasPerm('quotes.margin') && $this->belowListRate($quote)) {
            $reasons[] = 'A price-list item is priced below its list rate';
        }
        $quote->submitted_at = now();
        if ($reasons) {
            $quote->status = 'pending';
            $msg = 'Sent to the director for approval.';
        } else {
            $quote->status = 'approved';
            $quote->decided_at = now();
            $quote->decision_note = 'Within limits, approved automatically';
            $msg = 'Within limits, so it is approved.';
        }
        $quote->save();
        $this->timeline($quote, $reasons ? 'Sent '.$quote->label().' for approval · '.implode('; ', $reasons) : $quote->label().' approved automatically (within limits)');
        Audit::log('quote.submitted', $quote, ['needs_approval' => (bool) $reasons]);

        return redirect()->route('quotes.show', $quote)->with('status', $msg);
    }

    public function decide(Request $request, Quote $quote)
    {
        $this->authorize('approve', $quote);
        $data = $request->validate([
            'decision' => ['required', Rule::in(['approve', 'reject'])],
            'note' => ['required_if:decision,reject', 'nullable', 'string', 'max:500'],
        ], ['note.required_if' => 'Say why it is rejected, so the team can fix it.']);
        $quote->status = $data['decision'] === 'approve' ? 'approved' : 'rejected';
        $quote->decided_by = $request->user()->id;
        $quote->decided_at = now();
        $quote->decision_note = $data['note'] ?? null;
        $quote->save();
        $this->timeline($quote, $quote->label().' '.($quote->status === 'approved' ? 'approved' : 'rejected').' by '.$request->user()->name.($quote->decision_note ? ' · '.$quote->decision_note : ''));
        Audit::log('quote.'.$quote->status, $quote);

        return redirect()->route('approvals')->with('status', $quote->label().' '.$quote->status.'.');
    }

    public function markSent(Request $request, Quote $quote)
    {
        $this->authorize('update', $quote->project);
        abort_unless($quote->status === 'approved', 422);
        $quote->status = 'sent';
        $quote->save();
        $this->timeline($quote, $quote->label().' sent to client');
        Audit::log('quote.sent', $quote);

        return back()->with('status', 'Marked as sent.');
    }

    public function print(Request $request, Quote $quote)
    {
        $this->authorize('view', $quote);
        abort_unless(in_array($quote->status, ['approved', 'sent'], true) || $request->user()->can('update', $quote), 403);
        $quote->load('items', 'project.client', 'project.contact', 'project.owner');
        Audit::log('quote.printed', $quote);

        return view('quotes.print', ['q' => $quote, 't' => $quote->totals()]);
    }

    public function approvals(Request $request)
    {
        $user = $request->user();
        $visible = Project::visibleTo($user)->select('id');
        $pending = Quote::with('project.client', 'creator', 'items')->where('status', 'pending')->whereIn('project_id', $visible)->oldest('submitted_at')->get();
        $recent = Quote::with('project', 'decider')->whereIn('status', ['approved', 'rejected'])->whereNotNull('decided_by')->whereIn('project_id', $visible)->latest('decided_at')->limit(15)->get();

        return view('quotes.approvals', ['pending' => $pending, 'recent' => $recent, 'canApprove' => $user->hasPerm('quotes.approve')]);
    }

    private function belowListRate(Quote $quote): bool
    {
        $rates = Product::whereIn('id', $quote->items->pluck('product_id')->filter())->pluck('rate', 'id');

        return $quote->items->contains(fn ($i) => $i->product_id && isset($rates[$i->product_id]) && $i->rate < $rates[$i->product_id]);
    }

    private function sameItem(?string $description, ?string $make, ?string $unit, array $row): bool
    {
        return trim((string) $description) === trim((string) $row['description'])
            && trim((string) $make) === trim((string) ($row['make'] ?? ''))
            && $unit === $row['unit'];
    }

    /** Contacts of this project's client the user can see, who can be contacted and have an email. */
    private function emailableContacts(Request $request, Quote $quote)
    {
        if (! $request->user()->can('email', $quote)) {
            return collect();
        }

        return Contact::visibleTo($request->user())->where('client_id', $quote->project->client_id)
            ->whereNull('erased_at')->whereNull('consent_withdrawn_at')->whereNotNull('email')->orderBy('name')->get();
    }

    /** The quotation as a PDF file (same rules as print). */
    public function pdf(Request $request, Quote $quote)
    {
        $this->authorize('view', $quote);
        abort_unless(in_array($quote->status, ['approved', 'sent'], true) || $request->user()->can('update', $quote), 403);
        Audit::log('quote.pdf', $quote);

        return response(QuotePdf::render($quote), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.QuotePdf::filename($quote).'"',
        ]);
    }

    /** Email the approved PDF to one of the client's contacts. Marks it sent. */
    public function email(Request $request, Quote $quote)
    {
        $this->authorize('email', $quote);
        $data = $request->validate([
            'contact_id' => ['required', 'integer'],
            'note' => ['nullable', 'string', 'max:1000'],
            'cc_me' => ['nullable', 'boolean'],
        ]);
        $contact = $this->emailableContacts($request, $quote)->firstWhere('id', (int) $data['contact_id']);
        if (! $contact || ! $contact->canBeContacted()) {
            throw ValidationException::withMessages(['contact_id' => 'Pick a contact of this client who has an email and has not withdrawn consent.']);
        }
        $user = $request->user();
        $mail = Mail::to($contact->email, $contact->name);
        if ($request->boolean('cc_me')) {
            $mail->cc($user->email, $user->name);
        }
        $mail->send(new QuoteMail($quote, $user, $contact->name, $data['note'] ?? null));

        $quote->forceFill(['status' => 'sent', 'emailed_at' => now(), 'emailed_contact_id' => $contact->id])->save();
        // No contact name in the timeline: it would survive a DPDP erasure (F-21). The quote links the contact.
        $this->timeline($quote, $quote->label().' emailed to the client contact');
        Audit::log('quote.emailed', $quote, ['contact_id' => $contact->id, 'cc_sender' => $request->boolean('cc_me')]);

        return redirect()->route('quotes.show', $quote)->with('status', 'Quote emailed and marked as sent.'); // no personal data in toasts (F-31)
    }

    private function timeline(Quote $quote, string $text): void
    {
        $a = $quote->project->activities()->make(['type' => 'approval', 'body' => $text]);
        $a->user_id = auth()->id();
        $a->save();
        $quote->project->forceFill(['last_activity_at' => now()])->save();
    }
}
