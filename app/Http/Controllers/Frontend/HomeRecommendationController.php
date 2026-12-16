<?php

namespace App\Http\Controllers\Frontend;

use App\Http\Controllers\Controller;
use App\Models\ProductModel;
use App\Models\UserEventModel;
use App\Services\Analytics\HomeRecommender;
use App\Services\Analytics\Recommender;
use App\Services\UserEventLog;
use Illuminate\Http\Response;

/**
 * The home page's personal block, fetched after the page loads: the page is
 * cached for everyone, the block belongs to one shopper.
 */
class HomeRecommendationController extends Controller
{
    public function __construct(
        private readonly HomeRecommender $recommender,
        private readonly UserEventLog $events,
    ) {}

    public function show(): Response
    {
        $picks = $this->recommender->forShopper();

        if ($picks === null) {
            return response()->noContent();
        }

        // Recorded so a click on the block can be weighed against how often it was offered.
        $this->events->record(UserEventModel::RECOMMEND, [
            'meta' => [
                'source' => $picks['source'],
                'pro_ids' => $picks['products']->map(fn (ProductModel $product) => (int) $product->pro_id)->all(),
            ],
        ]);

        return response()->view('frontend.pages.home_recommendations', [
            'products' => $picks['products'],
            'personal' => $picks['source'] === Recommender::HOME_PERSONAL,
            'tu' => array_search($picks['source'], Recommender::URL_SOURCES, true),
        ]);
    }
}
