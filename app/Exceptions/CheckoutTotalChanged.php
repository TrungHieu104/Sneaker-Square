<?php

namespace App\Exceptions;

use Exception;

/**
 * The order no longer costs what the checkout page showed: a price or the
 * shipping fee moved, or the coupon stopped being usable. Nothing is written, and
 * the customer is sent back to see the new figure before agreeing to it.
 */
class CheckoutTotalChanged extends Exception
{
    public const MESSAGE = 'Tổng tiền đơn hàng vừa thay đổi do giá sản phẩm, mã giảm giá hoặc phí vận chuyển. Vui lòng kiểm tra lại rồi đặt hàng.';

    public function __construct()
    {
        parent::__construct(self::MESSAGE);
    }
}
