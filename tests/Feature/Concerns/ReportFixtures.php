<?php

namespace Tests\Feature\Concerns;

use App\Actions\CancelOrderAction;
use App\Enums\OrderStatus;
use App\Models\OrderDetailModel;
use App\Models\OrderModel;
use App\Models\OrderReturnModel;
use App\Models\OrderStatusLogModel;
use App\Models\ProductModel;
use App\Models\UserEventModel as Event;
use App\Models\UserModel;
use App\Services\Analytics\BehaviourReport;
use App\Services\Returns\OrderReturns;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;

/**
 * Orders and raw event rows for the tests that read the behaviour report.
 *
 * Needs ShopFixtures for the catalogue. Purchase rows are written the shape
 * UserEventLog::recordPurchase writes them, at a chosen moment.
 */
trait ReportFixtures
{
    private const CANCELLED_ORDER = 'cancelled';

    private const RETURNED_ORDER = 'returned';

    /**
     * @param  array<string, mixed>  $fields
     */
    private function event(string $type, string $session, array $fields = [], ?Carbon $at = null): Event
    {
        return Event::create($fields + [
            'session_id' => str_pad($session, 40, '0'),
            'event_type' => $type,
            'created_at' => $at ?? now(),
        ]);
    }

    /**
     * @param  list<array{0: ProductModel, 1: int, 2: int}>  $lines  product, quantity, unit price
     */
    private function order(UserModel $user, OrderStatus $status, array $lines, int $coupon = 0, int $deliveryFee = 30_000): OrderModel
    {
        $goods = array_sum(array_map(fn (array $line) => $line[1] * $line[2], $lines));

        $order = OrderModel::create([
            'order_code' => 'DH'.random_int(1_000_000, 9_999_999),
            'order_name' => 'Nguyễn Văn A',
            'order_email' => 'khach@example.test',
            'order_address' => '1 Võ Văn Ngân',
            'order_local' => 'Thủ Đức, TP.HCM',
            'order_phone' => '0912345678',
            'order_delivery_fee' => $deliveryFee,
            'order_coupon_value' => $coupon,
            'order_total' => $goods - $coupon + $deliveryFee,
            'order_payment' => 'cod',
            'order_payment_status' => $status === OrderStatus::Completed ? 1 : 0,
            'order_date' => now()->toDateString(),
            'order_status' => $status,
            'user_id' => $user->user_id,
        ]);

        foreach ($lines as [$product, $quantity, $price]) {
            OrderDetailModel::create([
                'order_id' => $order->order_id,
                'pro_id' => $product->pro_id,
                'pro_name' => $product->pro_name,
                'size' => '42',
                'size_id' => 1,
                'color' => 'Đen',
                'color_id' => 1,
                'price' => $price,
                'quantity' => $quantity,
            ]);
        }

        return $order;
    }

    /**
     * The place_order row and one purchase row per line, as checkout leaves them.
     */
    private function recordSale(OrderModel $order, string $session, ?Carbon $at = null): void
    {
        $this->event(Event::PLACE_ORDER, $session, ['user_id' => $order->user_id, 'order_id' => $order->order_id], $at);

        foreach (OrderDetailModel::where('order_id', $order->order_id)->orderBy('order_details_id')->get() as $line) {
            $this->event(Event::PURCHASE, $session, [
                'user_id' => $order->user_id,
                'order_id' => $order->order_id,
                'pro_id' => $line->pro_id,
                'size_id' => $line->size_id,
                'color_id' => $line->color_id,
                'meta' => ['quantity' => (int) $line->quantity, 'price' => (int) $line->price],
            ], $at);
        }
    }

    /**
     * A return taken through OrderReturns up to the given status, leaving the
     * order in the state the real path leaves it. The order must be completed.
     *
     * @param  array<int, int>  $quantities  pro_id => pairs sent back
     */
    private function returnGoods(OrderModel $order, array $quantities, string $upTo = OrderReturnModel::RECEIVED): void
    {
        $returns = app(OrderReturns::class);
        $items = [];

        foreach ($quantities as $productId => $quantity) {
            $items[OrderDetailModel::where('order_id', $order->order_id)->where('pro_id', $productId)->value('order_details_id')] = $quantity;
        }

        $returns->request($order, ['reason' => 'sai_size'], $items);

        match ($upTo) {
            OrderReturnModel::REQUESTED => null,
            OrderReturnModel::REJECTED => $returns->reject($order, 'Không đủ điều kiện'),
            OrderReturnModel::CANCELLED => $returns->cancelByCustomer($order),
            OrderReturnModel::APPROVED => $returns->approve($order),
            default => $this->approveAndReceive($returns, $order),
        };
    }

    private function approveAndReceive(OrderReturns $returns, OrderModel $order): void
    {
        $returns->approve($order);
        $returns->receive($order);
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function deadOrderPaths(): array
    {
        return ['đã huỷ' => [self::CANCELLED_ORDER], 'đã trả' => [self::RETURNED_ORDER]];
    }

    /**
     * An order that came undone the way a real one does, its stock back on the shelf.
     *
     * @param  list<array{0: ProductModel, 1: int, 2: int}>  $lines
     */
    private function deadOrder(string $path, UserModel $user, array $lines): OrderModel
    {
        if ($path === self::CANCELLED_ORDER) {
            $order = $this->order($user, OrderStatus::New, $lines);
            app(CancelOrderAction::class)->execute($order, allowPaid: true, actor: OrderStatusLogModel::ACTOR_CUSTOMER);
        } else {
            $order = $this->order($user, OrderStatus::Completed, $lines);
            $this->returnGoods($order, array_column(array_map(fn (array $line) => [$line[0]->pro_id, $line[1]], $lines), 1, 0));
        }

        $order = $order->fresh();
        $this->assertTrue($order->hasStatus($path === self::CANCELLED_ORDER ? OrderStatus::Cancelled : OrderStatus::Returned));

        return $order;
    }

    /**
     * Returns that have not reached the shelf, with the order status each leaves.
     *
     * @return array<string, array{0: string, 1: OrderStatus}>
     */
    public static function unreceivedReturns(): array
    {
        return [
            'mới yêu cầu' => [OrderReturnModel::REQUESTED, OrderStatus::Completed],
            'đã duyệt, đang hoàn về' => [OrderReturnModel::APPROVED, OrderStatus::Returning],
            'bị từ chối' => [OrderReturnModel::REJECTED, OrderStatus::Completed],
            'khách tự huỷ' => [OrderReturnModel::CANCELLED, OrderStatus::Completed],
        ];
    }

    private function behaviourPage(): TestResponse
    {
        $admin = UserModel::where('email', 'admin@example.test')->first()
            ?? $this->makeUser(email: 'admin@example.test', username: 'quantri', role: 1);
        $admin->givePermissionTo(Permission::findOrCreate('Thống kê truy cập', 'web'));

        return $this->actingAs($admin)->get(route('admin.behaviour', ['days' => 7]))->assertOk();
    }

    private function report(): BehaviourReport
    {
        return BehaviourReport::lastDays(7);
    }
}
