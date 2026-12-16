<?php

namespace App\Http\Controllers\Workspace;

use App\Http\Controllers\Controller;
use App\Services\Search\GlobalSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Global search across the user's own records (search.view; each module also needs its own view key). */
class SearchController extends Controller
{
    public function __invoke(Request $request, GlobalSearch $search): View
    {
        $term = mb_substr(trim((string) $request->query('q', '')), 0, 100);

        return view('workspace.search.index', [
            'term' => $term,
            'results' => $search->search($request->user(), $term),
        ]);
    }
}
