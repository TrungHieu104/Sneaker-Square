<?php

namespace App\Services;

use App\Models\OrderModel;
use App\Models\UserEventModel;
use App\Models\UserModel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Throwable;

/**
 * Writes down what shoppers do, for the BI and CI features to read back.
 *
 * Recording never gets in the shopper's way: a failed write is reported and
 * the request carries on, because a lost analytics row costs far less than the
 * add-to-cart it was describing.
 */
class UserEventLog
{
    public const COOKIE = 'ss_vid';

    private const COOKIE_MINUTES = 60 * 24 * 365;

    private const ID_LENGTH = 40;

    private const URL_LENGTH = 2048;

    private const RETURNING = 'events.returning';

    // A click this long after the block was shown still came from it.
    private const OFFER_DAYS = 7;

    // Search crawlers, link previews, and tools. "cubot" is a phone brand.
    private const AUTOMATED = '/(?<!cu)bot|crawl|spider|slurp|facebookexternalhit|externalagent|headlesschrome|lighthouse|curl|wget|python-requests|preview|^whatsapp/i';

    public function __construct(private readonly DataConsent $consent) {}

    /**
     * Read at the moment of use rather than held: a service built for one
     * request must not go on reporting that request's visitor for the next.
     */
    private function request(): Request
    {
        return request();
    }

    /**
     * Gives the visitor an id, from their cookie or a new one, for the rest of
     * the request to record under. Machines and visitors who have not agreed
     * to tracking get none and so record nothing.
     */
    public function identify(): ?string
    {
        if ($this->isAutomated()) {
            return null;
        }

        if (! $this->consent->allowsAnalytics($this->request())) {
            // An id handed out before the notice existed was never agreed to.
            if ($this->request()->cookies->has(self::COOKIE)) {
                Cookie::queue(Cookie::forget(self::COOKIE));
            }

            return null;
        }

        $id = $this->request()->cookie(self::COOKIE);

        if (! is_string($id) || ! preg_match('/^[A-Za-z0-9]{'.self::ID_LENGTH.'}$/', $id)) {
            $id = Str::random(self::ID_LENGTH);
            Cookie::queue(self::COOKIE, $id, self::COOKIE_MINUTES);
        }

        $this->request()->attributes->set(self::COOKIE, $id);

        return $id;
    }

    /**
     * No person behind this request: a HEAD only asks about a page, and a
     * browser always says what it is.
     */
    public function isAutomated(): bool
    {
        $agent = (string) $this->request()->userAgent();

        return $this->request()->isMethod('HEAD') || $agent === '' || preg_match(self::AUTOMATED, $agent) === 1;
    }

    /**
     * @param  array{pro_id?: int|string|null, size_id?: int|string|null, color_id?: int|string|null, order_id?: int|null, meta?: array<string, mixed>}  $fields
     */
    public function record(string $type, array $fields = []): void
    {
        $visitor = $this->visitorId();

        if ($visitor === null) {
            return;
        }

        $this->write($type, $fields + [
            'session_id' => $visitor,
            'user_id' => Auth::id(),
            'device' => $this->device(),
            'ip' => $this->request()->ip(),
        ]);
    }

    /**
     * For what one shopper repeats without it meaning more: reaching for a
     * sold-out size five times is one person wanting it, not five.
     *
     * @param  array{pro_id: int|string, size_id?: int|string|null, color_id?: int|string|null, meta?: array<string, mixed>}  $fields
     */
    public function recordOncePerDay(string $type, array $fields): void
    {
        $seen = UserEventModel::where('session_id', $this->visitorId())
            ->where('event_type', $type)
            ->where('pro_id', $fields['pro_id'])
            ->where('size_id', $fields['size_id'] ?? null)
            ->where('color_id', $fields['color_id'] ?? null)
            ->where('created_at', '>=', now()->startOfDay())
            ->exists();

        if (! $seen) {
            $this->record($type, $fields);
        }
    }

    /**
     * The redirect about to be sent lands on a page the shopper is already on,
     * so it is not a new look at that page.
     */
    public function markReturning(): void
    {
        session()->flash(self::RETURNING, true);
    }

    public function isReturning(): bool
    {
        return session()->has(self::RETURNING);
    }

    /**
     * Whether this shopper was shown the product in that recommendation block.
     */
    public function wasOffered(int $productId, string $source): bool
    {
        $userId = Auth::id();

        return UserEventModel::query()
            ->mine($this->visitorId(), $userId === null ? null : (int) $userId)
            ->where('event_type', UserEventModel::RECOMMEND)
            ->where('created_at', '>=', now()->subDays(self::OFFER_DAYS))
            ->get(['meta'])
            ->contains(fn (UserEventModel $shown) => ($shown->meta['source'] ?? null) === $source
                && in_array($productId, $shown->meta['pro_ids'] ?? [], true));
    }

    /**
     * One row per line of the order, so what sold can be read per size and
     * colour like everything else.
     *
     * Called wherever an order turns into a sale, and safe to call twice: the
     * gateway's server call and the customer's return both report the same
     * payment. The visitor is taken from the place_order row because that
     * server call carries no cookie.
     */
    public function recordPurchase(OrderModel $order): void
    {
        if (UserEventModel::where('event_type', UserEventModel::PURCHASE)->where('order_id', $order->order_id)->exists()) {
            return;
        }

        $placed = UserEventModel::where('event_type', UserEventModel::PLACE_ORDER)
            ->where('order_id', $order->order_id)
            ->first();
        $visitor = $placed->session_id ?? $this->visitorId();

        if ($visitor === null) {
            return;
        }

        foreach ($order->orderDetail as $line) {
            $this->write(UserEventModel::PURCHASE, [
                'session_id' => $visitor,
                'user_id' => $order->user_id,
                'pro_id' => $line->pro_id,
                'size_id' => $line->size_id,
                'color_id' => $line->color_id,
                'order_id' => $order->order_id,
                'meta' => ['quantity' => (int) $line->quantity, 'price' => (int) $line->price],
                'device' => $placed->device ?? $this->device(),
                'ip' => $placed->ip ?? $this->request()->ip(),
            ]);
        }
    }

    /**
     * Hands the guest history of this browser to the account that just
     * logged in on it.
     */
    public function claimFor(UserModel $user): void
    {
        $visitor = $this->visitorId();

        if ($visitor === null) {
            return;
        }

        UserEventModel::where('session_id', $visitor)
            ->whereNull('user_id')
            ->update(['user_id' => $user->user_id]);
    }

    /**
     * The next person on this browser starts as a new visitor, so nothing they
     * do is added to the history of the one who just left.
     */
    public function forgetVisitor(): void
    {
        Cookie::queue(Cookie::forget(self::COOKIE));
    }

    public function visitorId(): ?string
    {
        $id = $this->request()->attributes->get(self::COOKIE);

        return is_string($id) ? $id : null;
    }

    /**
     * @param  array<string, mixed>  $fields
     */
    private function write(string $type, array $fields): void
    {
        // A form post or a beacon happened on the page that sent it, so that
        // page is the event's url rather than the endpoint it posted to.
        $isPage = $this->request()->isMethod('GET');
        // A forged header may hold what the three-byte column refuses outright:
        // bytes that are not UTF-8, or characters of four bytes.
        $referer = preg_replace('/[\x{10000}-\x{10FFFF}]/u', '', mb_scrub((string) $this->request()->headers->get('referer'), 'UTF-8')) ?: null;

        try {
            UserEventModel::create($fields + [
                'event_type' => $type,
                'url' => Str::limit($isPage ? $this->request()->fullUrl() : ($referer ?? $this->request()->fullUrl()), self::URL_LENGTH, ''),
                'referrer' => $isPage && $referer ? Str::limit($referer, self::URL_LENGTH, '') : null,
                'created_at' => now(),
            ]);
        } catch (Throwable $e) {
            report($e);
        }
    }

    private function device(): string
    {
        $agent = (string) $this->request()->userAgent();

        return match (true) {
            (bool) preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $agent) => 'tablet',
            (bool) preg_match('/Mobi|iPhone|Android/i', $agent) => 'mobile',
            default => 'desktop',
        };
    }
}
