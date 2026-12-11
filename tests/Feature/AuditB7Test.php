<?php

namespace Tests\Feature;

use App\Models\Contact;
use App\Models\Document;
use App\Models\Project;
use App\Models\RolePermission;
use App\Models\Target;
use App\Support\Access;
use App\Support\SheetReader;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

/** Regression tests for Antigravity findings F-13 to F-18 (batch B7). */
class AuditB7Test extends TestCase
{
    private function xlsx(string $sheetXml): string
    {
        $path = tempnam(sys_get_temp_dir(), 'x').'.xlsx';
        $z = new ZipArchive;
        $z->open($path, ZipArchive::CREATE);
        $z->addFromString('[Content_Types].xml', '<?xml version="1.0"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"/>');
        $z->addFromString('xl/worksheets/sheet1.xml', $sheetXml);
        $z->close();

        return $path;
    }

    private function csv(array $rows): UploadedFile
    {
        $lines = array_map(fn ($r) => implode(',', array_map(fn ($c) => '"'.str_replace('"', '""', $c).'"', $r)), $rows);

        return UploadedFile::fake()->createWithContent('leads.csv', implode("\n", $lines));
    }

    // F-13
    public function test_xlsx_with_huge_column_reference_is_refused(): void
    {
        $path = $this->xlsx('<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="ZZZZ1" t="inlineStr"><is><t>x</t></is></c></row></sheetData></worksheet>');
        $this->expectException(RuntimeException::class);
        SheetReader::read($path, 'xlsx', 100);
    }

    public function test_xlsx_with_doctype_is_refused(): void
    {
        $path = $this->xlsx('<?xml version="1.0"?><!DOCTYPE x [<!ENTITY a "aaaa">]><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="A1" t="inlineStr"><is><t>&a;</t></is></c></row></sheetData></worksheet>');
        $this->expectException(RuntimeException::class);
        SheetReader::read($path, 'xlsx', 100);
    }

    public function test_crafted_xlsx_upload_shows_a_friendly_error(): void
    {
        Storage::fake('local');
        $path = $this->xlsx('<?xml version="1.0"?><worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>'
            .'<row r="1"><c r="ZZZZ1" t="inlineStr"><is><t>x</t></is></c></row></sheetData></worksheet>');
        $file = new UploadedFile($path, 'leads.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);
        $this->as($this->admin)->post(route('import.preview'), ['file' => $file])->assertSessionHasErrors('file');
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    // F-14
    private function letManagersImport(bool $reassign = true): void
    {
        RolePermission::updateOrCreate(['role' => 'sales_manager', 'permission' => 'import.data'], ['allowed' => true]);
        RolePermission::updateOrCreate(['role' => 'sales_manager', 'permission' => 'projects.reassign'], ['allowed' => $reassign]);
        Access::forget();
    }

    public function test_import_does_not_reveal_projects_the_user_cannot_see(): void
    {
        Storage::fake('local');
        $this->letManagersImport();
        $ho = $this->makeClient('Head Office Client', null, $this->admin);
        $this->makeProject('Secret Noida Job', $this->engN, $ho);
        $this->as($this->mgrDelhi)->post(route('import.preview'), ['file' => $this->csv([['Client', 'Project'], ['Head Office Client', 'Secret Noida Job']])])
            ->assertOk()->assertDontSee('already exists');
    }

    public function test_owner_email_needs_reassign_permission(): void
    {
        Storage::fake('local');
        $this->letManagersImport(false);
        $this->as($this->mgrDelhi)->post(route('import.preview'), ['file' => $this->csv([['Client', 'Project', 'Owner email'], ['New Co', 'Job One', $this->engA->email]])]);
        $this->post(route('import.commit'))->assertRedirect(route('import.index'));
        $this->assertSame($this->mgrDelhi->id, Project::where('name', 'Job One')->value('owner_id'));

        $this->letManagersImport(true);
        $this->as($this->mgrDelhi)->post(route('import.preview'), ['file' => $this->csv([['Client', 'Project', 'Owner email'], ['New Co', 'Job Two', $this->engA->email]])]);
        $this->post(route('import.commit'));
        $this->assertSame($this->engA->id, Project::where('name', 'Job Two')->value('owner_id'));
    }

    // F-15
    public function test_import_commit_runs_once_and_respects_the_lock(): void
    {
        Storage::fake('local');
        $file = $this->csv([['Client', 'Project'], ['Lock Co', 'Lock Job']]);
        $this->as($this->admin)->post(route('import.preview'), ['file' => $file]);

        $lock = Cache::lock('import:'.$this->admin->id, 120);
        $this->assertTrue($lock->get());
        $this->post(route('import.commit'))->assertSessionHasErrors('file');
        $this->assertSame(0, Project::where('name', 'Lock Job')->count());
        $lock->release();

        $this->post(route('import.commit'))->assertRedirect(route('import.index'));
        $this->post(route('import.commit'))->assertSessionHasErrors('file'); // second click: nothing left to run
        $this->assertSame(1, Project::where('name', 'Lock Job')->count());
        $this->assertSame([], Storage::disk('local')->allFiles('imports'));
    }

    // F-16
    public function test_targets_save_all_or_nothing(): void
    {
        $m = now()->format('Y-m');
        $this->as($this->admin)->post(route('targets.update'), ['t' => [
            $this->engA->id => [$m => '25 L'],
            $this->engB->id => [$m => 'lots'],
        ]])->assertSessionHasErrors('t');
        $this->assertSame(0, Target::count());
        $this->assertDatabaseMissing('audit_logs', ['action' => 'targets.updated']);
    }

    // F-17
    public function test_document_policy_rules(): void
    {
        Storage::fake('local');
        $this->as($this->engA)->post(route('documents.store', $this->projA), ['category' => 'boq', 'files' => [UploadedFile::fake()->create('boq.pdf', 20, 'application/pdf')]]);
        $doc = Document::firstOrFail();
        $this->assertTrue($this->engA->can('view', $doc));
        $this->assertFalse($this->engN->can('view', $doc));
        $this->assertFalse($this->engA->can('delete', $doc));
        $this->assertFalse($this->mgrDelhi->can('delete', $doc));
        $this->assertTrue($this->director->can('delete', $doc));
        $this->assertFalse($this->engN->can('create', [Document::class, $this->projA]));
    }

    // F-18
    public function test_imported_contact_can_be_edited_and_erase_clears_whatsapp_consent(): void
    {
        $c = $this->makeContact('Ravi Kumar', $this->engA, $this->client);
        $c->forceFill(['source' => 'Imported (HV records)', 'whatsapp_consent_at' => now(), 'whatsapp_consent_by' => $this->engA->id])->save();
        $this->as($this->engA)->put(route('contacts.update', $c), [
            'name' => 'Ravi Kumar', 'client_id' => $this->client->id, 'phone' => '9811122233', 'source' => 'Imported (HV records)', 'purpose' => 'Sales follow-up',
        ])->assertSessionHasNoErrors();
        $this->as($this->admin)->post(route('contacts.erase', $c), ['confirm_name' => 'Ravi Kumar'])->assertRedirect();
        $c->refresh();
        $this->assertNull($c->whatsapp_consent_at);
        $this->assertNull($c->whatsapp_consent_by);
    }
}
