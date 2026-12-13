<?php

namespace App\Services\CartReminders;

/**
 * How a restore link went, in the words the customer is shown.
 */
final class CartRestoration
{
    private const EXPIRED = 'Liên kết khôi phục giỏ hàng này đã hết hiệu lực.';

    private const NOTHING_LEFT = 'Rất tiếc, các sản phẩm trong giỏ đã hết hàng hoặc ngừng bán.';

    private const RESTORED = 'Giỏ hàng của bạn đã được khôi phục.';

    private const SOME_MISSING = 'Có sản phẩm đã hết hàng hoặc không đủ số lượng.';

    private const COUPON_LOST = 'Tuy nhiên, mã giảm giá không còn dùng được.';

    public function __construct(
        public readonly bool $expired = false,
        public readonly int $restored = 0,
        public readonly bool $someMissing = false,
        public readonly bool $couponLost = false,
    ) {}

    public function icon(): string
    {
        return match (true) {
            $this->expired || $this->restored === 0 => 'info',
            $this->someMissing || $this->couponLost => 'warning',
            default => 'success',
        };
    }

    public function message(): string
    {
        if ($this->expired) {
            return self::EXPIRED;
        }

        if ($this->restored === 0) {
            return self::NOTHING_LEFT;
        }

        return implode(' ', array_filter([
            self::RESTORED,
            $this->someMissing ? self::SOME_MISSING : null,
            $this->couponLost ? self::COUPON_LOST : null,
        ]));
    }
}
