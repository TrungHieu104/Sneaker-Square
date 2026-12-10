<?php

namespace App\Http\Controllers\Frontend;

use App\Console\Commands\GenerateSitemap;
use App\Http\Controllers\Controller;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class SitemapController extends Controller
{
    public function show(): BinaryFileResponse
    {
        abort_unless(is_file(GenerateSitemap::path()), 404);

        return response()->file(GenerateSitemap::path(), ['Content-Type' => 'application/xml; charset=UTF-8']);
    }
}
