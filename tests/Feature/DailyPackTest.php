<?php

namespace Tests\Feature;

use App\Mail\AlertsSummaryMail;
use App\Mail\UrgentAlertMail;
use App\Models\Alert;
use App\Models\Client;
use App\Models\Contact;
use App\Models\Document;
use App\Models\Project;
use App\Support\Alerts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

/** B4 daily-use pack: alerts, documents, Excel import. */
class DailyPackTest extends TestCase
{
    // ---------- Alerts ----------

    public function test_bid_due_tomorrow_alerts_owner_once_and_emails_at_once(): void
    {
        Mail::fake();
        $this->projA->forceFill(['bid_due' => today()->addDay(), 'last_activity_at' => now()])->save();
        Alerts::generate();
        Alerts::generate();
        $this->assertSame(1, Alert::where('user_id', $this->engA->id)->where('kind', 'bid_due')->count());
        $this->assertTrue(Alert::where('kind', 'bid_due')->first()->urgent);
        Mail::assertSent(UrgentAlertMail::class, 1);
        $this->assertSame(0, Alert::where('user_id', $this->engB->id)->count());
    }

    public function test_guarantee_alert_goes_to_owner_and_director_admin(): void
    {
        Mail::fake();
        $this->projA->forceFill(['last_activity_at' => now()])->save();
        $g = $this->projA->guarantees()->make(['kind' => 'EMD', 'amount' => 250000, 'due_on' => today()->addDays(7), 'status' => 'active']);
        $g->save();
        Alerts::generate();
        foreach ([$this->engA, $this->admin, $this->director] as $u) {
            $this->assertDatabaseHas('alerts', ['user_id' => $u->id, 'kind' => 'guarantee_due']);
        }
        $this->assertDatabaseMissing('alerts', ['user_id' => $this->mgrNoida->id]);
    }

    public function test_stale_project_escalates_to_own_branch_manager_only(): void
    {
        Mail::fake();
        Project::query()->update(['last_activity_at' => now()]);
        $this->projA->forceFill(['last_activity_at' => now()->subDays(22)])->save();
        Alerts::generate();
        $this->assertDatabaseHas('alerts', ['user_id' => $this->engA->id, 'kind' => 'stale']);
        $this->assertDatabaseHas('alerts', ['user_id' => $this->mgrDelhi->id, 'kind' => 'escalation']);
        $this->assertDatabaseMissing('alerts', ['user_id' => $this->mgrNoida->id]);
    }

    public function test_summary_email_once_per_person_and_bell_shows_count(): void
    {
        Mail::fake();
        Project::query()->update(['last_activity_at' => now()->subDays(15)]);
        Alerts::generate();
        $this->assertGreaterThan(0, Alerts::sendSummaries());
        Mail::assertSent(AlertsSummaryMail::class, fn ($m) => $m->hasTo($this->engA->email));
        $this->assertSame(0, Alerts::sendSummaries()); // already emailed
        $this->as($this->engA)->get(route('dashboard'))->assertSee('unread', false);
    }

    public function test_alerts_are_private_to_their_person(): void
    {
        $a = new Alert(['kind' => 'stale', 'dedupe_key' => 'x', 'project_id' => $this->projA->id, 'title' => 'Secret A']);
        $a->user_id = $this->engA->id;
        $a->save();
        $this->as($this->engB)->post(route('alerts.open', $a))->assertForbidden();
        $this->as($this->engB)->get(route('alerts.index'))->assertDontSee('Secret A');
        $this->as($this->engA)->post(route('alerts.open', $a))->assertRedirect(route('projects.show', $this->projA));
        $this->assertNotNull($a->fresh()->read_at);
    }

    // ---------- Documents ----------

    public function test_upload_download_and_permissions(): void
    {
        Storage::fake('local');
        $this->as($this->engA)->post(route('documents.store', $this->projA), ['category' => 'boq', 'files' => [UploadedFile::fake()->create('BOQ R0.pdf', 200, 'application/pdf')]])->assertRedirect();
        $doc = Document::first();
        $this->assertSame('BOQ R0.pdf', $doc->original_name);
        $this->assertStringStartsWith('projects/'.$this->projA->id.'/', $doc->path);
        $this->assertStringNotContainsString('BOQ', $doc->path);

        $res = $this->as($this->engA)->get(route('documents.download', $doc))->assertOk();
        $this->assertStringContainsString('attachment', $res->headers->get('Content-Disposition'));
        $this->as($this->engB)->get(route('documents.download', $doc))->assertForbidden();
        $this->as($this->engN)->get(route('documents.download', $doc))->assertForbidden();
        $this->as($this->engB)->post(route('documents.store', $this->projA), ['category' => 'boq', 'files' => [UploadedFile::fake()->create('x.pdf', 10, 'application/pdf')]])->assertForbidden();
        $this->assertDatabaseHas('audit_logs', ['action' => 'document.downloaded']);
    }

    public function test_dangerous_files_are_rejected(): void
    {
        Storage::fake('local');
        foreach ([['shell.php', 'text/x-php'], ['page.html', 'text/html'], ['run.exe', 'application/x-msdownload'], ['big.pdf', 'application/pdf']] as [$name, $mime]) {
            $size = $name === 'big.pdf' ? 26 * 1024 : 10;
            $this->as($this->engA)->post(route('documents.store', $this->projA), ['category' => 'other', 'files' => [UploadedFile::fake()->create($name, $size, $mime)]])->assertSessionHasErrors();
        }
        $this->assertSame(0, Document::count());
    }

    public function test_only_super_removes_documents_and_it_is_soft(): void
    {
        Storage::fake('local');
        $this->as($this->engA)->post(route('documents.store', $this->projA), ['category' => 'po', 'files' => [UploadedFile::fake()->create('PO.pdf', 10, 'application/pdf')]]);
        $doc = Document::first();
        $this->as($this->engA)->delete(route('documents.destroy', $doc))->assertForbidden();
        $this->as($this->mgrDelhi)->delete(route('documents.destroy', $doc))->assertForbidden();
        $this->as($this->admin)->delete(route('documents.destroy', $doc))->assertRedirect();
        $this->assertSoftDeleted($doc);
        $this->assertSame($this->admin->id, Document::withTrashed()->find($doc->id)->deleted_by);
    }

    public function test_won_needs_po_document(): void
    {
        Storage::fake('local');
        $p = $this->projA;
        $this->assertContains('doc:po', $p->missingFor('won'));
        $this->as($this->engA)->post(route('documents.store', $p), ['category' => 'po', 'files' => [UploadedFile::fake()->create('PO.pdf', 10, 'application/pdf')]]);
        $this->assertNotContains('doc:po', $p->fresh()->missingFor('won'));
    }

    // ---------- Import ----------

    private function csv(array $rows): UploadedFile
    {
        $lines = array_map(fn ($r) => implode(',', array_map(fn ($c) => '"'.str_replace('"', '""', $c).'"', $r)), $rows);

        return UploadedFile::fake()->createWithContent('leads.csv', "\xEF\xBB\xBF".implode("\n", $lines));
    }

    public function test_import_needs_permission(): void
    {
        $this->as($this->engA)->get(route('import.index'))->assertForbidden();
        $this->as($this->mgrDelhi)->post(route('import.preview'))->assertForbidden();
        $this->as($this->admin)->get(route('import.index'))->assertOk();
        $this->as($this->admin)->get(route('import.template'))->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
    }

    public function test_preview_saves_nothing_then_commit_imports_and_merges(): void
    {
        Storage::fake('local');
        $file = $this->csv([
            ['Client', 'Contact name', 'Phone', 'Email', 'Project', 'Value', 'Bid due', 'Owner email', 'Source'],
            ['Delhi client', 'Ravi Kumar', '98111 22233', 'ravi@example.com', 'New hospital VRF', '1.2 Cr', '15-01-2027', $this->engA->email, 'CPPP'],
            ['Fresh Builders', 'Ravi Kumar', '+91 9811122233', '', 'Office chiller', '45 L', '', '', 'Referral'],
            ['', 'No client', '', '', '', '', '', '', ''],
            ['Bad Phone Ltd', 'X', '123', 'not-an-email', '', 'abc', '99-99-2027', '', ''],
        ]);
        $before = [Client::count(), Contact::count(), Project::count()];
        $this->as($this->admin)->post(route('import.preview'), ['file' => $file])->assertOk()
            ->assertSee('Nothing has been saved yet')->assertSee('Client is empty')->assertSee('Phone is not valid');
        $this->assertSame($before, [Client::count(), Contact::count(), Project::count()]);

        $this->post(route('import.commit'))->assertRedirect(route('import.index'));
        $this->assertSame($before[0] + 1, Client::count());      // Delhi client merged, Fresh Builders new
        $this->assertSame($before[1] + 1, Contact::count());     // Ravi once, matched by phone the second time
        $this->assertSame($before[2] + 2, Project::count());
        $hosp = Project::where('name', 'New hospital VRF')->first();
        $this->assertSame($this->engA->id, $hosp->owner_id);
        $this->assertSame(12000000, $hosp->value);
        $this->assertSame('2027-01-15', $hosp->bid_due->toDateString());
        $this->assertSame($this->admin->id, Project::where('name', 'Office chiller')->first()->owner_id);
        $this->assertSame('Imported (HV records)', Contact::where('name', 'Ravi Kumar')->first()->source);
        $this->assertDatabaseHas('audit_logs', ['action' => 'import.completed']);
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));

        // Same file again: projects skipped, nothing duplicated.
        $this->as($this->admin)->post(route('import.preview'), ['file' => $file]);
        $this->post(route('import.commit'));
        $this->assertSame($before[2] + 2, Project::count());
    }

    public function test_xlsx_is_read(): void
    {
        Storage::fake('local');
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $z->addFromString('xl/sharedStrings.xml', '<?xml version="1.0"?><sst xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><si><t>Client</t></si><si><t>Project</t></si><si><t>Bid due</t></si><si><t>Excel Client</t></si><si><t>Excel Project</t></si></sst>');
        $z->addFromString('xl/worksheets/sheet1.xml', '<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="s"><v>0</v></c><c r="B1" t="s"><v>1</v></c><c r="C1" t="s"><v>2</v></c></row>'
            .'<row r="2"><c r="A2" t="s"><v>3</v></c><c r="B2" t="s"><v>4</v></c><c r="C2"><v>46402</v></c></row></sheetData></worksheet>');
        $z->close();
        $file = new UploadedFile($path, 'leads.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->as($this->admin)->post(route('import.preview'), ['file' => $file])->assertOk()->assertSee('Excel Client');
        $this->post(route('import.commit'));
        $this->assertSame('2027-01-15', Project::where('name', 'Excel Project')->first()->bid_due->toDateString());
    }

    public function test_bad_files_are_refused(): void
    {
        Storage::fake('local');
        $this->as($this->admin)->post(route('import.preview'), ['file' => UploadedFile::fake()->create('virus.exe', 10)])->assertSessionHasErrors('file');
        $this->as($this->admin)->post(route('import.preview'), ['file' => UploadedFile::fake()->createWithContent('x.xlsx', 'not a zip')])->assertSessionHasErrors('file');
        $this->as($this->admin)->post(route('import.preview'), ['file' => $this->csv([['Name', 'Phone'], ['a', 'b']])])->assertSessionHasErrors('file');
    }
}
