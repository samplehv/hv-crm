<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Branch;
use App\Support\Audit;
use Illuminate\Http\Request;

class BranchController extends Controller
{
    public function index()
    {
        return view('admin.branches', ['branches' => Branch::withCount('users')->orderBy('name')->get()]);
    }

    public function store(Request $request)
    {
        $data = $request->validate(['name' => ['required', 'string', 'max:80', 'unique:branches,name'], 'city' => ['nullable', 'string', 'max:80']]);
        $b = Branch::create($data);
        Audit::log('branch.created', $b);

        return back()->with('status', 'Branch added.');
    }
}
