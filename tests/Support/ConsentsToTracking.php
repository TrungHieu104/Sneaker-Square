<?php

namespace Tests\Support;

use App\Services\DataConsent;

/**
 * For tests about what gets tracked: the visitor has already agreed on the
 * data collection notice, without which nothing is recorded.
 */
trait ConsentsToTracking
{
    protected function withTrackingConsent(): static
    {
        return $this->withUnencryptedCookie(DataConsent::COOKIE, DataConsent::cookieValue(true));
    }
}
