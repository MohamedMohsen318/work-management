<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\SearchRequest;
use App\Services\SearchService;
use Illuminate\View\View;

class SearchController extends Controller
{
    public function __invoke(SearchRequest $request, SearchService $search): View
    {
        $term = $request->term();

        return view('search', [
            'term' => $term,
            'results' => $term === '' ? null : $search->search($term, $request->user()),
        ]);
    }
}
