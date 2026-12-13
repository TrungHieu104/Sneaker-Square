<?php

namespace App\Http\Controllers\Frontend;

use App\Actions\PlaceOrderAction;
use App\Exceptions\CheckoutTotalChanged;
use App\Exceptions\InsufficientStockException;
use App\Http\Controllers\Controller;
use App\Http\Controllers\Frontend\Concerns\ScreensSessionCart;
use App\Http\Controllers\Frontend\Concerns\SharesStorefrontLayout;
use App\Http\Requests\Frontend\CheckoutRequest;
use App\Models\CouponModel as Coupon;
use App\Models\DeliveryInfoModel as Info;
use App\Models\OrderModel as Order;
use App\Models\UserEventModel;
use App\Services\CartPricingService;
use App\Services\CartService;
use App\Services\OrderMailer;
use App\Services\Payment\OrderPayments;
use App\Services\Payment\PaymentNotAllowed;
use App\Services\Shipping\ShippingUnavailable;
use App\Services\ShippingService;
use App\Services\UserEventLog;
use App\Services\Wallet\InsufficientBalance;
use App\Services\Wallet\WalletService;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\View;
use Illuminate\Support\Str;

/**
 * Turning the cart into an order, and handing it to the gateway when one was picked.
 */
class CheckoutController extends Controller
{
    use ScreensSessionCart;
    use SharesStorefrontLayout;

    /**
     * The value `order.order_payment` holds for cash on delivery.
     *
     * The two other values it can hold are the gateway names, so the payment
     * method the customer picked is enough to find the gateway again later.
     */
    private const PAYMENT_ON_DELIVERY = 'cod';

    private const TOKEN_LENGTH = 40;

    // Longer than placing an order takes, carrier quote included.
    private const LOCK_SECONDS = 30;

    private const LOCK_WAIT_SECONDS = 15;

    private const DOUBLE_CLICK_SECONDS = 60;

    public function __construct(
        Request $request,
        private readonly CartService $cart,
        private readonly OrderMailer $mailer,
        private readonly OrderPayments $payments,
        private readonly UserEventLog $events,
    ) {
        $this->shareStorefrontLayout();
        View::share('keyword', $request->input('keyword'));
    }

    public function checkout(Request $request)
    {
        if (! Auth::check()) {
            Session::flash('iconMessage', 'warning');

            return redirect()->route('user.login')->with('message', 'Vui lòng đăng nhập trước khi thanh toán.');
        }
        $user_id = Auth::user()->user_id;
        $InfoDeli = Info::where('user_id', $user_id)->get();
        $get = $this->checkProduct($request);
        $cart = $request->session()->get('cart');
        if (! is_array($cart) || empty($cart)) {
            return $this->emptyCart($request, $get);
        }
        $this->dropUnusableCoupon($request);
        $coupon_data = $request->session()->get('coupon_data');
        if (isset($get['isRemove']) && $get['isRemove']) {
            Session::flash('iconMessage', 'error');

            return redirect()->back()->with('message', 'Opps!!! Sản phẩm trong giỏ hàng của bạn vừa bị ẩn, hãy mua sản phẩm khác !');
        }
        if (isset($get['isntEnough']) && $get['isntEnough']) {
            Session::flash('iconMessage', 'error');

            return redirect()->back()->with('message', 'Opps!!! Sản phẩm trong giỏ hàng của bạn không đủ số lượng trong kho, hãy giảm số lượng mua !');
        }
        // The fee depends on the cart, so it is quoted now rather than read
        // back from whatever the address was quoted when it was saved.
        $shippingQuote = app(ShippingService::class)->quoteForAddress($cart, $InfoDeli->firstWhere('info_default', 1));
        $walletBalance = (int) app(WalletService::class)->for(Auth::user())->balance;
        $goods = app(CartPricingService::class)->summary($cart, $coupon_data instanceof Coupon ? $coupon_data : null, 0);
        $expectedGoods = $goods['subtotal'] - $goods['discount'];
        $checkoutToken = Str::random(self::TOKEN_LENGTH);
        $this->events->record(UserEventModel::CHECKOUT_START, ['meta' => [
            'lines' => count($cart),
            'value' => (int) collect($cart)->sum(fn ($line) => (int) $line['pro_price'] * (int) $line['quantity']),
        ]]);

        return view('frontend.pages.product.product_checkout', compact('cart', 'coupon_data', 'InfoDeli', 'shippingQuote', 'walletBalance', 'expectedGoods', 'checkoutToken'));

    }

    /**
     * One page load places one order, however many times its form arrives.
     *
     * The lock makes a double click wait for the first request and then find
     * its order. The session is no help here: both requests read it before
     * either has emptied the cart. The unique column is what still holds when
     * the cache cannot lock across servers.
     */
    public function checkoutPOST(CheckoutRequest $request, PlaceOrderAction $placeOrder)
    {
        if (! Auth::check()) {
            return redirect()->route('user.login');
        }

        $token = $request->input('checkout_token');

        if ($token === null) {
            return $this->placeOrder($request, $placeOrder, null);
        }

        try {
            return Cache::lock('checkout:'.$token, self::LOCK_SECONDS)
                ->block(self::LOCK_WAIT_SECONDS, fn () => $this->placeOnce($request, $placeOrder, (string) $token));
        } catch (LockTimeoutException) {
            Session::flash('iconMessage', 'info');

            return redirect()->route('user.order')->with('message', 'Đơn hàng của bạn đang được xử lý, vui lòng kiểm tra lại trong giây lát.');
        }
    }

    private function placeOnce(CheckoutRequest $request, PlaceOrderAction $placeOrder, string $token)
    {
        $used = Order::where('checkout_token', $token)->first();

        if ($used === null) {
            return $this->placeOrder($request, $placeOrder, $token);
        }

        // Someone else's token says nothing about this customer's order.
        return (int) $used->user_id === (int) Auth::id()
            ? $this->alreadyPlaced($request, $used)
            : $this->placeOrder($request, $placeOrder, null);
    }

    /**
     * Where the request that placed the order would have sent the customer.
     * Neither the email nor the gateway are started a second time.
     *
     * The other half of a double click read the cart before it was emptied and
     * would write it back, so it is emptied here too. Much later, the same page
     * sent again finds a cart the customer has filled since.
     */
    private function alreadyPlaced(Request $request, Order $order): RedirectResponse
    {
        if ($order->created_at?->gt(now()->subSeconds(self::DOUBLE_CLICK_SECONDS))) {
            $request->session()->forget(['cart', 'coupon_data']);
        }

        return in_array($order->order_payment, [self::PAYMENT_ON_DELIVERY, PlaceOrderAction::PAY_FROM_WALLET], true)
            ? redirect()->route('success.checkout')
            : redirect()->route('orderBill.checkout', $order->order_code);
    }

    private function placeOrder(CheckoutRequest $request, PlaceOrderAction $placeOrder, ?string $token)
    {
        $user = Auth::user();

        // checkProduct() may drop items from the cart, so it has to run before we read it.
        $check = $this->checkProduct($request);
        $cart = $request->session()->get('cart');

        if (! is_array($cart) || empty($cart)) {
            return $this->emptyCart($request, $check);
        }

        $address = Info::where('user_id', $user->user_id)->where('info_default', 1)->first();
        $refused = $this->screeningRefusal($check);

        if ($refused !== null) {
            return $this->back($refused['icon'], $refused['message']);
        }

        if ($address === null) {
            return $this->back('warning', 'Hãy chọn địa chỉ nhận hàng !');
        }

        $placed = $this->attempt($request, $placeOrder, $cart, $address, $token);

        return $placed instanceof Order ? $this->afterPlacing($placed) : $placed;
    }

    /**
     * Screening may be what emptied the cart, and then the customer needs telling.
     *
     * @param  array<int|string, mixed>  $check  what checkProduct() found
     */
    private function emptyCart(Request $request, array $check): RedirectResponse
    {
        $request->session()->forget('coupon_data');
        $message = match (true) {
            $check['isRemove'] ?? false => 'Opps!!! Sản phẩm trong giỏ hàng của bạn vừa bị ẩn, hãy mua sản phẩm khác !',
            $check['isntEnough'] ?? false => 'Opps!!! Sản phẩm trong giỏ hàng của bạn vừa hết hàng nên đã được gỡ khỏi giỏ.',
            default => null,
        };

        if ($message !== null) {
            Session::flash('iconMessage', 'error');
            Session::flash('message', $message);
        }

        return redirect('/gio-hang-trong');
    }

    /**
     * @param  array<int|string, mixed>  $check  what checkProduct() found
     * @return array{icon: string, message: string}|null
     */
    private function screeningRefusal(array $check): ?array
    {
        return match (true) {
            $check['isRemove'] ?? false => ['icon' => 'error', 'message' => 'Opps!!! Sản phẩm trong giỏ hàng của bạn vừa bị ẩn, hãy mua sản phẩm khác !'],
            $check['isntEnough'] ?? false => ['icon' => 'error', 'message' => 'Opps!!! Sản phẩm trong giỏ hàng của bạn không đủ số lượng trong kho, hãy giảm số lượng mua !'],
            default => null,
        };
    }

    private function back(string $icon, string $message): RedirectResponse
    {
        Session::flash('iconMessage', $icon);

        return redirect()->back()->with('message', $message);
    }

    /**
     * @param  array<int, array<string, mixed>>  $cart
     * @return Order|RedirectResponse the order, or where to send a customer who has none
     */
    private function attempt(CheckoutRequest $request, PlaceOrderAction $placeOrder, array $cart, Info $address, ?string $token): Order|RedirectResponse
    {
        $coupon = $request->session()->get('coupon_data');

        // Every amount is recomputed inside PlaceOrderAction from the database.
        try {
            return $placeOrder->execute(Auth::user(), $cart, $coupon instanceof Coupon ? $coupon : null, $address, [
                'payment' => $request->input('payment'),
                'note_customer' => $request->input('note_customer'),
                'checkout_token' => $token,
                'expected_goods' => $request->filled('expected_goods') ? $request->integer('expected_goods') : null,
                'expected_shipping' => $request->filled('expected_shipping') ? $request->integer('expected_shipping') : null,
            ]);
        } catch (UniqueConstraintViolationException $e) {
            return $this->alreadyPlaced($request, $this->orderHoldingToken($token) ?? throw $e);
        } catch (CheckoutTotalChanged $e) {
            $this->dropUnusableCoupon($request);
            Session::flash('iconMessage', 'warning');
            Session::flash('message', $e->getMessage());

            return redirect()->route('product.checkout');
        } catch (InsufficientStockException $e) {
            return $this->back('error', $e->userMessage());
        } catch (ShippingUnavailable) {
            return $this->back('error', 'Chưa tính được phí vận chuyển cho địa chỉ này, vui lòng kiểm tra lại địa chỉ nhận hàng!');
        } catch (InsufficientBalance $e) {
            return $this->back('error', $e->getMessage());
        }
    }

    private function orderHoldingToken(?string $token): ?Order
    {
        return $token === null ? null : Order::where('checkout_token', $token)->where('user_id', Auth::id())->first();
    }

    private function afterPlacing(Order $order): RedirectResponse
    {
        session()->forget('cart');
        session()->forget('coupon_data');
        $this->events->record(UserEventModel::PLACE_ORDER, [
            'order_id' => $order->order_id,
            'meta' => ['payment' => $order->order_payment, 'total' => (int) $order->order_total],
        ]);

        // Cash on delivery and the wallet both leave nowhere to send the
        // customer: one is paid at the door, the other was paid as the order
        // was written.
        if (in_array($order->order_payment, [self::PAYMENT_ON_DELIVERY, PlaceOrderAction::PAY_FROM_WALLET], true)) {
            $this->events->recordPurchase($order);
            $this->mailer->sendConfirmation($order);

            return redirect()->route('success.checkout');
        }

        return $this->startGatewayPayment($order);
    }

    /**
     * Sends the customer to the gateway that will take their money.
     *
     * A gateway that cannot be reached leaves the order standing: it keeps
     * its stock until the payment window closes, and the customer can try
     * again or pay another way from the order page in the meantime.
     */
    private function startGatewayPayment(Order $order): RedirectResponse
    {
        try {
            return redirect()->away($this->payments->startAttempt($order));
        } catch (PaymentNotAllowed $e) {
            Session::flash('iconMessage', 'error');

            return redirect()->route('orderBill.checkout', $order->order_code)->with('message', $e->getMessage());
        }
    }

    public function successCheckout()
    {
        return view('frontend.pages.product.success_checkout');
    }

    public function failedCheckout()
    {
        return view('frontend.pages.product.failed_checkout');
    }
}
