<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The old search address. Searching itself happens on the product listing,
 * where the filter column narrows it further.
 */
class SearchController extends Controller
{
    public function search(Request $request): RedirectResponse
    {
        return redirect()->route('product.page', $request->only('keyword'), 301);
    }
}
