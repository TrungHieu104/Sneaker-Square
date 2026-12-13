<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Services\SearchKeyword;
use App\Services\SearchSuggestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The search panel's suggestions, and the old search address. Searching itself
 * happens on the product listing, where the filter column narrows it further.
 */
class SearchController extends Controller
{
    public function search(Request $request): RedirectResponse
    {
        return redirect()->route('product.page', $request->only('keyword'), 301);
    }

    public function suggest(Request $request, SearchSuggestions $suggestions): JsonResponse
    {
        $keyword = SearchKeyword::clean($this->queryText($request, 'keyword'));

        return response()->json(mb_strlen($keyword) < SearchSuggestions::MIN_LENGTH
            ? $suggestions->starters()
            : $suggestions->forKeyword($keyword));
    }
}
