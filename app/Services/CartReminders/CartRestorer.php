<?php

namespace App\Services\CartReminders;

use App\Enums\OrderStatus;
use App\Models\CartReminderModel;
use App\Models\OrderModel;
use App\Services\CartPricingService;
use App\Services\ShopSettings;
use Illuminate\Contracts\Session\Session;

/**
 * What the reminder's button does: put the cart the email showed back into
 * the session, and apply the reminder's coupon if it can still be used.
 */
class CartRestorer
{
    public function __construct(
        private readonly CartLines $lines,
        private readonly CartPricingService $pricing,
        private readonly ShopSettings $settings,
    ) {}

    /**
     * Merged into whatever the session cart already holds; a pair in both
     * keeps the larger quantity rather than adding the two.
     */
    public function restore(CartReminderModel $reminder, Session $session): CartRestoration
    {
        if ($this->expired($reminder)) {
            return new CartRestoration(expired: true);
        }

        $reminder->clicked_at ??= now();
        $reminder->opened_at ??= $reminder->clicked_at;
        $reminder->save();

        $sellable = $this->lines->sellable($reminder->lines);
        $cart = (array) $session->get('cart', []);

        foreach ($sellable as $line) {
            $index = collect($cart)->search(fn (array $item) => ($item['proSlug'] ?? null) === $line['product']->pro_slug
                && (string) ($item['size_id'] ?? '') === (string) $line['size_id']
                && (string) ($item['color_id'] ?? '') === (string) $line['color_id']);

            if ($index !== false) {
                $cart[$index]['quantity'] = max((int) $cart[$index]['quantity'], $line['quantity']);

                continue;
            }

            $cart[] = [
                'proSlug' => $line['product']->pro_slug,
                'pro_name' => $line['product']->pro_name,
                'quantity' => $line['quantity'],
                'color_id' => $line['color_id'],
                'size_id' => $line['size_id'],
                'pro_price' => $line['price'],
            ];
        }

        $session->put('cart', $cart);

        $subtotal = array_sum(array_map(fn (array $item) => (int) $item['pro_price'] * (int) $item['quantity'], $cart));

        $couponUsable = $this->pricing->couponIsUsable($reminder->coupon, $subtotal);

        if ($couponUsable) {
            $session->put('coupon_data', $reminder->coupon);
        }

        return new CartRestoration(
            restored: count($sellable),
            someMissing: $this->lines->pairs($sellable) < $this->lines->pairs($reminder->lines),
            couponLost: $reminder->coupon_id !== null && ! $couponUsable,
        );
    }

    /**
     * An old email stays in the inbox long after its cart has stopped meaning
     * anything: the customer has since bought, or the cart is older than any
     * reminder would be sent for. A cancelled order bought nothing.
     */
    private function expired(CartReminderModel $reminder): bool
    {
        return $reminder->sent_at->lt(now()->subDays($this->settings->cartReminder()['max_age_days']))
            || OrderModel::where('user_id', $reminder->user_id)
                ->where('created_at', '>=', $reminder->sent_at)
                ->where('order_status', '!=', OrderStatus::Cancelled)
                ->exists();
    }
}
