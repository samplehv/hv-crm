<?php

namespace Tests\Feature;

use App\Models\Product;
use App\Models\Quote;
use App\Models\SavedView;
use Tests\TestCase;

/** Regression tests for Antigravity findings F-19 (re-check), F-25 and F-26 (batch B12). */
class AuditB12Test extends TestCase
{
    // F-19 re-check
    public function test_stripping_the_line_id_or_re_adding_keeps_the_managers_cost(): void
    {
        $p = new Product(['name' => 'Cassette 2 TR', 'make' => 'Make A', 'section' => 'Indoor units', 'unit' => 'Nos', 'hsn' => '8415', 'gst_pct' => 18, 'rate' => 100000, 'active' => true]);
        $p->cost = 80000; $p->save();
        $line = fn (array $x = []) => $x + ['product_id' => $p->id, 'section' => 'Indoor units', 'description' => $p->name, 'make' => $p->make, 'unit' => 'Nos', 'qty' => '1', 'rate' => '100000', 'gst_pct' => '18'];
        $this->as($this->engA)->post(route('quotes.store', $this->projA));
        $q = $this->projA->quotes()->first();
        $this->as($this->mgrDelhi)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30, 'items' => ['n1' => $line(['cost' => '95000'])]])->assertSessionHasNoErrors();
        // Engineer posts the same line without its id.
        $this->as($this->engA)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30, 'items' => ['n9' => $line()]])->assertSessionHasNoErrors();
        $this->assertSame(95000, Quote::find($q->id)->items->first()->cost);
    }

    // F-25
    public function test_a_lost_project_cannot_jump_forward_and_gates_cover_every_stage(): void
    {
        $this->as($this->engA)->post(route('projects.lost', $this->projA), ['lost_reason' => config('crm.lost_reasons')[0]])->assertSessionHasNoErrors();
        $this->assertSame('lost', $this->projA->fresh()->stage);
        foreach (['won', 'negotiation', 'qualified'] as $to) {
            $this->as($this->engA)->post(route('projects.stage', $this->projA), ['stage' => $to])->assertSessionHasErrors('stage');
            $this->as($this->engA)->post(route('projects.stage', $this->projA), ['stage' => $to, 'from_board' => 1])->assertSessionHasErrors('stage');
        }
        $this->assertSame('lost', $this->projA->fresh()->stage);

        $p = $this->projA->fresh();
        $this->assertContains('approved_quote', \App\Support\StageGate::needed($p, 'won'));
        $this->assertNotEmpty(array_intersect(\App\Support\StageGate::needed($p, 'won'), \App\Support\StageGate::needed($p->forceFill(['stage' => 'enquiry']), 'qualified')));
    }

    // F-26
    public function test_quick_view_hides_erased_contacts_and_policy_needs_active_user(): void
    {
        $c = $this->makeContact('Ravi', $this->engA, $this->client);
        $this->projA->forceFill(['contact_id' => $c->id])->save();
        $this->as($this->engA)->get(route('projects.peek', $this->projA))->assertSee('Ravi');
        $c->forceFill(['name' => 'Erased contact #'.$c->id, 'erased_at' => now()])->save();
        $this->as($this->engA)->get(route('projects.peek', $this->projA))->assertDontSee('Erased contact');
        $this->as($this->engA)->get(route('contacts.show', $c))->assertNotFound()->assertSessionMissing('recent');

        $v = new SavedView(['name' => 'X', 'params' => []]); $v->user_id = $this->engA->id; $v->save();
        $this->engA->forceFill(['is_active' => false])->save();
        $this->assertFalse($this->engA->fresh()->can('delete', $v));
    }
}
