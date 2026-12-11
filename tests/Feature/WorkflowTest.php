<?php

namespace Tests\Feature;

use App\Models\Quote;
use Tests\TestCase;

class WorkflowTest extends TestCase
{
    private function quoteFor($project, $user, array $items, float $discount = 0): Quote
    {
        $this->as($user)->post(route('quotes.store', $project))->assertRedirect();
        $q = $project->quotes()->first();
        $rows = [];
        foreach ($items as $i => $it) {
            $rows['n'.$i] = $it + ['section' => 'General', 'unit' => 'Nos', 'gst_pct' => '18'];
        }
        $this->as($user)->put(route('quotes.update', $q), ['discount_pct' => $discount, 'valid_days' => 30, 'items' => $rows])->assertRedirect();

        return $q->fresh();
    }

    public function test_stage_gate_blocks_until_requirements_are_met(): void
    {
        $p = $this->projA;
        $this->as($this->engA)->post(route('projects.stage', $p), ['stage' => 'qualified'])->assertSessionHasErrors('stage');
        $this->as($this->engA)->post(route('projects.fields', $p), ['value' => '5000000', 'tender_ref' => 'T-1', 'go_decision' => '1'])->assertRedirect();
        $this->as($this->engA)->post(route('projects.stage', $p), ['stage' => 'qualified'])->assertRedirect();
        $this->assertSame('qualified', $p->fresh()->stage);
        $this->assertDatabaseHas('project_changes', ['project_id' => $p->id, 'field' => 'stage', 'old_value' => 'enquiry', 'new_value' => 'qualified']);
    }

    public function test_skipping_stages_requires_every_skipped_stage(): void
    {
        $this->as($this->engA)->post(route('projects.fields', $this->projA), ['value' => '5000000', 'tender_ref' => 'T-1', 'go_decision' => '1'])->assertRedirect();
        $this->as($this->engA)->post(route('projects.stage', $this->projA), ['stage' => 'bid_submitted'])->assertSessionHasErrors('stage');
        $this->assertSame('enquiry', $this->projA->fresh()->stage);
    }

    public function test_moving_back_needs_a_reason(): void
    {
        $this->projA->forceFill(['stage' => 'qualified'])->save();
        $this->as($this->engA)->post(route('projects.stage', $this->projA), ['stage' => 'enquiry'])->assertSessionHasErrors('note');
        $this->as($this->engA)->post(route('projects.stage', $this->projA), ['stage' => 'enquiry', 'note' => 'Client changed scope'])->assertRedirect();
        $this->assertSame('enquiry', $this->projA->fresh()->stage);
    }

    public function test_lost_needs_reason(): void
    {
        $this->as($this->engA)->post(route('projects.lost', $this->projA), [])->assertSessionHasErrors('lost_reason');
        $this->as($this->engA)->post(route('projects.lost', $this->projA), ['lost_reason' => 'Price'])->assertRedirect();
        $this->assertSame('lost', $this->projA->fresh()->stage);
    }

    public function test_quote_within_limits_is_approved_automatically(): void
    {
        // Costed by the manager (margin 16.7%), 5% discount: inside every limit.
        $q = $this->quoteFor($this->projA, $this->mgrDelhi, [['description' => 'Cassette unit', 'qty' => 2, 'rate' => 60000, 'cost' => 50000]], 5);
        $this->as($this->mgrDelhi)->post(route('quotes.submit', $q))->assertRedirect();
        $this->assertSame('approved', $q->fresh()->status);
    }

    public function test_uncosted_quote_goes_to_director(): void
    {
        $q = $this->quoteFor($this->projA, $this->engA, [['description' => 'Cassette unit', 'qty' => 2, 'rate' => 60000]], 5);
        $this->as($this->engA)->post(route('quotes.submit', $q))->assertRedirect();
        $this->assertSame('pending', $q->fresh()->status);
    }

    public function test_big_discount_goes_to_director_and_creator_cannot_approve(): void
    {
        $q = $this->quoteFor($this->projA, $this->engA, [['description' => 'Cassette unit', 'qty' => 2, 'rate' => 60000]], 15);
        $this->as($this->engA)->post(route('quotes.submit', $q))->assertRedirect();
        $this->assertSame('pending', $q->fresh()->status);

        $this->as($this->engA)->post(route('quotes.decide', $q), ['decision' => 'approve'])->assertForbidden();
        $this->as($this->mgrDelhi)->post(route('quotes.decide', $q), ['decision' => 'approve'])->assertForbidden();
        $this->as($this->director)->post(route('quotes.decide', $q), ['decision' => 'reject'])->assertSessionHasErrors('note');
        $this->as($this->director)->post(route('quotes.decide', $q), ['decision' => 'approve'])->assertRedirect();
        $this->assertSame('approved', $q->fresh()->status);
        $this->assertSame($this->director->id, $q->fresh()->decided_by);
        // Approved revisions are locked.
        $this->as($this->engA)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30])->assertForbidden();
    }

    public function test_admin_who_created_a_quote_cannot_approve_it_themselves(): void
    {
        $q = $this->quoteFor($this->projA, $this->admin, [['description' => 'Chiller', 'qty' => 1, 'rate' => 6000000]], 0);
        $this->as($this->admin)->post(route('quotes.submit', $q))->assertRedirect();
        $this->assertSame('pending', $q->fresh()->status); // over ₹50 lakh
        $this->as($this->admin)->post(route('quotes.decide', $q), ['decision' => 'approve'])->assertForbidden();
        $this->as($this->director)->post(route('quotes.decide', $q), ['decision' => 'approve'])->assertRedirect();
    }

    public function test_engineer_never_sees_or_sets_cost(): void
    {
        $q = $this->quoteFor($this->projA, $this->engA, [['description' => 'Cassette unit', 'qty' => 1, 'rate' => 60000, 'cost' => 1]]);
        $this->assertSame(0, $q->items()->first()->cost);
        // Manager adds cost; engineer's later save keeps it.
        $item = $q->items()->first();
        $this->as($this->mgrDelhi)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30, 'items' => [$item->id => ['id' => $item->id, 'section' => 'General', 'unit' => 'Nos', 'gst_pct' => '18', 'description' => 'Cassette unit', 'qty' => 1, 'rate' => 60000, 'cost' => 50000]]])->assertRedirect();
        $item = $q->items()->first();
        $this->assertSame(50000, $item->cost);
        $this->as($this->engA)->get(route('quotes.show', $q))->assertDontSee('Cost (₹)')->assertDontSee('Margin');
        $this->as($this->engA)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30, 'items' => [$item->id => ['id' => $item->id, 'section' => 'General', 'unit' => 'Nos', 'gst_pct' => '18', 'description' => 'Cassette unit', 'qty' => 2, 'rate' => 60000, 'cost' => 1]]])->assertRedirect();
        $this->assertSame(50000, $q->items()->first()->cost);
    }

    public function test_activity_log_with_follow_up_creates_task(): void
    {
        $this->as($this->engA)->post(route('projects.activities', $this->projA), ['type' => 'call', 'outcome' => 'Connected', 'body' => 'Spoke to EE', 'follow_up' => today()->addDay()->format('Y-m-d')])->assertRedirect();
        $this->assertDatabaseHas('activities', ['project_id' => $this->projA->id, 'type' => 'call', 'user_id' => $this->engA->id]);
        $this->assertDatabaseHas('tasks', ['project_id' => $this->projA->id, 'assignee_id' => $this->engA->id]);
    }

    public function test_all_main_pages_render_for_each_role(): void
    {
        $pages = [route('dashboard'), route('projects.index'), route('projects.index', ['layout' => 'board']), route('projects.show', $this->projA), route('projects.create'),
            route('clients.index'), route('contacts.index'), route('tasks.index'), route('approvals'), route('guarantees.index'), route('search'), route('alerts.index'), route('projects.show', [$this->projA, 'tab' => 'documents'])];
        foreach ([$this->admin, $this->director, $this->mgrDelhi, $this->engA] as $u) {
            foreach ($pages as $url) {
                $this->as($u)->get($url)->assertOk();
            }
        }
        foreach ([route('reports.index'), route('reports.week'), route('admin.users.index'), route('admin.users.create'), route('admin.roles.index'), route('admin.audit.index'), route('admin.data.index'), route('admin.branches.index')] as $url) {
            $this->as($this->director)->get($url)->assertOk();
        }
    }
}
