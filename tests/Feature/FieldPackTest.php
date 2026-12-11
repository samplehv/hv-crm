<?php

namespace Tests\Feature;

use App\Models\Activity;
use App\Models\Document;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/** B5 field team pack: site check-in with photos, WhatsApp templates with consent, quick log. */
class FieldPackTest extends TestCase
{
    public function test_site_visit_with_gps_and_photos(): void
    {
        Storage::fake('local');
        $this->as($this->engA)->post(route('projects.activities', $this->projA), [
            'type' => 'site_visit', 'body' => 'Checked plant room', 'lat' => '28.6139', 'lng' => '77.2090',
            'photos' => [UploadedFile::fake()->image('room.jpg', 800, 600), UploadedFile::fake()->image('roof.png', 400, 300)],
        ])->assertRedirect();
        $a = Activity::where('type', 'site_visit')->first();
        $this->assertEquals(28.6139, (float) $a->lat);
        $this->assertSame(2, $a->photos()->count());
        $ph = $a->photos()->first();
        $this->assertSame('photo', $ph->category);

        $res = $this->as($this->engA)->get(route('documents.photo', $ph))->assertOk();
        $this->assertSame('image/jpeg', $res->headers->get('Content-Type'));
        $this->as($this->engB)->get(route('documents.photo', $ph))->assertForbidden();
        $this->as($this->engA)->get(route('projects.show', $this->projA))->assertOk()->assertSee(route('documents.photo', $ph), false);
    }

    public function test_photos_only_on_visits_and_only_images(): void
    {
        Storage::fake('local');
        $this->as($this->engA)->post(route('projects.activities', $this->projA), ['type' => 'call', 'photos' => [UploadedFile::fake()->image('a.jpg')]])->assertSessionHasErrors('photos');
        $this->as($this->engA)->post(route('projects.activities', $this->projA), ['type' => 'site_visit', 'photos' => [UploadedFile::fake()->create('a.pdf', 10, 'application/pdf')]])->assertSessionHasErrors('photos.0');
        $this->as($this->engA)->post(route('projects.activities', $this->projA), ['type' => 'site_visit', 'photos' => [UploadedFile::fake()->create('x.svg', 1, 'image/svg+xml')]])->assertSessionHasErrors('photos.0');
        $this->assertSame(0, Document::count());
        $this->assertSame(0, Activity::count());
    }

    public function test_photo_route_refuses_non_images_and_other_categories(): void
    {
        Storage::fake('local');
        $this->as($this->engA)->post(route('documents.store', $this->projA), ['category' => 'boq', 'files' => [UploadedFile::fake()->create('b.pdf', 10, 'application/pdf')]]);
        $this->as($this->engA)->get(route('documents.photo', Document::first()))->assertNotFound();
    }

    public function test_whatsapp_templates_need_consent(): void
    {
        $c = $this->makeContact('Asha Verma', $this->engA, $this->client);
        $this->projA->forceFill(['contact_id' => $c->id])->save();
        $this->assertSame([], $c->whatsappTemplates($this->engA, $this->projA));
        $this->as($this->engA)->get(route('projects.show', $this->projA))->assertSee('Record WhatsApp consent')->assertDontSee('Send a template');

        $this->as($this->engA)->post(route('contacts.whatsapp', $c), ['consent' => 1])->assertRedirect();
        $c->refresh();
        $this->assertNotNull($c->whatsapp_consent_at);
        $this->assertSame($this->engA->id, $c->whatsapp_consent_by);
        $this->assertDatabaseHas('audit_logs', ['action' => 'contact.whatsapp_consent']);

        $t = $c->whatsappTemplates($this->engA, $this->projA);
        $this->assertStringStartsWith('https://wa.me/919811234567?text=', $t['quote']['url']);
        $this->assertStringContainsString(rawurlencode('Asha Verma ji'), $t['quote']['url']);
        $this->as($this->engA)->get(route('projects.show', $this->projA))->assertSee('Send a template');

        // Withdrawing general consent switches templates off.
        $this->as($this->engA)->post(route('contacts.withdraw', $c));
        $this->assertSame([], $c->fresh()->whatsappTemplates($this->engA, $this->projA));
        $this->as($this->engA)->post(route('contacts.whatsapp', $c), ['consent' => 1])->assertStatus(422);
    }

    public function test_whatsapp_consent_needs_edit_rights(): void
    {
        $c = $this->makeContact('Other Person', $this->engB, $this->client);
        $this->as($this->engA)->post(route('contacts.whatsapp', $c), ['consent' => 1])->assertForbidden();
        $this->assertNull($c->fresh()->whatsapp_consent_at);
    }

    public function test_quick_log_lists_only_editable_open_projects_and_saves(): void
    {
        Storage::fake('local');
        $this->as($this->engA)->get(route('log.create'))->assertOk()->assertSee('Project A')->assertDontSee('Project B')->assertDontSee('Project N');
        $this->as($this->engA)->get(route('log.create', ['type' => 'site_visit']))->assertOk()->assertSee('Site check-in');

        $this->as($this->engA)->post(route('log.store'), ['project_id' => $this->projA->id, 'type' => 'site_visit', 'photos' => [UploadedFile::fake()->image('s.jpg')]])->assertRedirect(route('log.create'));
        $this->assertSame(1, $this->projA->activities()->count());
        $this->assertSame(1, $this->projA->documents()->where('category', 'photo')->count());

        $this->as($this->engA)->post(route('log.store'), ['project_id' => $this->projB->id, 'type' => 'call'])->assertSessionHasErrors('project_id');
        $this->as($this->engA)->post(route('log.store'), ['project_id' => 999999, 'type' => 'call'])->assertSessionHasErrors('project_id');
        $this->assertSame(0, $this->projB->activities()->count());
    }
}
