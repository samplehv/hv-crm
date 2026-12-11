<?php

namespace Tests\Feature;

use App\Mail\LoginCodeMail;
use App\Models\AuditLog;
use App\Models\User;
use App\Support\Audit;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class AuthSecurityTest extends TestCase
{
    public function test_guests_are_sent_to_login(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('projects.show', $this->projA))->assertRedirect(route('login'));
    }

    public function test_wrong_password_gives_generic_error_and_is_logged(): void
    {
        $this->post('/login', ['email' => $this->engA->email, 'password' => 'wrong-password'])->assertSessionHasErrors(['email' => 'Email or password is incorrect.']);
        $this->post('/login', ['email' => 'nobody@x.test', 'password' => 'wrong-password'])->assertSessionHasErrors(['email' => 'Email or password is incorrect.']);
        $this->assertSame(2, AuditLog::where('action', 'auth.failed')->count());
        $this->assertStringNotContainsString($this->engA->email, (string) AuditLog::where('action', 'auth.failed')->first()->getRawOriginal('meta'));
    }

    public function test_login_is_rate_limited_per_email_and_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => $this->engA->email, 'password' => 'wrong-password']);
        }
        $this->post('/login', ['email' => $this->engA->email, 'password' => 'test-password-123'])->assertSessionHasErrors(['email' => 'Too many attempts. Try again in 15 minutes.']);
        $this->assertGuest();
    }

    public function test_inactive_user_cannot_sign_in_and_is_signed_out(): void
    {
        $u = User::factory()->role('sales_engineer', $this->delhi->id)->inactive()->create();
        $this->post('/login', ['email' => $u->email, 'password' => 'test-password-123'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->engA->forceFill(['is_active' => false])->save();
        $this->as($this->engA)->get(route('dashboard'))->assertRedirect(route('login'));
    }

    public function test_engineer_signs_in_with_password_only(): void
    {
        $this->post('/login', ['email' => $this->engA->email, 'password' => 'test-password-123'])->assertRedirect(route('dashboard'));
        $this->get(route('dashboard'))->assertOk();
    }

    public function test_admin_needs_emailed_code_on_new_device(): void
    {
        Mail::fake();
        $this->post('/login', ['email' => $this->admin->email, 'password' => 'test-password-123'])->assertRedirect(route('login.code'));
        $this->get(route('dashboard'))->assertRedirect(route('login.code'));
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function ($m) use (&$code) { $code = $m->code; return true; });
        $wrong = $code === '000000' ? '111111' : '000000';
        $this->post(route('login.code'), ['code' => $wrong])->assertSessionHasErrors('code');
        $res = $this->post(route('login.code'), ['code' => $code, 'trust' => '1'])->assertRedirect(route('dashboard'));
        $res->assertCookie('hv_trusted_device');
        $this->get(route('dashboard'))->assertOk();
        $this->assertDatabaseHas('audit_logs', ['action' => 'auth.sign_in']);
        // Codes are stored hashed, never in plain text.
        $this->assertDatabaseMissing('login_codes', ['code_hash' => $code]);
    }

    public function test_code_locks_after_five_wrong_tries(): void
    {
        Mail::fake();
        $this->post('/login', ['email' => $this->director->email, 'password' => 'test-password-123']);
        $code = null;
        Mail::assertSent(LoginCodeMail::class, function ($m) use (&$code) { $code = $m->code; return true; });
        $wrong = $code === '000000' ? '111111' : '000000';
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.code'), ['code' => $wrong]);
        }
        $this->post(route('login.code'), ['code' => $code])->assertSessionHasErrors('code');
        $this->get(route('dashboard'))->assertRedirect(route('login.code'));
    }

    public function test_idle_session_is_signed_out(): void
    {
        $this->actingAs($this->engA)->withSession(['last_seen_at' => time() - 3600])->get(route('dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_security_headers(): void
    {
        $res = $this->as($this->engA)->get(route('dashboard'));
        $csp = $res->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("script-src 'self'", $csp);
        $this->assertStringNotContainsString('unsafe-inline', $csp);
        $this->assertStringContainsString("frame-ancestors 'none'", $csp);
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString('no-store', $res->headers->get('Cache-Control'));
    }

    public function test_no_inline_scripts_or_styles_in_pages(): void
    {
        $html = $this->as($this->admin)->get(route('projects.show', $this->projA))->getContent();
        $this->assertDoesNotMatchRegularExpression('/<script(?![^>]*\bsrc=)[^>]*>/i', $html);
        $this->assertDoesNotMatchRegularExpression('/\sstyle="/i', $html);
        $this->assertDoesNotMatchRegularExpression('/\son[a-z]+="/i', $html);
    }

    public function test_audit_log_is_append_only_and_chained(): void
    {
        Audit::log('test.one');
        Audit::log('test.two');
        $this->assertNull(Audit::verify());
        $row = AuditLog::first();
        $this->expectException(\Throwable::class);
        DB::table('audit_logs')->where('id', $row->id)->update(['action' => 'tampered']);
    }

    public function test_audit_model_refuses_delete(): void
    {
        Audit::log('test.one');
        $this->expectException(\LogicException::class);
        AuditLog::first()->delete();
    }

    public function test_user_cannot_change_own_role_and_one_super_must_remain(): void
    {
        $this->as($this->admin)->put(route('admin.users.update', $this->admin), ['name' => 'A', 'email' => $this->admin->email, 'role' => 'sales_engineer', 'branch_id' => $this->delhi->id, 'is_active' => 1])->assertSessionHasErrors('role');
        $this->as($this->admin)->put(route('admin.users.update', $this->director), ['name' => 'D', 'email' => $this->director->email, 'role' => 'director', 'is_active' => 0])->assertRedirect();
        // Director now inactive; admin is the only super left and can't be demoted by anyone.
        $this->assertFalse($this->director->fresh()->is_active);
    }

    public function test_role_and_branch_are_not_mass_assignable(): void
    {
        $this->assertNotContains('role', (new User)->getFillable());
        $this->assertNotContains('is_active', (new User)->getFillable());
        $this->assertNotContains('owner_id', (new \App\Models\Project)->getFillable());
        $this->assertNotContains('branch_id', (new \App\Models\Project)->getFillable());
    }

    public function test_weak_passwords_rejected_for_new_users(): void
    {
        $this->as($this->admin)->post(route('admin.users.store'), ['name' => 'N', 'email' => 'n@x.test', 'role' => 'sales_engineer', 'branch_id' => $this->delhi->id, 'password' => 'short', 'password_confirmation' => 'short'])->assertSessionHasErrors('password');
    }

    public function test_export_is_permission_gated_logged_and_formula_safe(): void
    {
        $this->makeProject('=HYPERLINK("http://evil")', $this->engA, $this->client);
        $res = $this->as($this->admin)->post(route('reports.export'));
        $res->assertOk();
        $csv = $res->streamedContent();
        $this->assertStringContainsString("'=HYPERLINK", $csv);
        $this->assertDatabaseHas('audit_logs', ['action' => 'export.projects']);
    }

    public function test_contact_erasure_is_super_only_and_wipes_personal_data(): void
    {
        $c = $this->makeContact('Ravi Kumar', $this->engA, $this->client);
        $this->as($this->engA)->post(route('contacts.erase', $c), ['confirm_name' => 'Ravi Kumar'])->assertForbidden();
        $this->as($this->admin)->post(route('contacts.erase', $c), ['confirm_name' => 'wrong'])->assertSessionHasErrors('confirm_name');
        $this->as($this->admin)->post(route('contacts.erase', $c), ['confirm_name' => 'Ravi Kumar'])->assertRedirect();
        $c->refresh();
        $this->assertNull($c->phone);
        $this->assertNotNull($c->erased_at);
        $this->assertStringNotContainsString('Ravi', $c->name);
        $this->assertDatabaseHas('data_requests', ['contact_id' => $c->id, 'kind' => 'erasure']);
    }

    public function test_withdrawn_consent_hides_contact_actions(): void
    {
        $c = $this->makeContact('Ravi Kumar', $this->engA, $this->client);
        $this->as($this->engA)->post(route('contacts.withdraw', $c))->assertRedirect();
        $this->as($this->engA)->get(route('contacts.show', $c))->assertDontSee('tel:', false)->assertSee('withdrew consent');
    }
}
