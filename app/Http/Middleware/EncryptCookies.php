<?php

namespace App\Http\Middleware;

use App\Services\DataConsent;
use Illuminate\Cookie\Middleware\EncryptCookies as Middleware;

class EncryptCookies extends Middleware
{
    /**
     * The names of the cookies that should not be encrypted.
     *
     * @var array<int, string>
     */
    protected $except = [
        'ckCsrfToken',
        // Read by the page's script, which cannot decrypt it.
        DataConsent::COOKIE,
    ];
}
