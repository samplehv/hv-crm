<?php

namespace App\Http\Controllers;

use App\Models\SavedView;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SavedViewController extends Controller
{
    public function store(Request $request)
    {
        $user = $request->user();
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'view' => ['nullable', Rule::in(['open', 'mine', 'week', 'stale', 'nostep', 'won', 'lost', 'all'])],
            'pipeline' => ['nullable', Rule::in(array_keys(config('crm.pipelines')))],
            'stage' => ['nullable', 'string', 'max:30'],
            'owner' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:100'],
            'layout' => ['nullable', Rule::in(['list', 'board'])],
        ]);
        if (SavedView::where('user_id', $user->id)->count() >= SavedView::MAX_PER_USER) {
            throw ValidationException::withMessages(['name' => 'You can keep up to '.SavedView::MAX_PER_USER.' saved views. Remove one first.']);
        }
        $v = new SavedView(['name' => $data['name'], 'params' => array_filter(array_intersect_key($data, array_flip(SavedView::KEYS)), fn ($x) => $x !== null && $x !== '')]);
        $v->user_id = $user->id;
        $v->save();

        return redirect()->route('projects.index', $v->params)->with('status', 'View saved.');
    }

    public function destroy(Request $request, SavedView $savedView)
    {
        $this->authorize('delete', $savedView);
        $savedView->delete();

        return redirect()->route('projects.index')->with('status', 'View removed.');
    }
}
