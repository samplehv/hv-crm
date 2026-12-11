<?php

namespace App\Support;

use App\Models\Document;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

/** Saves an already-validated upload to the private disk under a random name, and logs it. */
class DocumentStore
{
    public static function store(Project $project, UploadedFile $file, string $category, User $user, ?int $activityId = null): Document
    {
        $ext = strtolower($file->getClientOriginalExtension());
        $path = $file->storeAs('projects/'.$project->id, Str::random(40).'.'.$ext, config('crm.documents.disk'));
        $doc = new Document(['category' => $category]);
        $doc->project_id = $project->id;
        $doc->activity_id = $activityId;
        $doc->uploaded_by = $user->id;
        $doc->original_name = self::cleanName($file->getClientOriginalName(), $ext);
        $doc->path = $path;
        $doc->mime = (string) $file->getMimeType();
        $doc->size = (int) $file->getSize();
        $doc->sha256 = hash_file('sha256', $file->getRealPath());
        $doc->save();
        Audit::log('document.uploaded', $doc, ['project_id' => $project->id, 'category' => $category]);

        return $doc;
    }

    public static function cleanName(string $name, string $ext): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $base = preg_replace('/[^\pL\pN \-_.()]+/u', '_', $base) ?: 'file';

        return Str::limit(trim($base, ' ._'), 150, '').'.'.$ext;
    }
}
