<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Project;
use App\Support\Audit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;

class DocumentController extends Controller
{
    public function store(Request $request, Project $project)
    {
        $this->authorize('update', $project);
        $cfg = config('crm.documents');
        $data = $request->validate([
            'category' => ['required', Rule::in(array_keys($cfg['categories']))],
            'files' => ['required', 'array', 'max:10'],
            // Checked by real content type and by extension; size limit per file.
            'files.*' => ['required', File::types($cfg['extensions'])->max($cfg['max_kb']), 'extensions:'.implode(',', $cfg['extensions'])],
        ], ['files.*' => 'Allowed: '.implode(', ', $cfg['extensions']).', up to '.($cfg['max_kb'] / 1024).' MB each.']);

        foreach ($request->file('files') as $file) {
            $ext = strtolower($file->getClientOriginalExtension());
            // Random name on the private disk: the original name is never used as a path.
            $path = $file->storeAs('projects/'.$project->id, Str::random(40).'.'.$ext, 'local');
            $doc = new Document(['category' => $data['category']]);
            $doc->project_id = $project->id;
            $doc->uploaded_by = $request->user()->id;
            $doc->original_name = $this->cleanName($file->getClientOriginalName(), $ext);
            $doc->path = $path;
            $doc->mime = (string) $file->getMimeType();
            $doc->size = (int) $file->getSize();
            $doc->sha256 = hash_file('sha256', $file->getRealPath());
            $doc->save();
            Audit::log('document.uploaded', $doc, ['project_id' => $project->id, 'category' => $doc->category]);
        }
        $project->forceFill(['last_activity_at' => now()])->save();

        return redirect()->route('projects.show', [$project, 'tab' => 'documents'])->with('status', 'Uploaded.');
    }

    public function download(Request $request, Document $document)
    {
        $this->authorize('view', $document->project);
        abort_unless(Storage::disk('local')->exists($document->path), 404);
        Audit::log('document.downloaded', $document, ['project_id' => $document->project_id]);

        // Always a download (never rendered inline), so an uploaded file can't run as a page.
        return Storage::disk('local')->download($document->path, $document->original_name, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** Admin/director only. Soft delete keeps the file and the record for the audit trail. */
    public function destroy(Request $request, Document $document)
    {
        abort_unless($request->user()->isSuper(), 403);
        $this->authorize('view', $document->project);
        $document->deleted_by = $request->user()->id;
        $document->save();
        $document->delete();
        Audit::log('document.deleted', $document, ['project_id' => $document->project_id, 'name' => $document->original_name]);

        return redirect()->route('projects.show', [$document->project_id, 'tab' => 'documents'])->with('status', 'Removed.');
    }

    private function cleanName(string $name, string $ext): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $base = preg_replace('/[^\pL\pN \-_.()]+/u', '_', $base) ?: 'file';

        return Str::limit(trim($base, ' ._'), 150, '').'.'.$ext;
    }
}
