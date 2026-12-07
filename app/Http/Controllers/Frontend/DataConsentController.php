<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Http\Requests\Frontend\DataConsentRequest;
use App\Services\DataConsent;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

class DataConsentController extends Controller
{
    /**
     * The notice posts here by script; the plain form post is the fallback
     * when the script's request fails.
     */
    public function store(DataConsentRequest $request, DataConsent $consent): Response|RedirectResponse
    {
        $consent->record($request, $request->allowsAnalytics());

        return $request->expectsJson() ? response()->noContent() : back();
    }
}
