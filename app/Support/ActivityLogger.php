<?php

namespace App\Support;

use App\Models\Activity;
use App\Models\Project;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\File;
use Illuminate\Validation\ValidationException;

/** Validates and saves a call / visit / note, with optional GPS, photos and follow-up task. */
class ActivityLogger
{
    public static function rules(): array
    {
        $f = config('crm.field');

        return [
            'type' => ['required', Rule::in(array_keys(config('crm.activity_types')))],
            'outcome' => ['nullable', Rule::in(config('crm.outcomes'))],
            'body' => ['nullable', 'string', 'max:2000'],
            'lat' => ['nullable', 'numeric', 'between:-90,90'],
            'lng' => ['nullable', 'numeric', 'between:-180,180'],
            'follow_up' => ['nullable', 'date', 'after_or_equal:today'],
            'photos' => ['nullable', 'array', 'max:'.$f['visit_photos_max']],
            'photos.*' => [File::types($f['photo_types'])->max(15 * 1024), 'extensions:'.implode(',', $f['photo_types'])],
        ];
    }

    public static function log(Request $request, Project $project): Activity
    {
        $data = $request->validate(self::rules(), ['photos.*' => 'Photos must be JPG, PNG, WEBP or HEIC, up to 15 MB each.']);
        $photos = $request->file('photos') ?? [];
        if ($data['type'] === 'site_visit' && config('crm.field.visit_photo_required') && ! $photos) {
            throw ValidationException::withMessages(['photos' => 'Add at least one site photo.']);
        }
        if ($photos && $data['type'] !== 'site_visit') {
            throw ValidationException::withMessages(['photos' => 'Photos can be added to site visits only.']);
        }
        /** @var User $user */
        $user = $request->user();

        return DB::transaction(function () use ($project, $data, $user, $photos) {
            $a = $project->activities()->make(collect($data)->only(['type', 'outcome', 'body', 'lat', 'lng'])->all());
            $a->user_id = $user->id;
            $a->contact_id = $project->contact_id;
            $a->save();
            foreach ($photos as $file) {
                DocumentStore::store($project, $file, 'photo', $user, $a->id);
            }
            $project->forceFill(['last_activity_at' => now()])->save();
            if (! empty($data['follow_up'])) {
                $t = $project->tasks()->make(['title' => 'Follow up: '.$project->name, 'due_on' => $data['follow_up']]);
                $t->assignee_id = $user->id;
                $t->created_by = $user->id;
                $t->branch_id = $project->branch_id;
                $t->save();
            }

            return $a;
        });
    }
}
