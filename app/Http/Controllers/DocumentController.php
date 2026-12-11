<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Project;
use App\Support\Audit;
use App\Support\DocumentStore;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class DocumentController extends Controller
{
    public function store(Request $request, Project $project)
    {
        $this->authorize('create', [Document::class, $project]);
        $cfg = config('crm.documents');
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys($cfg['categories']))],
            'files' => ['required', 'array', 'max:10'],
            // Checked by real content type and by extension; size limit per file.
            'files.*' => ['required', File::types($cfg['extensions'])->max($cfg['max_kb']), 'extensions:'.implode(',', $cfg['extensions'])],
        ], ['files.*' => 'Allowed: '.implode(', ', $cfg['extensions']).', up to '.($cfg['max_kb'] / 1024).' MB each.']);

        foreach ($request->file('files') as $file) {
            DocumentStore::store($project, $file, $data['category'], $request->user());
        }
        $project->forceFill(['last_activity_at' => now()])->save();

        return redirect()->route('projects.show', [$project, 'tab' => 'documents'])->with('status', 'Uploaded.');
    }

    public function download(Request $request, Document $document)
    {
        $this->authorize('view', $document);
        $disk = Storage::disk(config('crm.documents.disk'));
        abort_unless($disk->exists($document->path), 404);
        Audit::log('document.downloaded', $document, ['project_id' => $document->project_id]);

        // Always a download (never rendered inline), so an uploaded file can't run as a page.
        return $disk->download($document->path, $document->original_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Site photos shown inline as thumbnails. Only real JPEG/PNG/WEBP, checked from the stored bytes. */
    public function photo(Request $request, Document $document)
    {
        $this->authorize('view', $document);
        $disk = Storage::disk(config('crm.documents.disk'));
        abort_unless($document->category === 'photo' && $disk->exists($document->path), 404);
        $fh = $disk->readStream($document->path);
        $head = $fh ? (string) fread($fh, 4096) : '';
        if ($fh) {
            fclose($fh);
        }
        $mime = (new \finfo(FILEINFO_MIME_TYPE))->buffer($head);
        abort_unless(in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true), 404);

        return $disk->response($document->path, null, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'",
        ]);
    }

    /** Admin/director only. Soft delete keeps the file and the record for the audit trail. */
    public function destroy(Request $request, Document $document)
    {
        $this->authorize('delete', $document);
        $document->deleted_by = $request->user()->id;
        $document->save();
        $document->delete();
        Audit::log('document.deleted', $document, ['project_id' => $document->project_id, 'name' => $document->original_name]);

        return redirect()->route('projects.show', [$document->project_id, 'tab' => 'documents'])->with('status', 'Removed.');
    }
}
