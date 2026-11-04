<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\ProductModel;
use App\Models\UserEventModel;
use App\Services\UserEventLog;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Takes what happens on a page without a request of its own, sent by
 * navigator.sendBeacon from frontend/js/track.js.
 *
 * Only the types listed here are accepted: everything else is recorded on the
 * server where it happens, and a browser must not be able to fake an add to
 * cart or a purchase.
 */
class EventBeaconController extends Controller
{
    private const TYPES = [UserEventModel::SELECT_VARIANT, UserEventModel::STOCK_OUT_HIT];

    public function store(Request $request, UserEventLog $events): Response
    {
        $data = $request->validate([
            'type' => ['required', Rule::in(self::TYPES)],
            'pro_id' => ['required', 'integer'],
            'size_id' => ['nullable', 'integer'],
            'color_id' => ['nullable', 'integer'],
        ]);

        $this->refuseUnlessOnPage($data);

        $events->recordOncePerDay($data['type'], [
            'pro_id' => (int) $data['pro_id'],
            'size_id' => $data['size_id'] ?? null,
            'color_id' => $data['color_id'] ?? null,
        ]);

        return response()->noContent();
    }

    /**
     * The swatches a shopper can actually touch: a product on sale, one of its
     * colours and one of its sizes. A pair of them with no stock row is still a
     * real signal, of a variant the shop has never carried.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws ValidationException
     */
    private function refuseUnlessOnPage(array $data): void
    {
        $product = ProductModel::with('getQuantities')
            ->where('pro_id', $data['pro_id'])
            ->where('pro_hidden', 1)
            ->whereDate('pro_date', '<=', now()->toDateString())
            ->first();

        if ($product === null) {
            throw ValidationException::withMessages(['pro_id' => 'Sản phẩm không hợp lệ.']);
        }

        foreach (['size_id', 'color_id'] as $swatch) {
            if (isset($data[$swatch]) && ! $product->getQuantities->pluck($swatch)->contains($data[$swatch])) {
                throw ValidationException::withMessages([$swatch => 'Lựa chọn không hợp lệ.']);
            }
        }
    }
}
