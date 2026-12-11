<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Support\Audit;
use Illuminate\Http\Request;

class AuditController extends Controller
{
    public function index(Request $request)
    {
        $f = $request->validate(['action' => ['nullable', 'string', 'max:60', 'regex:/^[a-z_.]+$/']]);
        $q = AuditLog::with('user:id,name')->orderByDesc('id');
        if (! empty($f['action'])) {
            $q->where('action', 'like', $f['action'].'%');
        }

        return view('admin.audit', ['logs' => $q->paginate(50)->withQueryString(), 'broken' => Audit::verify(), 'f' => $f]);
    }
}
