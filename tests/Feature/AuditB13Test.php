<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\DataRequest;
use App\Models\LoginCode;
use App\Models\ProjectShare;
use App\Models\Task;
use App\Models\TrustedDevice;
use Tests\TestCase;

/** Regression tests for Antigravity findings F-27 to F-32 (batch B13). */
class AuditB13Test extends TestCase
{
    private function device($user): void
    {
        TrustedDevice::create(['user_id' => $user->id, 'token_hash' => hash('sha256', str_repeat('a', 64)), 'label' => 'x', 'expires_at' => now()->addDays(30)]);
    }

    // F-27 (a)
    public function test_password_only_session_still_needs_the_code_after_promotion(): void
    {
        $this->post('/login', ['email' => $this->engA->email, 'password' => 'test-password-123'])->assertRedirect(route('dashboard'));
        $this->assertNull(session('second_step_passed'));
        $this->get(route('dashboard'))->assertOk();

        $this->engA->forceFill(['role' => 'admin', 'branch_id' => null])->save();
        $this->app['auth']->forgetGuards(); // next request re-reads the user, like a real one
        $this->get(route('dashboard'))->assertRedirect(route('login.code'));
    }

    // F-27 (b)
    public function test_role_change_reset_and_deactivation_drop_devices_and_codes(): void
    {
        $this->device($this->mgrDelhi);
        LoginCode::create(['user_id' => $this->mgrDelhi->id, 'code_hash' => 'x', 'expires_at' => now()->addMinutes(10)]);
        $this->as($this->admin)->put(route('admin.users.update', $this->mgrDelhi), ['name' => 'M', 'email' => $this->mgrDelhi->email, 'role' => 'director', 'is_active' => 1])->assertSessionHasNoErrors();
        $this->assertSame(0, TrustedDevice::where('user_id', $this->mgrDelhi->id)->count());
        $this->assertSame(0, LoginCode::where('user_id', $this->mgrDelhi->id)->whereNull('used_at')->count());

        $this->device($this->director);
        $this->as($this->admin)->post(route('admin.users.password', $this->director), ['password' => 'A-new-password-2026', 'password_confirmation' => 'A-new-password-2026'])->assertSessionHasNoErrors();
        $this->assertSame(0, TrustedDevice::where('user_id', $this->director->id)->count());

        $this->device($this->engB);
        $this->as($this->admin)->put(route('admin.users.update', $this->engB), ['name' => 'B', 'email' => $this->engB->email, 'role' => 'sales_engineer', 'branch_id' => $this->delhi->id, 'is_active' => 0])->assertSessionHasNoErrors();
        $this->assertSame(0, TrustedDevice::where('user_id', $this->engB->id)->count());
    }

    // F-28 (b)
    public function test_mixed_case_duplicate_email_is_a_validation_error(): void
    {
        $this->as($this->admin)->post(route('admin.users.store'), ['name' => 'Dup', 'email' => mb_strtoupper($this->engA->email), 'role' => 'sales_engineer', 'branch_id' => $this->delhi->id, 'is_active' => 1, 'password' => 'A-new-password-2026', 'password_confirmation' => 'A-new-password-2026'])->assertSessionHasErrors('email');
        $this->as($this->admin)->put(route('admin.users.update', $this->engB), ['name' => 'B', 'email' => mb_strtoupper($this->engA->email), 'role' => 'sales_engineer', 'branch_id' => $this->delhi->id, 'is_active' => 1])->assertSessionHasErrors('email');
    }

    // F-28 (a)
    public function test_a_login_code_works_once_only(): void
    {
        $this->actingAs($this->admin)->withSession(['last_seen_at' => time()]);
        LoginCode::create(['user_id' => $this->admin->id, 'code_hash' => \Illuminate\Support\Facades\Hash::make('123456'), 'expires_at' => now()->addMinutes(10)]);
        $this->post('/login/code', ['code' => '123456'])->assertRedirect(route('dashboard'));
        $this->assertSame(0, LoginCode::where('user_id', $this->admin->id)->whereNull('used_at')->count());
    }

    // F-29
    public function test_edit_share_does_not_let_a_manager_take_another_branchs_project(): void
    {
        $s = new ProjectShare(['user_id' => $this->mgrDelhi->id, 'can_edit' => true]);
        $s->project_id = $this->projN->id;
        $s->save();
        $this->assertTrue($this->mgrDelhi->can('update', $this->projN));
        $this->assertFalse($this->mgrDelhi->can('reassign', $this->projN));
        $this->assertTrue($this->mgrDelhi->can('reassign', $this->projA));
        $this->as($this->mgrDelhi)->post(route('projects.bulk'), ['ids' => [$this->projN->id], 'action' => 'reassign', 'owner_id' => $this->engA->id]);
        $this->assertSame($this->engN->id, $this->projN->fresh()->owner_id);
    }

    // F-30
    public function test_mark_sent_and_bulk_tasks_are_audited_and_skip_inactive_owners(): void
    {
        $this->as($this->engA)->post(route('quotes.store', $this->projA));
        $q = $this->projA->quotes()->first();
        $q->forceFill(['status' => 'approved'])->save();
        $this->as($this->engA)->post(route('quotes.sent', $q))->assertRedirect();
        $this->assertDatabaseHas('audit_logs', ['action' => 'quote.sent', 'subject_id' => $q->id]);

        $this->engB->forceFill(['is_active' => false])->save();
        $this->as($this->mgrDelhi)->post(route('projects.bulk'), ['ids' => [$this->projA->id, $this->projB->id], 'action' => 'task', 'title' => 'Call back'])->assertRedirect();
        $this->assertSame($this->mgrDelhi->id, Task::where('project_id', $this->projB->id)->where('title', 'Call back')->value('assignee_id'));
        $this->assertSame($this->engA->id, Task::where('project_id', $this->projA->id)->where('title', 'Call back')->value('assignee_id'));
        $this->assertDatabaseHas('audit_logs', ['action' => 'task.bulk_created']);
    }

    // F-30 (c)
    public function test_print_view_uses_company_config_and_hides_erased_contacts(): void
    {
        config(['crm.company.gstin' => '07ABCDE1234F1Z5']);
        $c = $this->makeContact('Ravi', $this->engA, $this->client);
        $c->forceFill(['name' => 'Erased contact #'.$c->id, 'erased_at' => now()])->save();
        $this->projA->forceFill(['contact_id' => $c->id])->save();
        $this->as($this->engA)->post(route('quotes.store', $this->projA));
        $q = $this->projA->quotes()->first();
        $this->as($this->engA)->get(route('quotes.print', $q))->assertOk()->assertSee('07ABCDE1234F1Z5')->assertDontSee('[HV GSTIN]')->assertDontSee('Erased contact');
    }

    // F-31
    public function test_admin_can_export_a_persons_data_and_it_is_logged(): void
    {
        $c = $this->makeContact('Sunita Rao', $this->engA, $this->client);
        $dr = new DataRequest(['kind' => 'access', 'due_on' => today()->addDays(30)]);
        $dr->contact_id = $c->id;
        $dr->save();

        $this->as($this->mgrDelhi)->post(route('admin.data.export', $c))->assertForbidden();
        $r = $this->as($this->admin)->post(route('admin.data.export', $c))->assertOk();
        $this->assertStringContainsString('Sunita Rao', $r->streamedContent());
        $this->assertSame('closed', $dr->fresh()->status);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contact.data_exported', 'subject_id' => $c->id]);

        $c->forceFill(['erased_at' => now()])->save();
        $this->as($this->admin)->post(route('admin.data.export', $c))->assertNotFound();
    }

    public function test_withdrawal_clears_whatsapp_consent_and_privacy_notice_is_complete(): void
    {
        $c = $this->makeContact('Ravi', $this->engA, $this->client);
        $this->as($this->engA)->post(route('contacts.whatsapp', $c), ['consent' => 1]);
        $this->assertNotNull($c->fresh()->whatsapp_consent_at);
        $this->as($this->engA)->post(route('contacts.withdraw', $c));
        $this->assertNull($c->fresh()->whatsapp_consent_at);
        $this->assertNull($c->fresh()->whatsapp_consent_by);

        $this->get(route('privacy'))->assertOk()->assertSee('Data Protection Board of India')->assertSee('Nominee')->assertSee('Hindi');
        $this->assertStringNotContainsString("'Emailed to '.\$contact->name", file_get_contents(app_path('Http/Controllers/QuoteController.php')));
    }

    // F-32
    public function test_robots_blocks_everything_and_logs_keep_at_least_180_days(): void
    {
        $this->assertStringContainsString('Disallow: /', file_get_contents(public_path('robots.txt')));
        $this->assertGreaterThanOrEqual(180, (int) config('logging.channels.daily.max_files'));
    }
}
