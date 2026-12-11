<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Support\Duplicates;

/** Look-alike clients and contacts across the whole CRM (admin/director only). */
class DuplicateController extends Controller
{
    public function index()
    {
        return view('admin.duplicates', Duplicates::report());
    }
}
