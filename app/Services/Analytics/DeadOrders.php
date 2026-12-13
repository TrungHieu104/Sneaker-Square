<?php

namespace App\Services\Analytics;

use App\Enums\OrderStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * What no longer counts as sold. The log keeps the sale as it happened; these
 * say which of those sales were undone, for whoever adds them up.
 *
 * Goods count as back from the moment the shop receives them, which is when they
 * return to stock, so "sold" and "in stock" move together. The refund comes later
 * and changes neither.
 */
class DeadOrders
{
    /**
     * @return Builder orders nothing was finally sold on
     */
    public static function ids(): Builder
    {
        return DB::table('order')
            ->whereIn('order_status', [OrderStatus::Cancelled->value, OrderStatus::Returned->value])
            ->select('order_id');
    }

    /**
     * When each order died or lost goods, for finding the days to count again.
     */
    public static function deaths(): Builder
    {
        return DB::table('order_status_logs')
            ->whereIn('to_status', [OrderStatus::Cancelled->value, OrderStatus::Returned->value])
            ->select('order_id', 'created_at as died_at')
            ->unionAll(DB::table('order_returns')->whereNotNull('received_at')->select('order_id', 'received_at as died_at'));
    }

    /**
     * Lines the shop has taken back from orders that otherwise stand.
     *
     * @param  Builder|array<int, mixed>  $orderIds
     * @return array<string, object{order_id: int, pro_id: int, size_id: ?int, color_id: ?int, bought: int, returned: int}> by self::lineKey()
     */
    public static function returnedLines(Builder|array $orderIds): array
    {
        $lines = DB::table('order_return_items as i')
            ->join('order_returns as r', 'r.return_id', '=', 'i.return_id')
            ->join('order_details as d', 'd.order_details_id', '=', 'i.order_details_id')
            ->whereNotNull('r.received_at')
            ->whereIn('d.order_id', $orderIds)
            ->whereNotIn('d.order_id', self::ids())
            ->groupBy('d.order_details_id', 'd.order_id', 'd.pro_id', 'd.size_id', 'd.color_id', 'd.quantity')
            ->selectRaw('d.order_id, d.pro_id, d.size_id, d.color_id, d.quantity as bought, SUM(i.quantity) as returned')
            ->get();

        $byLine = [];

        foreach ($lines as $line) {
            $byLine[self::lineKey($line->order_id, $line->pro_id, $line->size_id, $line->color_id)] = $line;
        }

        return $byLine;
    }

    public static function lineKey(mixed $orderId, mixed $productId, mixed $sizeId, mixed $colorId): string
    {
        return implode('|', [(int) $orderId, (int) $productId, (int) $sizeId, (int) $colorId]);
    }
}
