<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Project;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function index(Request $request)
    {
        // Only the POST body is read: search terms are never taken from the URL (F-8).
        $q = $request->isMethod('post') ? trim((string) $request->post('q', '')) : '';
        $q = mb_substr($q, 0, 100);
        $user = $request->user();
        $results = ['projects' => collect(), 'clients' => collect(), 'contacts' => collect()];
        if (mb_strlen($q) >= 2) {
            $term = '%'.str_replace(['%', '_'], ['\%', '\_'], $q).'%';
            $results['projects'] = Project::visibleTo($user)->with('client:id,name')
                ->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('tender_ref', 'like', $term))->limit(10)->get();
            $results['clients'] = Client::visibleTo($user)->where('name', 'like', $term)->limit(10)->get();
            $results['contacts'] = Contact::visibleTo($user)->whereNull('erased_at')
                ->where(fn ($w) => $w->where('name', 'like', $term)->orWhere('email', 'like', $term)->orWhere('phone', 'like', $term))->with('client:id,name')->limit(10)->get();
        }

        return view('search', ['q' => $q] + $results);
    }
}
