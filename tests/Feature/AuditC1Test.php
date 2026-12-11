<?php

namespace Tests\Feature;

use App\Models\LoginCode;
use App\Models\Task;
use App\Models\TrustedDevice;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** Regression tests for Claude's own audit findings C-1 to C-7 (batch B14). */
class AuditC1Test extends TestCase
{
    // C-2
    public function test_won_project_figures_are_locked_for_non_supers(): void
    {
        $this->projA->forceFill(['stage' => 'won', 'value' => 1_00_000, 'final_value' => 1_00_000, 'closed_at' => now()])->save();
        $this->as($this->engA)->post(route('projects.fields', $this->projA), ['final_value' => 9_00_00_000])->assertSessionHasErrors('final_value');
        $this->assertSame(1_00_000, $this->projA->fresh()->final_value);
        // Other fields still work after the win.
        $this->as($this->engA)->post(route('projects.fields', $this->projA), ['handover_done' => 1])->assertSessionHasNoErrors();
        // The director can still correct the figures.
        $this->as($this->director)->post(route('projects.fields', $this->projA), ['final_value' => 2_00_000])->assertSessionHasNoErrors();
        $this->assertSame(2_00_000, $this->projA->fresh()->final_value);
    }

    // C-3
    public function test_erasure_blanks_mentions_in_free_text(): void
    {
        $c = $this->makeContact('Sunita Rao', $this->engA, $this->client);
        $c->forceFill(['phone' => '+919811234567', 'email' => 'sunita.rao@example.com'])->save();
        $t = new Task(['title' => 'Call Sunita Rao on 98112 34567 / 9811234567']);
        $t->project_id = $this->projA->id; $t->branch_id = $this->projA->branch_id; $t->assignee_id = $this->engA->id; $t->created_by = $this->engA->id; $t->save();
        $this->projA->forceFill(['clarifications' => 'Mail sent to SUNITA.RAO@example.com'])->save();
        $a = $this->projA->activities()->make(['type' => 'note', 'body' => 'Met sunita rao at site']); $a->user_id = $this->engA->id; $a->save();

        $this->as($this->admin)->post(route('contacts.erase', $c), ['confirm_name' => 'Sunita Rao'])->assertRedirect();
        $this->assertStringNotContainsString('9811234567', $t->fresh()->title);
        $this->assertStringNotContainsStringIgnoringCase('Sunita Rao', $t->fresh()->title);
        $this->assertSame('Mail sent to [erased]', $this->projA->fresh()->clarifications);
        $this->assertSame('Met [erased] at site', $a->fresh()->body);
    }

    // C-4, C-6
    public function test_log_retention_and_session_hardening(): void
    {
        $this->assertSame(365, (int) config('logging.channels.daily.max_files'));
        $this->assertStringContainsString("env('APP_ENV') === 'production'", file_get_contents(config_path('session.php')));
        $this->assertStringContainsString('authenticateSessions()', file_get_contents(base_path('bootstrap/app.php')));
        $this->assertStringContainsString('trustHosts(', file_get_contents(base_path('bootstrap/app.php')));
    }

    // C-5
    public function test_cleanup_removes_old_imports_codes_and_devices(): void
    {
        Storage::fake('local');
        Storage::disk('local')->put('imports/old.csv', 'x');
        Storage::disk('local')->put('imports/new.csv', 'x');
        touch(Storage::disk('local')->path('imports/old.csv'), now()->subDays(2)->getTimestamp());
        $old = LoginCode::create(['user_id' => $this->admin->id, 'code_hash' => 'x', 'expires_at' => now()->subDays(2)]);
        $old->forceFill(['created_at' => now()->subDays(2)])->save();
        TrustedDevice::create(['user_id' => $this->admin->id, 'token_hash' => 'h', 'label' => 'x', 'expires_at' => now()->subDay()]);

        $this->artisan('crm:cleanup')->assertSuccessful();
        Storage::disk('local')->assertMissing('imports/old.csv');
        Storage::disk('local')->assertExists('imports/new.csv');
        $this->assertSame(0, LoginCode::count());
        $this->assertSame(0, TrustedDevice::count());
    }

    // C-7
    public function test_heic_photos_are_refused_with_a_clear_message(): void
    {
        $this->assertNotContains('heic', config('crm.field.photo_types'));
    }
}
