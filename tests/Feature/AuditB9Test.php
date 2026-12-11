<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Alert;
use App\Models\AmcContract;
use App\Models\Product;
use App\Models\Quote;
use App\Models\ServiceTicket;
use App\Support\Importer;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/** Regression tests for Antigravity findings F-19 to F-24 (batch B9). */
class AuditB9Test extends TestCase
{
    private function product(bool $active = true): Product
    {
        $p = new Product(['name' => 'Cassette 2 TR', 'make' => 'Make A', 'section' => 'Indoor units', 'unit' => 'Nos', 'hsn' => '8415', 'gst_pct' => 18, 'rate' => 100000, 'active' => $active]);
        $p->cost = 80000;
        $p->save();

        return $p;
    }

    private function line(Product $p, array $extra = []): array
    {
        return $extra + ['product_id' => $p->id, 'section' => 'Indoor units', 'description' => $p->name, 'make' => $p->make, 'unit' => 'Nos', 'qty' => '1', 'rate' => '100000', 'gst_pct' => '18'];
    }

    private function save(Quote $q, $user, array $rows): Quote
    {
        $this->as($user)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30, 'items' => $rows])->assertSessionHasNoErrors();

        return $q->fresh();
    }

    private function newQuote(): Quote
    {
        $this->as($this->engA)->post(route('quotes.store', $this->projA));

        return $this->projA->quotes()->first();
    }

    // F-19
    public function test_engineer_save_keeps_a_managers_custom_cost_and_inactive_items_carry_no_cost(): void
    {
        $p = $this->product();
        $q = $this->newQuote();
        $q = $this->save($q, $this->mgrDelhi, ['n1' => $this->line($p, ['cost' => '95000'])]);
        $item = $q->items->first();
        $this->assertSame(95000, $item->cost);
        $q = $this->save($q, $this->engA, [$item->id => $this->line($p, ['id' => $item->id])]);
        $this->assertSame(95000, $q->items->first()->cost);

        // An inactive price-list item (a different item from the one already on the quote) carries no cost.
        $old = $this->product(false);
        $old->forceFill(['name' => 'Cassette 3 TR'])->save();
        $q = $this->save($q, $this->engA, ['n2' => $this->line($old)]);
        $this->assertSame(0, $q->items->first()->cost);
        $this->assertNull($q->items->first()->product_id);
    }

    // F-20
    public function test_draft_banner_does_not_reveal_margin_and_below_list_rate_goes_to_director(): void
    {
        $p = $this->product();
        $q = $this->newQuote();
        $q = $this->save($q, $this->engA, ['n1' => $this->line($p, ['rate' => '85000'])]); // margin about 6%
        $this->as($this->engA)->get(route('quotes.show', $q))->assertOk()->assertDontSee('pricing review')->assertDontSee('Finalise (within limits)', false);
        $this->as($this->engA)->post(route('quotes.submit', $q))->assertRedirect();
        $this->assertSame('pending', $q->fresh()->status);

        // Above cost (good margin) but below list rate: still the director.
        $this->projB->forceFill(['owner_id' => $this->engA->id])->save();
        $this->as($this->engA)->post(route('quotes.store', $this->projB));
        $q2 = $this->projB->quotes()->first();
        $q2 = $this->save($q2, $this->engA, ['n1' => $this->line($p, ['rate' => '99000'])]);
        $this->as($this->engA)->post(route('quotes.submit', $q2));
        $this->assertSame('pending', $q2->fresh()->status);
        $this->assertDatabaseHas('activities', ['project_id' => $this->projB->id, 'type' => 'approval']);
        $this->assertStringContainsString('below its list rate', Activity::where('project_id', $this->projB->id)->latest('id')->value('body'));
    }

    // F-21
    public function test_quote_email_timeline_has_no_contact_name(): void
    {
        Mail::fake();
        $c = $this->makeContact('Ravi Kumar', $this->engA, $this->client);
        $c->forceFill(['email' => 'ravi@client.example'])->save();
        $p = $this->product();
        $q = $this->save($this->newQuote(), $this->engA, ['n1' => $this->line($p)]);
        $q->forceFill(['status' => 'approved'])->save();
        $this->as($this->engA)->post(route('quotes.email', $q), ['contact_id' => $c->id])->assertRedirect();
        $this->as($this->admin)->post(route('contacts.erase', $c), ['confirm_name' => 'Ravi Kumar'])->assertRedirect();
        $this->assertSame(0, Activity::where('body', 'like', '%Ravi%')->count());
    }

    // F-22
    public function test_amc_page_lists_only_tickets_the_user_can_see(): void
    {
        $this->as($this->engA)->post(route('amc.store'), ['client_id' => $this->client->id, 'site' => 'OPD', 'kind' => 'comprehensive', 'start_on' => '2026-04-01', 'end_on' => '2027-03-31', 'value' => '1 L', 'visits_per_year' => 4]);
        $a = AmcContract::firstOrFail();
        $t = new ServiceTicket(['client_id' => $this->client->id, 'amc_contract_id' => $a->id, 'kind' => 'complaint', 'title' => 'Hidden from Rohit', 'priority' => 'low']);
        $t->forceFill(['status' => 'open', 'owner_id' => $this->engB->id, 'branch_id' => $this->delhi->id, 'due_at' => now()->addDay()])->save();
        $this->as($this->engA)->get(route('amc.show', $a))->assertOk()->assertDontSee('Hidden from Rohit');
        $this->as($this->mgrDelhi)->get(route('amc.show', $a))->assertSee('Hidden from Rohit');
    }

    // F-23
    public function test_money_rejects_scientific_and_oversized_amounts(): void
    {
        foreach (['1e20', '99999999999999999999', '1001 Cr', '-5', '1.2.3', '0x10'] as $bad) {
            $this->assertNull(Importer::money($bad), $bad);
        }
        $this->assertSame(1_000_00_00_000, Importer::money('1000 Cr'));
        $this->assertSame(120000, Importer::money('1.2 L'));
        $this->as($this->admin)->post(route('products.store'), ['name' => 'X', 'section' => 'General', 'unit' => 'Nos', 'gst_pct' => '18', 'rate' => '1e20'])->assertSessionHasErrors('rate');
    }

    // F-24
    public function test_closing_needs_a_note_and_odd_alert_links_are_not_followed(): void
    {
        $t = new ServiceTicket(['client_id' => $this->client->id, 'kind' => 'complaint', 'title' => 'Noise', 'priority' => 'low']);
        $t->forceFill(['status' => 'open', 'owner_id' => $this->engA->id, 'branch_id' => $this->delhi->id, 'due_at' => now()->addDay()])->save();
        $this->as($this->engA)->post(route('service.status', $t), ['status' => 'closed'])->assertSessionHasErrors('resolution');
        $this->as($this->engA)->post(route('service.status', $t), ['status' => 'closed', 'resolution' => 'Tightened fan mount'])->assertSessionHasNoErrors();

        $a = new Alert(['kind' => 'test', 'dedupe_key' => 'x', 'title' => 'x']);
        $a->user_id = $this->engA->id;
        $a->link = '/\\evil.example';
        $a->save();
        $this->as($this->engA)->post(route('alerts.open', $a))->assertRedirect(route('alerts.index'));
    }
}
