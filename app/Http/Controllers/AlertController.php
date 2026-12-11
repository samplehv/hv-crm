<?php

namespace App\Http\Controllers;

use App\Models\Alert;
use Illuminate\Http\Request;

class AlertController extends Controller
{
    public function index(Request $request)
    {
        $alerts = $request->user()->alerts()->with('project:id,name')->limit(100)->get();

        return view('alerts.index', ['alerts' => $alerts]);
    }

    /** Mark one as read and go to its project. */
    public function open(Request $request, Alert $alert)
    {
        $this->authorize('view', $alert);
        $alert->forceFill(['read_at' => $alert->read_at ?? now()])->save();
        if ($alert->project_id && $alert->project && $request->user()->can('view', $alert->project)) {
            return redirect()->route('projects.show', $alert->project_id);
        }
        // Links are written by Alerts::generate() as in-app paths only; never follow anything else.
        if ($alert->link && preg_match('#^/[A-Za-z0-9/_-]+$#', $alert->link) && ! str_starts_with($alert->link, '//')) {
            return redirect($alert->link);
        }

        return redirect()->route('alerts.index');
    }

    public function readAll(Request $request)
    {
        $request->user()->alerts()->whereNull('read_at')->update(['read_at' => now()]);

        return back()->with('status', 'All marked as read.');
    }
}
