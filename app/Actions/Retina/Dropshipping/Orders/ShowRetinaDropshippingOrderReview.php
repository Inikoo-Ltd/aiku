<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 26 Jun 2026 00:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Dropshipping\Orders;

use App\Actions\Ordering\Order\UI\IndexReviewFamiliesInOrder;
use App\Actions\Ordering\Order\UI\IndexReviewProductsInOrder;
use App\Actions\Retina\UI\Layout\GetPlatformLogo;
use App\Actions\RetinaAction;
use App\Actions\Traits\WithRetinaCustomerOwnedRouteModels;
use App\Actions\Traits\WithOrderSummaryPackaging;
use App\Enums\Catalogue\Review\ReviewContextEnum;
use App\Enums\Catalogue\Review\ReviewScopeEnum;
use App\Enums\UI\Ordering\RetinaOrderReviewTabsEnum;
use App\Helpers\NaturalLanguage;
use App\Http\Resources\Accounting\PaymentsResource;
use App\Http\Resources\CRM\CustomerResource;
use App\Http\Resources\Helpers\AddressResource;
use App\Http\Resources\Helpers\CurrencyResource;
use App\Http\Resources\Ordering\RetinaOrderReviewableResource;
use App\Http\Resources\Sales\OrderResource;
use App\Models\Reviews\ReviewRatingLabel;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Helpers\Address;
use App\Models\Helpers\Media;
use App\Models\Ordering\Order;
use App\Models\Ordering\Transaction;
use App\Models\Reviews\Review;
use App\Http\Resources\Catalogue\ReviewMediaResource;
use Illuminate\Support\Arr;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use App\Actions\Ordering\Order\UI\GetOrderDeliveryAddressManagement;
use App\Http\Resources\CRM\CustomerClientResource;

class ShowRetinaDropshippingOrderReview extends RetinaAction
{
    use GetPlatformLogo;
    use WithRetinaCustomerOwnedRouteModels;
    use WithOrderSummaryPackaging;

    public function handle(Order $order): Order
    {
        return $order;
    }

    public function asController(CustomerSalesChannel $customerSalesChannel, Order $order, ActionRequest $request): Order
    {
        $this->initialisation($request)->withTab(RetinaOrderReviewTabsEnum::values());

        return $this->handle($order);
    }

    public function htmlResponse(Order $order, ActionRequest $request): Response|RedirectResponse
    {
        if (!$order->canBeReviewed()) {
            return redirect()->route('retina.dropshipping.customer_sales_channels.orders.show', [$order->customerSalesChannel->slug, $order->slug]);
        }

        $this->tab = $this->tab ?: RetinaOrderReviewTabsEnum::OVERALL_REVIEW->value;

        $ratingLabels = [
            ReviewContextEnum::ORDER->value   => $this->ratingLabelsForShop($order->shop_id, ReviewContextEnum::ORDER),
            ReviewContextEnum::PRODUCT->value => $this->ratingLabelsForShop($order->shop_id, ReviewContextEnum::PRODUCT),
            ReviewContextEnum::FAMILY->value  => $this->ratingLabelsForShop($order->shop_id, ReviewContextEnum::FAMILY),
        ];

        $navigation = RetinaOrderReviewTabsEnum::navigation();
        $tabLabels  = $this->shop->getCustomReviewCategoryLabel();

        $navigation = collect($navigation)->mapWithKeys(fn ($item, $key) => [
            $key    => [
                'title' => data_get($tabLabels, $item['scope'], $item['title']),
                'icon'  => $item['icon'],
            ]
        ])->toArray();

        $customerSalesChannel = $order->customerSalesChannel;

        return Inertia::render(
            'Dropshipping/RetinaDropshippingOrderReview',
            [
                'title'          => __('Review Order'),
                'breadcrumbs'    => $this->getBreadcrumbs($order),
                'pageHead'       => [
                    'title'   => $order->reference,
                    'model'   => __('Review Order'),
                    'icon'    => [
                        'icon'  => 'fal fa-star',
                        'title' => __('Review Order')
                    ],
                    'actions' => [
                        [
                            'type'    => 'button',
                            'style'   => 'exitEdit',
                            'tooltip' => __('Back to order'),
                            'label'   => __('Back to order'),
                            'icon'    => 'fal fa-arrow-left',
                            'route'   => [
                                'name'       => 'retina.dropshipping.customer_sales_channels.orders.show',
                                'parameters' => [
                                    'customerSalesChannel' => $customerSalesChannel->slug,
                                    'order'                => $order->slug,
                                ],
                            ],
                        ],
                    ],
                ],
                'tabs'           => [
                    'current'    => $this->tab,
                    'navigation' => $navigation
                ],
                'address_management' => GetOrderDeliveryAddressManagement::run(order: $order, isRetina: true),
                'box_stats' => $this->getOrderBoxStats($order),
                'currency'  => CurrencyResource::make($order->currency)->toArray(request()),
                'order'     => OrderResource::make($order),
                'is_notes_editable' => false,  // TODO: make it dynamic, only disable on 'after' state
                'review_settings'   => Arr::get($order->shop->settings, 'reviews'),
                'review_summary'    => $this->getReviewSummary($order),
                'review_reactions'  => [
                    'likes'    => $this->customer->likeReactions,
                    'dislikes' => $this->customer->dislikeReactions,
                ],


                RetinaOrderReviewTabsEnum::OVERALL_REVIEW->value => $this->tab == RetinaOrderReviewTabsEnum::OVERALL_REVIEW->value ?
                    fn () => $this->getOverallReview($order)
                    : Inertia::optional(fn () => $this->getOverallReview($order)),

                RetinaOrderReviewTabsEnum::FAMILY_REVIEWS->value => $this->tab == RetinaOrderReviewTabsEnum::FAMILY_REVIEWS->value
                    ? fn () => RetinaOrderReviewableResource::collection($this->withReviewMedia(IndexReviewFamiliesInOrder::run(order: $order, prefix: RetinaOrderReviewTabsEnum::FAMILY_REVIEWS->value)))
                        ->additional([
                            'pageHead'      => $this->getTabPageHead(__('Family review'), 'fal fa-folder'),
                            'order_id'      => $order->id,
                            'shop_id'       => $order->shop_id,
                            'context'       => ReviewContextEnum::FAMILY->value,
                            'scope'         => ReviewScopeEnum::FAMILY->value,
                            'rating_labels' => $ratingLabels[ReviewContextEnum::FAMILY->value],
                        ])
                    : Inertia::optional(fn () => RetinaOrderReviewableResource::collection($this->withReviewMedia(IndexReviewFamiliesInOrder::run(order: $order, prefix: RetinaOrderReviewTabsEnum::FAMILY_REVIEWS->value)))
                        ->additional([
                            'pageHead'      => $this->getTabPageHead(__('Family review'), 'fal fa-folder'),
                            'order_id'      => $order->id,
                            'shop_id'       => $order->shop_id,
                            'context'       => ReviewContextEnum::FAMILY->value,
                            'scope'         => ReviewScopeEnum::FAMILY->value,
                            'rating_labels' => $ratingLabels[ReviewContextEnum::FAMILY->value],
                        ])),

                RetinaOrderReviewTabsEnum::PRODUCT_REVIEWS->value => $this->tab == RetinaOrderReviewTabsEnum::PRODUCT_REVIEWS->value
                    ? fn () => RetinaOrderReviewableResource::collection($this->withReviewMedia(IndexReviewProductsInOrder::run(order: $order, prefix: RetinaOrderReviewTabsEnum::PRODUCT_REVIEWS->value)))
                        ->additional([
                            'pageHead'      => $this->getTabPageHead(__('Products review'), 'fal fa-cube'),
                            'order_id'      => $order->id,
                            'shop_id'       => $order->shop_id,
                            'context'       => ReviewContextEnum::PRODUCT->value,
                            'scope'         => ReviewScopeEnum::PRODUCT->value,
                            'rating_labels' => $ratingLabels[ReviewContextEnum::PRODUCT->value],
                        ])
                    : Inertia::optional(fn () => RetinaOrderReviewableResource::collection($this->withReviewMedia(IndexReviewProductsInOrder::run(order: $order, prefix: RetinaOrderReviewTabsEnum::PRODUCT_REVIEWS->value)))
                        ->additional([
                            'pageHead'      => $this->getTabPageHead(__('Products review'), 'fal fa-cube'),
                            'order_id'      => $order->id,
                            'shop_id'       => $order->shop_id,
                            'context'       => ReviewContextEnum::PRODUCT->value,
                            'scope'         => ReviewScopeEnum::PRODUCT->value,
                            'rating_labels' => $ratingLabels[ReviewContextEnum::PRODUCT->value],
                        ])),
            ]
        )
            ->table(IndexReviewFamiliesInOrder::make()->tableStructure(prefix: RetinaOrderReviewTabsEnum::FAMILY_REVIEWS->value))
            ->table(IndexReviewProductsInOrder::make()->tableStructure(prefix: RetinaOrderReviewTabsEnum::PRODUCT_REVIEWS->value));
    }

    private function withReviewMedia(mixed $paginator): mixed
    {
        $reviewIds = collect($paginator->items())
            ->pluck('review_id')
            ->filter()
            ->unique()
            ->values();

        if ($reviewIds->isEmpty()) {
            return $paginator;
        }

        $mediaByReviewId = Media::query()
            ->where('model_type', (new Review())->getMorphClass())
            ->whereIn('model_id', $reviewIds)
            ->where('collection_name', 'review_images')
            ->get()
            ->groupBy('model_id');

        return $paginator->through(function ($item) use ($mediaByReviewId) {
            $item->review_images = $mediaByReviewId->get($item->review_id, collect());

            return $item;
        });
    }

    public function getOverallReview(Order $order): array
    {
        $existingReview = Review::query()
            ->where('order_id', $order->id)
            ->where('scope', ReviewScopeEnum::ORDER->value)
            ->first();

        $reviewImages = $existingReview
            ? ReviewMediaResource::collection($existingReview->media)->toArray(request())
            : [];

        return [
            'pageHead'      => $this->getTabPageHead(__('Overall review'), 'fal fa-star'),
            'review_id'     => $existingReview?->id,
            'status'        => $existingReview?->review_status?->value,
            'rating'        => $existingReview?->rating_main !== null ? (float) $existingReview->rating_main : null,
            'rating_a'      => $existingReview?->rating_a !== null ? (int) $existingReview->rating_a : null,
            'rating_b'      => $existingReview?->rating_b !== null ? (int) $existingReview->rating_b : null,
            'rating_c'      => $existingReview?->rating_c !== null ? (int) $existingReview->rating_c : null,
            'rating_d'      => $existingReview?->rating_d !== null ? (int) $existingReview->rating_d : null,
            'rating_e'      => $existingReview?->rating_e !== null ? (int) $existingReview->rating_e : null,
            'message'       => $existingReview?->message,
            'is_public'     => $existingReview ? (bool) $existingReview->is_public : true,
            'review_images' => $reviewImages,
            'scope'         => ReviewScopeEnum::ORDER->value,
            'reviewable_id' => $order->id,
            'order_id'      => $order->id,
            'rating_labels' => $this->ratingLabelsForShop($order->shop_id, ReviewContextEnum::ORDER),
        ];
    }

    /**
     * @return array{model: string, title: string, icon: array{icon: string, title: string}}
     */
    private function getTabPageHead(string $title, string $icon): array
    {
        return [
            'model' => '',
            'title' => $title,
            'icon'  => [
                'icon'  => $icon,
                'title' => $title,
            ],
        ];
    }

    private function getReviewSummary(Order $order): array
    {
        $reviewStats = Review::query()
            ->where('order_id', $order->id)
            ->selectRaw('scope, COUNT(*) as count, AVG(rating_main) as avg_rating, SUM(likes) as total_likes, SUM(dislikes) as total_dislikes')
            ->groupBy('scope')
            ->get()
            ->keyBy('scope');

        $totalProducts = Transaction::query()
            ->where('order_id', $order->id)
            ->where('model_type', 'Product')
            ->distinct('model_id')
            ->count('model_id');

        $totalFamilies = Transaction::query()
            ->where('order_id', $order->id)
            ->where('model_type', 'Product')
            ->whereNotNull('family_id')
            ->distinct('family_id')
            ->count('family_id');

        $overallAvg = Review::query()
            ->where('order_id', $order->id)
            ->avg('rating_main');

        return [
            'overall_review'       => (int) ($reviewStats->get(ReviewScopeEnum::ORDER->value)?->count ?? 0),
            'product_review'       => (int) ($reviewStats->get(ReviewScopeEnum::PRODUCT->value)?->count ?? 0),
            'total_product_review' => $totalProducts,
            'family_review'        => (int) ($reviewStats->get(ReviewScopeEnum::FAMILY->value)?->count ?? 0),
            'total_family_review'  => $totalFamilies,
            'average_review'       => $overallAvg ? round((float) $overallAvg, 1) : 0.0,
            'total_likes'          => (int) $reviewStats->sum('total_likes'),
            'total_dislikes'       => (int) $reviewStats->sum('total_dislikes'),
        ];
    }

    private function ratingLabelsForShop(int $shopId, ReviewContextEnum $context): array
    {
        return ReviewRatingLabel::query()
            ->whereRaw('LOWER(model_type) = ?', ['shop'])
            ->where('model_id', $shopId)
            ->whereRaw('LOWER(review_context) = ?', [$context->value])
            ->where('is_active', true)
            ->orderBy('sort_order')
            ->orderBy('dimension')
            ->get(['dimension', 'label', 'is_required', 'weight'])
            ->map(fn (ReviewRatingLabel $reviewRatingLabel): array => [
                'dimension'   => $reviewRatingLabel->dimension?->value ?? (string) $reviewRatingLabel->dimension,
                'label'       => (string) $reviewRatingLabel->label,
                'is_required' => (bool) $reviewRatingLabel->is_required,
                'weight'      => (float) $reviewRatingLabel->weight,
            ])
            ->values()
            ->all();
    }

    public function jsonResponse(Order $order): OrderResource
    {
        return new OrderResource($order);
    }

    public function getBreadcrumbs(Order $order): array
    {
        return array_merge(
            IndexRetinaDropshippingOrders::make()->getBreadcrumbs($order->customerSalesChannel),
            [
                [
                    'type'   => 'simple',
                    'simple' => [
                        'route' => [
                            'name'       => 'retina.dropshipping.customer_sales_channels.orders.show',
                            'parameters' => [
                                'customerSalesChannel' => $order->customerSalesChannel->slug,
                                'order'                => $order->slug
                            ]
                        ],
                        'label' => $order->reference,
                    ]
                ]
            ]
        );
    }
    public function getOrderBoxStats(Order $order): array
    {
        $roundedDiff = $order->amountStillToPay();

        $estWeight = ($order->estimated_weight ?? 0) / 1000;

        $customerChannel = null;
        if ($order->customer_sales_channel_id) {
            $customerChannel = [
                'slug'     => $order->customerSalesChannel->slug,
                'status'   => $order->customer_sales_channel_id,
                'platform' => [
                    'name'  => $order->platform?->name,
                    'image' => $this->getPlatformLogo($order->customerSalesChannel->platform->code)
                ]
            ];
        }





        $customerClientData = null;

        if ($order->customerClient) {
            $customerClientData = array_merge(
                CustomerClientResource::make($order->customerClient)->getArray(),
                [
                    'route' => [
                        'name'       => 'grp.org.shops.show.crm.customers.show.customer_sales_channels.show.customer_clients.show',
                        'parameters' => [
                            'organisation'         => $order->organisation->slug,
                            'shop'                 => $order->shop->slug,
                            'customer'             => $order->customer->slug,
                            'customerSalesChannel' => $order->customerSalesChannel->slug,
                            'customerClient'       => $order->customerClient->ulid
                        ]
                    ],
                    'recipient_name' => Arr::get($order->data, 'woo_order.shipping.first_name') . ' ' . Arr::get($order->data, 'woo_order.shipping.last_name')
                ]
            );
        }

        $deliveryNotes     = $order->deliveryNotes;

        if ($deliveryNotes) {
            foreach ($deliveryNotes as $deliveryNote) {
                $routeDownload = [
                    'name'       => 'retina.dropshipping.packing_lists.pdf',
                    'parameters' => [
                        'deliveryNote' => $deliveryNote->slug,
                    ],
                ];
            }
        }


        return [
            'customer_client'  => $customerClientData,
            'customer'         => array_merge(
                CustomerResource::make($order->customer)->getArray(),
                [
                    'addresses' => [
                        'delivery' => AddressResource::make($order->deliveryAddress ?? new Address()),
                        'billing'  => AddressResource::make($order->billingAddress ?? new Address())
                    ],
                    'route'     => [
                        'name'       => 'grp.org.shops.show.crm.customers.show',
                        'parameters' => [
                            'organisation' => $order->organisation->slug,
                            'shop'         => $order->shop->slug,
                            'customer'     => $order->customer->slug,
                        ]
                    ]
                ]
            ),
            'customer_channel' => $customerChannel,
            'order_properties' => [
                'weight' => NaturalLanguage::make()->weight($order->estimated_weight),
            ],
            'products'         => [
                'payment'          => [
                    'routes'       => [
                        'fetch_payment_accounts' => [
                            'name'       => 'grp.json.shop.payment-accounts',
                            'parameters' => [
                                'shop' => $order->shop->slug
                            ]
                        ],
                        'submit_payment'         => [
                            'name'       => 'grp.models.order.payment.store',
                            'parameters' => [
                                'order' => $order->id
                            ]
                        ]

                    ],
                    'total_amount' => (float)$order->total_amount,
                    'paid_amount'  => (float)$order->payment_amount,
                    'pay_amount'   => $roundedDiff,
                    'pay_status'   => $order->pay_status,
                ],
                'estimated_weight' => $estWeight,
            ],

            'payments' => PaymentsResource::collection($order->payments)->toArray(request()),

            'order_summary' => [
                [
                    [
                        'label'       => __('Products'),
                        'quantity'    => $order->stats->number_item_transactions,
                        'price_base'  => 'Multiple',
                        'price_total' => $order->goods_amount
                    ],
                ],
                $this->buildChargesSummaryGroup($order),
                [
                    [
                        'label'       => __('Net'),
                        'information' => '',
                        'price_total' => $order->net_amount
                    ],
                    [
                        'label'       => __('Tax').' '.$order->taxCategory->name,
                        'information' => '',
                        'price_total' => $order->tax_amount
                    ]
                ],
                [
                    [
                        'label'       => __('Total'),
                        'price_total' => $order->total_amount
                    ],
                ],

                'currency' => CurrencyResource::make($order->currency),
            ],
        ];
    }

}
