<?php

namespace App\Http\Controllers;

use App\Models\Project;
use App\Models\Quote;
use App\Support\Audit;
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
            $q = new Quote(['discount_pct' => $latest->discount_pct ?? 0, 'valid_days' => $latest->valid_days ?? 30]);
            $q->project_id = $project->id;
            $q->revision = $latest ? $latest->revision + 1 : 0;
            $q->created_by = $request->user()->id;
            $q->save();
            foreach ($latest?->items ?? [] as $i) {
                $q->items()->create($i->only(['section', 'description', 'make', 'unit', 'qty', 'rate', 'cost', 'gst_pct', 'position']));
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
            'reasons' => $quote->approvalReasons($request->user()->hasPerm('quotes.margin')),
            'canEdit' => $request->user()->can('update', $quote),
            'canApprove' => $request->user()->can('approve', $quote),
            'canSeeMargin' => $request->user()->hasPerm('quotes.margin'),
            'canSend' => $quote->status === 'approved' && $request->user()->can('update', $quote->project),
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
            'items' => ['array', 'max:300'],
            'items.*.id' => ['nullable', 'integer'],
            'items.*.section' => ['required', 'string', 'max:60'],
            'items.*.description' => ['nullable', 'string', 'max:300'],
            'items.*.make' => ['nullable', 'string', 'max:80'],
            'items.*.unit' => ['required', Rule::in(config('crm.units'))],
            'items.*.qty' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'items.*.rate' => ['nullable', 'integer', 'min:0', 'max:9999999999'],
            'items.*.cost' => ['nullable', 'integer', 'min:0', 'max:9999999999'],
            'items.*.gst_pct' => ['required', Rule::in(['0', '5', '12', '18', '28'])],
        ]);
        DB::transaction(function () use ($quote, $data, $canMargin) {
            $old = $quote->items()->get()->keyBy('id');
            $quote->update(collect($data)->only(['discount_pct', 'valid_days', 'notes'])->all());
            $quote->items()->delete();
            $pos = 0;
            foreach ($data['items'] ?? [] as $key => $row) {
                if (blank($row['description'] ?? null)) {
                    continue; // empty spare rows
                }
                // People without margin rights never see cost. Keep the stored cost only when the
                // line is the same item (same id, description, make, unit). Anything else is new and
                // uncosted, which sends the quote to the director (see Quote::approvalReasons).
                $cost = $canMargin ? (int) ($row['cost'] ?? 0) : $this->keptCost($old->get((int) ($row['id'] ?? 0)), $row);
                $quote->items()->create([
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

    private function keptCost(?\App\Models\QuoteItem $prev, array $row): int
    {
        if (! $prev) {
            return 0;
        }
        $same = trim((string) $prev->description) === trim((string) $row['description'])
            && trim((string) $prev->make) === trim((string) ($row['make'] ?? ''))
            && $prev->unit === $row['unit'];

        return $same ? (int) $prev->cost : 0;
    }

    private function timeline(Quote $quote, string $text): void
    {
        $a = $quote->project->activities()->make(['type' => 'approval', 'body' => $text]);
        $a->user_id = auth()->id();
        $a->save();
        $quote->project->forceFill(['last_activity_at' => now()])->save();
    }
}
