<?php

namespace Tests\Feature;

use App\Mail\QuoteMail;
use App\Models\Alert;
use App\Models\AmcContract;
use App\Models\Product;
use App\Models\Quote;
use App\Models\ServiceTicket;
use App\Support\Alerts;
use App\Support\Money;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** B8: price list, quote PDF + GST + email, AMC contracts, service tickets. */
class AfterSalesQuotesTest extends TestCase
{
    private function product(): Product
    {
        $p = new Product(['name' => 'VRF outdoor 22 HP', 'make' => 'Make A', 'section' => 'Outdoor units', 'unit' => 'Nos', 'hsn' => '8415', 'gst_pct' => 18, 'rate' => 780000, 'active' => true]);
        $p->cost = 640000;
        $p->save();

        return $p;
    }

    private function draftQuote(array $rows, array $extra = []): Quote
    {
        $this->as($this->engA)->post(route('quotes.store', $this->projA))->assertRedirect();
        $q = $this->projA->quotes()->first();
        $this->as($this->engA)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30, 'items' => $rows] + $extra)->assertSessionHasNoErrors();

        return $q->fresh();
    }

    private function approvedQuote(array $extra = []): Quote
    {
        $p = $this->product();
        $q = $this->draftQuote(['n1' => ['product_id' => $p->id, 'section' => 'Outdoor units', 'description' => $p->name, 'make' => $p->make, 'hsn' => '8415', 'unit' => 'Nos', 'qty' => '1', 'rate' => '780000', 'gst_pct' => '18']], $extra);
        $q->forceFill(['status' => 'approved', 'decided_at' => now()])->save();

        return $q->fresh();
    }

    // ---------- Price list ----------

    public function test_price_list_is_readable_by_all_but_cost_and_edits_are_restricted(): void
    {
        $p = $this->product();
        $this->as($this->engA)->get(route('products.index'))->assertOk()->assertSee('VRF outdoor 22 HP')->assertDontSee('6,40,000');
        $this->as($this->mgrDelhi)->get(route('products.index'))->assertSee('6,40,000');
        $this->as($this->engA)->get(route('products.create'))->assertForbidden();
        $this->as($this->engA)->put(route('products.update', $p), ['name' => 'x'])->assertForbidden();
        $this->as($this->admin)->post(route('products.store'), ['name' => 'Cassette 2 TR', 'section' => 'Indoor units', 'unit' => 'Nos', 'hsn' => '8415', 'gst_pct' => '18', 'rate' => '68,000', 'cost' => '55000', 'active' => '1'])->assertRedirect();
        $this->assertSame(55000, Product::where('name', 'Cassette 2 TR')->first()->cost);
        $this->as($this->admin)->post(route('products.store'), ['name' => 'Bad', 'section' => 'Indoor units', 'unit' => 'Nos', 'hsn' => '84A5', 'gst_pct' => '18', 'rate' => '1'])->assertSessionHasErrors('hsn');
    }

    public function test_price_list_line_carries_list_cost_only_while_unchanged(): void
    {
        $p = $this->product();
        $base = ['product_id' => $p->id, 'section' => 'Outdoor units', 'make' => 'Make A', 'unit' => 'Nos', 'qty' => '1', 'rate' => '780000', 'gst_pct' => '18', 'cost' => '1'];
        $q = $this->draftQuote(['n1' => $base + ['description' => $p->name]]);
        $this->assertSame(640000, $q->items->first()->cost); // engineer's own cost input ignored, list cost used
        $this->assertSame($p->id, $q->items->first()->product_id);
        $this->assertSame([], array_filter($q->approvalReasons(true), fn ($r) => str_contains($r, 'Cost missing')));

        $this->as($this->engA)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30, 'items' => ['n1' => $base + ['description' => 'Something else entirely']]]);
        $this->assertSame(0, $q->fresh()->items->first()->cost);
        $this->assertNull($q->fresh()->items->first()->product_id);
    }

    // ---------- GST, words, PDF ----------

    public function test_gst_breakup_and_place_of_supply(): void
    {
        $q = $this->approvedQuote();
        $this->assertFalse($q->isInterState());
        $this->assertSame([['rate' => 18.0, 'taxable' => 780000, 'tax' => 140400]], $q->gstBreakup());
        $q->place_of_supply = 'Haryana';
        $this->assertTrue($q->isInterState());
        $this->assertSame('Rupees Nine Lakh Twenty Thousand Four Hundred Only', Money::words(920400));
    }

    public function test_quote_pdf_download_follows_quote_access(): void
    {
        $q = $this->approvedQuote();
        $res = $this->as($this->engA)->get(route('quotes.pdf', $q));
        $res->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $res->getContent());
        $this->as($this->engN)->get(route('quotes.pdf', $q))->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['action' => 'quote.pdf']);
    }

    // ---------- Email ----------

    public function test_approved_quote_is_emailed_to_a_client_contact(): void
    {
        Mail::fake();
        $c = $this->makeContact('Ravi Kumar', $this->engA, $this->client);
        $c->forceFill(['email' => 'ravi@client.example'])->save();
        $q = $this->approvedQuote();
        $this->as($this->engA)->post(route('quotes.email', $q), ['contact_id' => $c->id, 'cc_me' => '1', 'note' => 'As discussed.'])->assertRedirect();
        Mail::assertSent(QuoteMail::class, fn ($m) => $m->hasTo('ravi@client.example') && $m->hasCc($this->engA->email) && count($m->attachments()) === 1);
        $q->refresh();
        $this->assertSame('sent', $q->status);
        $this->assertSame($c->id, $q->emailed_contact_id);
        $this->assertDatabaseHas('audit_logs', ['action' => 'quote.emailed']);
    }

    public function test_quote_email_rules(): void
    {
        Mail::fake();
        $other = $this->makeContact('Other Client Person', $this->engN, $this->clientNoida);
        $other->forceFill(['email' => 'x@other.example'])->save();
        $withdrawn = $this->makeContact('Withdrawn Person', $this->engA, $this->client);
        $withdrawn->forceFill(['email' => 'w@client.example', 'consent_withdrawn_at' => now()])->save();
        $ok = $this->makeContact('Fine Person', $this->engA, $this->client);
        $ok->forceFill(['email' => 'ok@client.example'])->save();

        $draft = $this->draftQuote(['n1' => ['section' => 'General', 'description' => 'Item', 'unit' => 'Nos', 'qty' => '1', 'rate' => '100', 'gst_pct' => '18']]);
        $this->as($this->engA)->post(route('quotes.email', $draft), ['contact_id' => $ok->id])->assertForbidden(); // not approved
        $draft->forceFill(['status' => 'approved'])->save();
        $this->as($this->engA)->post(route('quotes.email', $draft), ['contact_id' => $other->id])->assertSessionHasErrors('contact_id');
        $this->as($this->engA)->post(route('quotes.email', $draft), ['contact_id' => $withdrawn->id])->assertSessionHasErrors('contact_id');
        $this->as($this->engN)->post(route('quotes.email', $draft), ['contact_id' => $ok->id])->assertForbidden();
        Mail::assertNothingSent();
    }

    // ---------- AMC ----------

    private function amc(array $attrs = []): AmcContract
    {
        $this->as($this->engA)->post(route('amc.store'), $attrs + ['client_id' => $this->client->id, 'site' => 'OPD block', 'kind' => 'comprehensive',
            'start_on' => today()->subMonths(11)->toDateString(), 'end_on' => today()->addDays(30)->toDateString(), 'value' => '2.4 L', 'visits_per_year' => 4])->assertSessionHasNoErrors();

        return AmcContract::latest('id')->first();
    }

    public function test_amc_visibility_and_renewal(): void
    {
        $a = $this->amc();
        $this->assertSame(240000, $a->value);
        $this->as($this->mgrDelhi)->get(route('amc.show', $a))->assertOk();
        $this->as($this->engN)->get(route('amc.show', $a))->assertForbidden();
        $this->as($this->engN)->get(route('amc.index'))->assertDontSee('OPD block');
        $this->as($this->engN)->post(route('amc.store'), ['client_id' => $this->client->id, 'site' => 'x', 'kind' => 'comprehensive', 'start_on' => '2026-01-01', 'end_on' => '2026-12-31', 'value' => '1', 'visits_per_year' => 1])
            ->assertSessionHasErrors('client_id');

        $this->as($this->engA)->post(route('amc.renew', $a), ['value' => '2.6 L'])->assertRedirect();
        $new = AmcContract::where('renewed_from_id', $a->id)->first();
        $this->assertSame('renewed', $a->fresh()->status);
        $this->assertSame(260000, $new->value);
        $this->assertSame($a->end_on->copy()->addDay()->toDateString(), $new->start_on->toDateString());
        $this->as($this->engA)->post(route('amc.renew', $a), ['value' => '1 L'])->assertStatus(422);
    }

    public function test_amc_renewal_alert_goes_to_owner_and_branch_manager(): void
    {
        Mail::fake();
        $a = $this->amc();
        Alerts::generate();
        foreach ([$this->engA, $this->mgrDelhi] as $u) {
            $this->assertDatabaseHas('alerts', ['user_id' => $u->id, 'kind' => 'amc_renewal', 'link' => '/amc/'.$a->id]);
        }
        $this->assertDatabaseMissing('alerts', ['user_id' => $this->mgrNoida->id, 'kind' => 'amc_renewal']);
        $alert = Alert::where('user_id', $this->engA->id)->where('kind', 'amc_renewal')->first();
        $this->as($this->engA)->post(route('alerts.open', $alert))->assertRedirect('/amc/'.$a->id);
    }

    // ---------- Service tickets ----------

    public function test_ticket_lifecycle_and_rules(): void
    {
        Mail::fake();
        $a = $this->amc();
        // An engineer can only assign to themselves; the branch manager can assign anyone in the branch.
        $this->as($this->engA)->post(route('service.store'), ['client_id' => $this->client->id, 'kind' => 'complaint', 'title' => 'x', 'priority' => 'low', 'assigned_to' => $this->engB->id])->assertSessionHasErrors();
        $this->as($this->mgrDelhi)->post(route('service.store'), ['client_id' => $this->client->id, 'amc_contract_id' => $a->id, 'kind' => 'complaint', 'title' => 'Chiller tripping', 'priority' => 'critical', 'assigned_to' => $this->engB->id])->assertSessionHasNoErrors();
        $t = ServiceTicket::latest('id')->first();
        $this->assertEqualsWithDelta(now()->addHours(4)->timestamp, $t->due_at->timestamp, 5);
        $this->as($this->engB)->get(route('service.show', $t))->assertOk(); // assignee sees it
        $this->as($this->engN)->get(route('service.show', $t))->assertForbidden();

        // Wrong AMC for the client, and an assignee outside scope, are refused.
        $this->as($this->engA)->post(route('service.store'), ['client_id' => $this->clientNoida->id, 'amc_contract_id' => $a->id, 'kind' => 'complaint', 'title' => 'x', 'priority' => 'low'])->assertSessionHasErrors();
        $this->as($this->mgrDelhi)->post(route('service.status', $t), ['status' => 'in_progress', 'assigned_to' => $this->engN->id])->assertSessionHasErrors('assigned_to');

        // Resolving needs a note.
        $this->as($this->engB)->post(route('service.status', $t), ['status' => 'resolved'])->assertSessionHasErrors('resolution');
        $this->as($this->engB)->post(route('service.status', $t), ['status' => 'resolved', 'resolution' => 'Reset HP switch, cleaned condenser'])->assertRedirect();
        $this->assertNotNull($t->fresh()->resolved_at);
        $this->assertDatabaseHas('audit_logs', ['action' => 'service.status']);
    }

    public function test_overdue_ticket_alerts_assignee_and_pm_visits_count(): void
    {
        Mail::fake();
        $a = $this->amc();
        $t = new ServiceTicket(['client_id' => $this->client->id, 'amc_contract_id' => $a->id, 'kind' => 'complaint', 'title' => 'No cooling', 'priority' => 'critical']);
        $t->forceFill(['status' => 'open', 'owner_id' => $this->engA->id, 'branch_id' => $this->delhi->id, 'assigned_to' => $this->engB->id, 'due_at' => now()->subHour()])->save();
        $pm = new ServiceTicket(['client_id' => $this->client->id, 'amc_contract_id' => $a->id, 'kind' => 'pm_visit', 'title' => 'PM', 'priority' => 'normal']);
        $pm->forceFill(['status' => 'resolved', 'owner_id' => $this->engA->id, 'branch_id' => $this->delhi->id, 'due_at' => now()->addDay(), 'resolved_at' => now()])->save();

        Alerts::generate();
        $this->assertDatabaseHas('alerts', ['user_id' => $this->engB->id, 'kind' => 'service_overdue', 'urgent' => true]);
        $this->assertSame(1, $a->visitProgress()['done']);
        $this->as($this->engA)->get(route('service.index', ['view' => 'overdue']))->assertSee('No cooling');
    }
}
