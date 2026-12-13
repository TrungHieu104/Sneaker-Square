<?php

namespace App\Services\CartReminders;

use App\Models\CartReminderModel;
use Illuminate\Support\Carbon;

/**
 * A cart one account filled and never checked out, rebuilt from its events.
 */
final class AbandonedCart
{
    /**
     * @param  list<array{pro_id: int, size_id: ?int, color_id: ?int, quantity: int}>  $lines
     */
    public function __construct(
        public readonly int $userId,
        public readonly string $key,
        public readonly array $lines,
        public readonly Carbon $lastActivity,
        public readonly ?Carbon $startedAt = null,
    ) {}

    /**
     * Whether a reminder was about this cart. The key alone will not do: it
     * names the cart's first event, and guest events from another browser
     * joining the account at login can put an older one in front of it.
     */
    public function owns(CartReminderModel $reminder): bool
    {
        return $reminder->cart_key === $this->key
            || ($this->startedAt !== null && $reminder->sent_at->gte($this->startedAt));
    }
}
