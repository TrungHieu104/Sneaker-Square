<?php

namespace App\Actions;

use App\Services\UserEventLog;
use Illuminate\Support\Facades\Auth;

/**
 * Ends a customer's sign-in and leaves the browser to whoever uses it next:
 * the cart, the coupon and the measured size live in the session, and the
 * browsing history hangs off the visitor cookie.
 */
class LogOutCustomerAction
{
    public const DISABLED_MESSAGE = 'Tài khoản của bạn đã bị vô hiệu hoá. Vui lòng liên hệ cửa hàng để được hỗ trợ.';

    public function __construct(private readonly UserEventLog $events) {}

    public function execute(): void
    {
        Auth::guard('web')->logout();
        session()->invalidate();
        session()->regenerateToken();
        $this->events->forgetVisitor();
    }
}
