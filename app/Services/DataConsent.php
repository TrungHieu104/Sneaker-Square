<?php

namespace App\Services;

use App\Models\DataConsentModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;

/**
 * Whether this browser agreed to have its visits tracked for recommendations
 * and statistics. Silence is not consent: until the visitor chooses, nothing
 * is tracked.
 */
final class DataConsent
{
    public const COOKIE = 'ss_consent';

    /**
     * Raised whenever the notice says something new, so every visitor is
     * asked again rather than held to wording they never saw.
     */
    public const VERSION = 1;

    private const MINUTES = 60 * 24 * 365;

    private const USER_AGENT_LENGTH = 255;

    public static function cookieValue(bool $analytics): string
    {
        return self::VERSION.'.'.($analytics ? '1' : '0');
    }

    public function allowsAnalytics(Request $request): bool
    {
        return $request->cookie(self::COOKIE) === self::cookieValue(true);
    }

    public function record(Request $request, bool $analytics): void
    {
        DataConsentModel::create([
            'user_id' => Auth::id(),
            'analytics' => $analytics,
            'notice_version' => self::VERSION,
            'ip' => $request->ip(),
            'user_agent' => Str::limit((string) $request->userAgent(), self::USER_AGENT_LENGTH, ''),
            'created_at' => now(),
        ]);

        // The page's script reads it to decide whether to show the notice.
        Cookie::queue(Cookie::make(self::COOKIE, self::cookieValue($analytics), self::MINUTES, null, null, null, false));

        if (! $analytics) {
            Cookie::queue(Cookie::forget(UserEventLog::COOKIE));
        }
    }
}
