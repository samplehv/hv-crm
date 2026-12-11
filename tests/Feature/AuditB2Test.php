<?php

namespace Tests\Feature;

use App\Http\Controllers\ReportController;
use App\Models\Contact;
use App\Models\Quote;
use App\Models\RolePermission;
use App\Models\User;
use App\Support\Access;
use Tests\TestCase;

/** Regression tests for Antigravity's B1 audit findings (F-1 … F-11). */
class AuditB2Test extends TestCase
{
    private function costedQuote(int $rate = 60000, int $cost = 50000): Quote
    {
        $this->as($this->mgrDelhi)->post(route('quotes.store', $this->projA))->assertRedirect();
        $q = $this->projA->quotes()->first();
        $this->as($this->mgrDelhi)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30, 'items' => [
            'n0' => ['section' => 'General', 'unit' => 'Nos', 'gst_pct' => '18', 'description' => 'Cassette unit', 'qty' => 1, 'rate' => $rate, 'cost' => $cost],
        ]])->assertRedirect();

        return $q->fresh('items');
    }

    /** F-1: dropping the line id must not wipe cost and auto-approve a loss-making quote. */
    public function test_engineer_cannot_strip_costs_to_skip_approval(): void
    {
        $q = $this->costedQuote(60000, 58000); // 3.3% margin, needs approval
        $this->as($this->engA)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30, 'items' => [
            'x' => ['section' => 'General', 'unit' => 'Nos', 'gst_pct' => '18', 'description' => 'Cassette unit', 'qty' => 1, 'rate' => 60000],
        ]])->assertRedirect();
        $this->as($this->engA)->post(route('quotes.submit', $q))->assertRedirect();
        $this->assertSame('pending', $q->fresh()->status);
    }

    /** F-1: reusing a costed line's id for a different item doesn't carry the cost over. */
    public function test_cost_is_not_carried_to_a_different_item(): void
    {
        $q = $this->costedQuote();
        $id = $q->items->first()->id;
        $this->as($this->engA)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30, 'items' => [
            $id => ['id' => $id, 'section' => 'General', 'unit' => 'Nos', 'gst_pct' => '18', 'description' => 'Chiller 200 TR', 'qty' => 1, 'rate' => 900000],
        ]])->assertRedirect();
        $this->assertSame(0, $q->fresh('items')->items->first()->cost);
    }

    /** F-2: engineers never see the margin figure, anywhere. */
    public function test_low_margin_reason_hides_the_figure_from_engineers(): void
    {
        $q = $this->costedQuote(60000, 58000);
        $this->as($this->engA)->post(route('quotes.submit', $q))->assertRedirect();
        foreach ([route('quotes.show', $q), route('projects.show', $this->projA), route('approvals'), route('projects.show', [$this->projA, 'tab' => 'activity'])] as $url) {
            $this->as($this->engA)->get($url)->assertOk()->assertDontSee('3.3%')->assertDontSee('Margin 3');
        }
        $this->assertDatabaseMissing('activities', ['body' => 'Sent R0 for approval · Margin 3.3% is below 12%']);
        $this->as($this->director)->get(route('quotes.show', $q))->assertSee('Margin 3.3% is below 12%');
    }

    /** F-3: chain stays intact over many writes. */
    public function test_audit_chain_stays_linear(): void
    {
        for ($i = 0; $i < 20; $i++) {
            \App\Support\Audit::log('test.event', null, ['i' => $i]);
        }
        $this->assertNull(\App\Support\Audit::verify());
    }

    /** F-5: inactive account gets the same message as a wrong password. */
    public function test_inactive_login_does_not_confirm_password(): void
    {
        $u = User::factory()->role('sales_engineer', $this->delhi->id)->inactive()->create();
        $this->post('/login', ['email' => $u->email, 'password' => 'test-password-123'])
            ->assertSessionHasErrors(['email' => 'Email or password is incorrect.']);
        $this->assertGuest();
    }

    /** F-5: per-email ceiling across many IPs. */
    public function test_password_spraying_one_email_from_many_ips_is_limited(): void
    {
        for ($i = 1; $i <= 20; $i++) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.0.0.$i"])->post('/login', ['email' => $this->engA->email, 'password' => 'wrong-password']);
        }
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.1.1'])->post('/login', ['email' => $this->engA->email, 'password' => 'test-password-123'])
            ->assertSessionHasErrors(['email' => 'Too many attempts. Try again in 15 minutes.']);
        $this->assertGuest();
    }

    /** F-5: a deactivated admin on the code screen can't continue. */
    public function test_deactivated_admin_cannot_use_code_screen(): void
    {
        $this->admin->forceFill(['is_active' => false])->save();
        $this->actingAs($this->admin)->withSession(['last_seen_at' => time()])
            ->post(route('login.code.resend'))->assertRedirect(route('login'));
        $this->assertGuest();
        $this->assertDatabaseMissing('login_codes', ['user_id' => $this->admin->id]);
    }

    /** F-6: removing clients.edit also stops contact edits. */
    public function test_contact_edit_follows_clients_edit_permission(): void
    {
        $c = $this->makeContact('Some Person', $this->engA, $this->client);
        $this->assertTrue($this->engA->can('update', $c));
        RolePermission::updateOrCreate(['role' => 'sales_engineer', 'permission' => 'clients.edit'], ['allowed' => false]);
        Access::forget();
        $this->assertFalse($this->engA->fresh()->can('update', $c));
    }

    /** F-7: client list counts only visible projects. */
    public function test_client_counts_only_visible_projects(): void
    {
        $html = $this->as($this->engA)->get(route('clients.index'))->assertOk()->getContent();
        $this->assertSame(1, $this->client->projects()->visibleTo($this->engA)->count());
        $this->assertSame(2, $this->client->projects()->count());
        $this->assertStringNotContainsString('2 projects', $html);
    }

    /** F-8: searches are POST only; a term in the URL is ignored. */
    public function test_search_terms_never_come_from_url(): void
    {
        $this->makeContact('Findable Person', $this->engA, $this->client);
        $this->as($this->engA)->get(route('search', ['q' => 'Findable']))->assertOk()->assertDontSee('Findable Person');
        $this->as($this->engA)->post(route('search'), ['q' => 'Findable'])->assertOk()->assertSee('Findable Person');
        $this->as($this->engA)->post(route('contacts.search'), ['q' => 'Findable'])->assertOk()->assertSee('Findable Person');
    }

    /** F-9 */
    public function test_csv_cells_with_hidden_formulas_are_neutralised(): void
    {
        foreach ([' =HYPERLINK("x")', "\n=CMD()", "\t=1", '@SUM(1)', '-1+1'] as $bad) {
            $this->assertStringStartsWith("'", ReportController::safeCell($bad), json_encode($bad));
        }
        $this->assertSame('Plain text', ReportController::safeCell('Plain text'));
    }

    /** F-10: only super roles move a won project. */
    public function test_engineer_cannot_reopen_won_project(): void
    {
        $this->projA->forceFill(['stage' => 'won', 'closed_at' => now()])->save();
        $this->as($this->engA)->post(route('projects.stage', $this->projA), ['stage' => 'enquiry', 'note' => 'x'])->assertSessionHasErrors('stage');
        $this->assertSame('won', $this->projA->fresh()->stage);
        $this->as($this->admin)->post(route('projects.stage', $this->projA), ['stage' => 'enquiry', 'note' => 'Booked by mistake'])->assertRedirect();
        $this->assertSame('enquiry', $this->projA->fresh()->stage);
    }

    /** F-10: missing and hidden project ids give the same answer. */
    public function test_task_project_ids_cannot_be_probed(): void
    {
        $a = $this->as($this->engA)->post(route('tasks.store'), ['title' => 't', 'project_id' => 999999]);
        $b = $this->as($this->engA)->post(route('tasks.store'), ['title' => 't', 'project_id' => $this->projN->id]);
        $a->assertSessionHasErrors(['project_id' => 'Pick a project from the list.']);
        $b->assertSessionHasErrors(['project_id' => 'Pick a project from the list.']);
    }

    /** F-11: viewing a contact is logged once per session. */
    public function test_contact_view_logged_once_per_session(): void
    {
        $c = $this->makeContact('Viewed Person', $this->engA, $this->client);
        $this->as($this->engA)->get(route('contacts.show', $c))->assertOk();
        $this->get(route('contacts.show', $c))->assertOk();
        $this->get(route('contacts.show', $c))->assertOk();
        $this->assertSame(1, \App\Models\AuditLog::where('action', 'contact.viewed')->where('subject_id', $c->id)->count());
    }

    /** F-12: a ₹0 quote can't be submitted; a costed line at ₹0 needs the director. */
    public function test_zero_value_quote_cannot_be_auto_approved(): void
    {
        $q = $this->costedQuote();
        $id = $q->items->first()->id;
        $this->as($this->engA)->put(route('quotes.update', $q), ['discount_pct' => 0, 'valid_days' => 30, 'items' => [
            $id => ['id' => $id, 'section' => 'General', 'unit' => 'Nos', 'gst_pct' => '18', 'description' => 'Cassette unit', 'qty' => 1, 'rate' => 0],
        ]])->assertRedirect();
        $this->as($this->engA)->post(route('quotes.submit', $q))->assertSessionHasErrors('items');
        $this->assertSame('draft', $q->fresh()->status);

        $q2 = $q->fresh('items');
        $q2->items()->create(['section' => 'General', 'description' => 'Paid line', 'unit' => 'Nos', 'qty' => 1, 'rate' => 100000, 'cost' => 50000, 'gst_pct' => 18, 'position' => 1]);
        $this->assertContains('Needs director pricing review', $q2->fresh('items')->approvalReasons());
    }

    /** F-4: proxies come from config (survives config:cache). */
    public function test_trusted_proxies_come_from_config(): void
    {
        config(['crm.trusted_proxies' => '10.0.0.0/8']);
        $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9', 'HTTP_X_FORWARDED_PROTO' => 'https'])
            ->get('http://localhost/login')->assertOk()->assertHeader('Strict-Transport-Security');
        config(['crm.trusted_proxies' => '']);
        $res = $this->withServerVariables(['REMOTE_ADDR' => '10.1.2.3', 'HTTP_X_FORWARDED_FOR' => '203.0.113.9', 'HTTP_X_FORWARDED_PROTO' => 'https'])->get('http://localhost/login');
        $this->assertNull($res->headers->get('Strict-Transport-Security'));
    }
}
