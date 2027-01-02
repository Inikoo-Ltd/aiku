<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Created: Mon, 14 Oct 2024 14:05:52 Central Indonesia Time, Sanur, Bali, Indonesia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Actions\Retina\Dropshipping\Portfolio;

use App\Actions\Dropshipping\Portfolio\Logs\IndexPlatformPortfolioLogs;
use App\Actions\Retina\Dropshipping\Bundle\UI\IndexRetinaBundles;
use App\Actions\Retina\Platform\ShowRetinaCustomerSalesChannelDashboard;
use App\Actions\Dropshipping\Shopify\Product\StoreShopifyProduct;
use App\Actions\RetinaAction;
use App\Enums\Catalogue\Product\ProductStateEnum;
use App\Actions\Traits\WithPlatformStatusCheck;
use App\Enums\Dropshipping\CustomerSalesChannelStatusEnum;
use App\Enums\Ordering\Platform\PlatformTypeEnum;
use App\Enums\UI\Portfolio\CustomerSalesChannelPortfolioTabsEnum;
use App\Http\Resources\CRM\RetinaCustomerSalesChannelResource;
use App\Http\Resources\Dropshipping\DropshippingPortfoliosResource;
use App\Http\Resources\Dropshipping\EbayOverseasWarehousePolicy;
use App\Http\Resources\Dropshipping\PlatformPortfolioLogsResource;
use App\Http\Resources\Platform\PlatformsResource;
use App\InertiaTable\InertiaTable;
use App\Models\Catalogue\Product;
use App\Models\Dropshipping\AmazonUser;
use App\Models\Dropshipping\CustomerSalesChannel;
use App\Models\Dropshipping\MagentoUser;
use App\Models\Dropshipping\Portfolio;
use App\Models\Dropshipping\ShopifyUser;
use App\Models\Dropshipping\WooCommerceUser;
use App\Services\QueryBuilder;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Lorisleiva\Actions\ActionRequest;
use Spatie\QueryBuilder\AllowedFilter;
use App\Http\Resources\CRM\CustomerSalesChannelsResourceTOFIX;
use App\Models\Dropshipping\DownloadPortfolioCustomerSalesChannel;

class IndexRetinaPortfolios extends RetinaAction
{
    use WithPlatformStatusCheck;

    private CustomerSalesChannel $customerSalesChannel;

    public function handle(CustomerSalesChannel $customerSalesChannel, $prefix = null, bool $disabled = false): LengthAwarePaginator
    {
        $globalSearch = AllowedFilter::callback('global', function ($query, $value) {
            $query->where(function ($query) use ($value) {
                $query->where(function ($query) use ($value) {
                    $query->whereStartWith('portfolios.reference', $value)
                        ->orWhereWith('portfolios.item_code', $value)
                        ->orWhereWith('portfolios.item_name', $value);
                });
            });
        });

        $unUploadedFilter = AllowedFilter::callback('un_upload', function ($query) {
            $query->whereNull('platform_product_id');
        });

        if ($prefix) {
            InertiaTable::updateQueryBuilderParameters($prefix);
        }

        $query = QueryBuilder::for(Portfolio::class);

        $query->where('portfolios.customer_sales_channel_id', $customerSalesChannel->id);

        if ($disabled) {
            $query->where('portfolios.status', false);
        } else {
            $query->where('portfolios.status', true);
        }

        //item_type is always Product, so this is safe
        $query->leftJoin('products', 'products.id', 'portfolios.item_id');

        $query->leftJoin('platforms', 'platforms.id', 'portfolios.platform_id');
        $query->leftJoin('customer_sales_channels', 'customer_sales_channels.id', 'portfolios.customer_sales_channel_id');

        $query->select(
            'portfolios.*',
            'products.rrp',
            'products.code as product_code',
            'products.name as product_name',
            'products.description as product_description',
            DB::raw("jsonb_build_object('main', jsonb_build_object('thumbnail', products.web_images->'main'->'thumbnail', 'gallery', products.web_images->'main'->'gallery')) as web_images"),
            'products.state as product_state',
            'products.available_quantity',
            'products.current_historic_asset_id',
            'products.gross_weight',
            'products.marketing_weight',
            'products.marketing_dimensions',
            'products.price',
            'products.rrp',
            'platforms.type as platform_type',
            'customer_sales_channels.name as customer_sales_channel_name',
            'customer_sales_channels.platform_user_id',
            'customer_sales_channels.platform_status as customer_sales_channels_platform_status'
        );
        $query->selectRaw("'{$customerSalesChannel->shop->currency->code}' as currency_code");
        $query->selectRaw(Product::sellableThroughSalesChannelsSql().' as is_for_sale');
        $query->selectRaw('products.exclusive_for_customer_id is not null as is_exclusive');

        if ($this->tab === CustomerSalesChannelPortfolioTabsEnum::BUNDLES->value) {
            $query->where('portfolios.is_bundle', true);
            $query->whereNot('products.state', ProductStateEnum::DISCONTINUED->value);
        } else {
            $query->where('portfolios.is_bundle', false);
        }

        return $query->defaultSort('-portfolios.id')
            ->allowedFilters([
                $unUploadedFilter,
                $globalSearch,
                $this->getStateFilter(),
                $this->getPlatformStatusFilter(),
                $this->getForSaleFilter()
            ])
            ->withPaginator($prefix, tableName: request()->route()->getName())
            ->withQueryString();
    }

    public function getStateFilter(): AllowedFilter
    {
        return AllowedFilter::callback('status', function ($query, $value) {
            $query->where('products.status', $value);
        });
    }

    public function getPlatformStatusFilter(): AllowedFilter
    {
        return AllowedFilter::callback('platform_status', function ($query, $value) {
            if ($value === 'true' || $value === true) {
                $query->where('portfolios.platform_status', true);
            } elseif ($value === 'false' || $value === false) {
                $query->where('portfolios.platform_status', false);
            }
        });
    }

    public function getForSaleFilter(): AllowedFilter
    {
        return AllowedFilter::callback('is_for_sale', function ($query, $value) {
            if ($value === 'true' || $value === true) {
                $query->whereRaw(Product::sellableThroughSalesChannelsSql());
            } elseif ($value === 'false' || $value === false) {
                $query->whereRaw('not '.Product::sellableThroughSalesChannelsSql());
            }
        });
    }

    public function authorize(ActionRequest $request): bool
    {
        $customerSalesChannel = $request->route('customerSalesChannel');
        if ($customerSalesChannel->customer_id == $this->customer->id) {
            return true;
        }

        return false;
    }

    public function asController(CustomerSalesChannel $customerSalesChannel, ActionRequest $request): LengthAwarePaginator
    {
        $this->customerSalesChannel = $customerSalesChannel;

        $this->initialisation($request)->withTab(CustomerSalesChannelPortfolioTabsEnum::values());

        return $this->handle($customerSalesChannel, 'products');
    }

    public function jsonResponse(LengthAwarePaginator $portfolios): \Illuminate\Http\Resources\Json\AnonymousResourceCollection|\Illuminate\Http\Resources\Json\JsonResource
    {
        return DropshippingPortfoliosResource::collection($portfolios);
    }

    /**
     * One line for the products an upload refused because the store already holds them, so a merchant who
     * bulk uploads a catalogue they already have is told once to match instead of product by product.
     * Archived listings are left out: the bulk match only links active and draft products.
     */
    public function alreadyInStoreNotice(CustomerSalesChannel $customerSalesChannel): ?string
    {
        if ($customerSalesChannel->platform->type !== PlatformTypeEnum::SHOPIFY) {
            return null;
        }

        $count = $customerSalesChannel->portfolios()
            ->where('status', true)
            ->where('platform_status', false)
            ->where('errors_response->message', 'like', StoreShopifyProduct::ALREADY_IN_STORE_MESSAGE_START.'%')
            ->whereNot('errors_response->message', 'like', '% (archived, %')
            ->count();

        return $count
            ? __('Products already in your Shopify store: :count. Uploading does not create them again, match them to link them.', ['count' => $count])
            : null;
    }

    public function htmlResponse(LengthAwarePaginator $portfolios, ActionRequest $request): Response
    {
        $manual = false;
        if (isset($this->platform) && $this->platform->type == PlatformTypeEnum::MANUAL) {
            $manual = true;
        }

        $title = __('My Products');

        $channels = $this->customer->customerSalesChannels()
            ->whereNot('id', $this->customerSalesChannel->id)
            ->whereNot('number_portfolios', 0)
            ->get();

        /** @var ShopifyUser|WooCommerceUser|AmazonUser|MagentoUser $platformUser */
        $platformUser = $this->customerSalesChannel->user;

        // Button: Brave mode
        $bulkUploadRoute = false;
        $bulkAllRoute    = false;
        $bulkMatchRoute  = false;
        if ($platformUser) {
            $bulkUploadRoute = match ($this->customerSalesChannel->platform->type) {
                PlatformTypeEnum::SHOPIFY => [
                    'name'       => 'retina.models.dropshipping.shopify.batch_upload',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                PlatformTypeEnum::WOOCOMMERCE => [
                    'name'       => 'retina.models.dropshipping.woo.batch_upload',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                PlatformTypeEnum::TIKTOK => [
                    'name'       => 'retina.models.dropshipping.tiktok.batch_upload',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                PlatformTypeEnum::EBAY => [
                    'name'       => 'retina.models.dropshipping.ebay.batch_upload',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                PlatformTypeEnum::AMAZON => [
                    'name'       => 'retina.models.dropshipping.amazon.batch_upload',
                    'parameters' => [
                        'amazonUser' => $platformUser->id
                    ]
                ],
                PlatformTypeEnum::MAGENTO => [
                    'name'       => 'retina.models.dropshipping.magento.batch_upload',
                    'parameters' => [
                        'magentoUser' => $platformUser->id
                    ]
                ],
                PlatformTypeEnum::ALLEGRO => [
                    'name'       => 'retina.models.dropshipping.allegro.batch_upload',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                PlatformTypeEnum::WIX => [
                    'name'       => 'retina.models.dropshipping.wix.batch_upload',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                default => false
            };

            $bulkAllRoute = match ($this->customerSalesChannel->platform->type) {
                PlatformTypeEnum::SHOPIFY => [
                    'name'       => 'retina.models.dropshipping.shopify.batch_all',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                PlatformTypeEnum::WOOCOMMERCE => [
                    'name'       => 'retina.models.dropshipping.woo.batch_all',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                PlatformTypeEnum::EBAY => [
                    'name'       => 'retina.models.dropshipping.ebay.batch_all',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                PlatformTypeEnum::TIKTOK => [
                    'name'       => 'retina.models.dropshipping.tiktok.batch_all',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                PlatformTypeEnum::ALLEGRO => [
                    'name'       => 'retina.models.dropshipping.allegro.batch_all',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                PlatformTypeEnum::WIX => [
                    'name'       => 'retina.models.dropshipping.wix.batch_all',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                default => false
            };

            $bulkMatchRoute = match ($this->customerSalesChannel->platform->type) {
                PlatformTypeEnum::SHOPIFY,
                PlatformTypeEnum::WOOCOMMERCE,
                PlatformTypeEnum::EBAY,
                PlatformTypeEnum::TIKTOK,
                PlatformTypeEnum::WIX,
                PlatformTypeEnum::ALLEGRO => [
                    'name'       => 'retina.models.dropshipping.platform.batch_match',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
                default => false
            };
        }

        $actions = [];
        if (in_array($this->customerSalesChannel->platform->type, [
            PlatformTypeEnum::SHOPIFY,
            PlatformTypeEnum::WOOCOMMERCE,
            PlatformTypeEnum::EBAY,
            PlatformTypeEnum::TIKTOK,
            PlatformTypeEnum::WIX
        ]) && $this->customerSalesChannel->user) {
            $actions[] = [
                'type'    => 'button',
                'style'   => 'tertiary',
                'tooltip' => __('Push current stock levels of these products to this channel only'),
                'label'   => __('Update Stock'),
                'icon'    => ['fas', 'fa-sync-alt'],
                'route'   => [
                    'method'     => 'patch',
                    'name'       => 'retina.models.customer_sales_channel.sync_portfolios_manual',
                    'parameters' => [
                        'customerSalesChannel' => $this->customerSalesChannel->id
                    ]
                ],
            ];
        }
        if ($this->customerSalesChannel->platform->type == PlatformTypeEnum::EBAY) {
            $countDraftPortfolios = $this->customerSalesChannel->portfolios()
                ->where('portfolios.status', true)
                ->where('data->is_platform_draft', true)
                ->count();

            if ($countDraftPortfolios > 0) {
                $actions[] = [
                    'type'    => 'button',
                    'style'   => 'primary',
                    'tooltip' => __('Publish all draft listings on eBay so they go live'),
                    'label'   => trans_choice('Publish :count draft|Publish :count drafts', $countDraftPortfolios, ['count' => $countDraftPortfolios]),
                    'icon'    => ['fal', 'fa-upload'],
                    'route'   => [
                        'method'     => 'post',
                        'name'       => 'retina.models.dropshipping.ebay.publish_drafts',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ],
                ];
            }
        }
        if ($this->customerSalesChannel->platform->type == PlatformTypeEnum::MANUAL) {
            $countProductsNotSync = 0;
        } else {
            $countProductsNotSync = $this->customerSalesChannel->portfolios()->where('portfolios.status', true)
                // Don't count products that are being discontinued or not for sale
                ->whereExists(function ($q) {
                    $q->selectRaw(1)
                        ->from('products as p')
                        ->whereColumn('p.id', 'portfolios.item_id')
                        ->whereNot('p.state', ProductStateEnum::DISCONTINUED->value)
                        ->whereRaw(Product::sellableThroughSalesChannelsSql('p'));
                })
                ->where('portfolios.platform_status', false)
                ->count();
        }

        $downloadPortfolioCustomerSalesChannel                     = DownloadPortfolioCustomerSalesChannel::where('customer_sales_channel_id', $this->customerSalesChannel->id)->whereNotNull('download_url')->orderBy('created_at', 'desc')->first();
        $last_active_download_portfolio_customer_sales_channel_url = $downloadPortfolioCustomerSalesChannel?->download_url;
        $last_created_at_download_portfolio_customer_sales_channel = $downloadPortfolioCustomerSalesChannel?->created_at;
        $shop                                                      = $this->customer->shop;

        return Inertia::render(
            'Dropshipping/Portfolios',
            [
                'breadcrumbs'        => $this->getBreadcrumbs($this->customerSalesChannel),
                'title'              => $title,
                'pageHead'           => [
                    'title'      => $title,
                    'afterTitle' => [
                        'label' => '@'.$this->customerSalesChannel->name,
                    ],
                    'icon'       => 'fal fa-cube',
                    'actions'    => $this->customerSalesChannel->status == CustomerSalesChannelStatusEnum::OPEN ? $actions : [],


                ],
                'is_closed'          => $this->customerSalesChannel->status == CustomerSalesChannelStatusEnum::CLOSED,
                'product_texts_language' => [
                    ...$this->customerSalesChannel->productTextsLanguageForCustomer(),
                    'change_route' => [
                        'name'       => 'retina.dropshipping.customer_sales_channels.edit',
                        'parameters' => ['customerSalesChannel' => $this->customerSalesChannel->slug],
                    ],
                ],

                'tabs' => [
                    'current'    => $this->tab,
                    'navigation' => CustomerSalesChannelPortfolioTabsEnum::navigation()
                ],

                'bulk_import_product' => [
                    'title'               => [
                        'label'       => __("Bulk Import Portfolios"),
                        'information' => __('The list of column file: portfolios')
                    ],
                    'progressDescription' => __('Importing portfolios'),
                    'upload_spreadsheet'  => $this->buildUploadSpreadsheetConfig($this->customerSalesChannel)
                ],

                'routes'         => [
                    'bulk_upload'                 => $bulkUploadRoute,
                    'bulk_unlink'                 => [
                        'name'       => 'retina.models.dropshipping.bulk.unlink',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ],
                    'bulk_unlink_only'            => [
                        'name'       => 'retina.models.dropshipping.bulk.unlink_only',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ],
                    'bulk_retranslate'            => $this->customerSalesChannel->productTextsLocale() ? [
                        'name'       => 'retina.models.dropshipping.bulk.retranslate',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ],
                        'language'   => $this->customerSalesChannel->language->name,
                        'max'        => RetranslateRetinaPortfolios::MAX_PORTFOLIOS,
                    ] : false,
                    'batch_all_dimensions_update' => [
                        'name'       => 'retina.models.dropshipping.shopify.batch_all_dimensions_update',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ],
                    'batch_all'                   => $bulkAllRoute,
                    'batch_match'                 => $bulkMatchRoute,
                    'shopify_price_management'    => $this->customerSalesChannel->platform->type === PlatformTypeEnum::SHOPIFY ? [
                        'name'       => 'retina.models.dropshipping.shopify.price_management',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ] : false,
                    'fetch_products'              => match ($this->customerSalesChannel->platform->type) {
                        PlatformTypeEnum::WOOCOMMERCE => [
                            'name' => 'retina.json.dropshipping.customer_sales_channel.woo_products'
                        ],
                        PlatformTypeEnum::SHOPIFY => [
                            'name' => 'retina.json.dropshipping.customer_sales_channel.shopify_products'
                        ],
                        PlatformTypeEnum::EBAY => [
                            'name' => 'retina.json.dropshipping.customer_sales_channel.ebay_products'
                        ],
                        PlatformTypeEnum::TIKTOK => [
                            'name' => 'retina.json.dropshipping.customer_sales_channel.tiktok_products'
                        ],
                        PlatformTypeEnum::ALLEGRO => [
                            'name' => 'retina.json.dropshipping.customer_sales_channel.allegro_products'
                        ],
                        PlatformTypeEnum::WIX => [
                            'name' => 'retina.json.dropshipping.customer_sales_channel.wix_products'
                        ],
                        default => false
                    },
                    'single_create_new'           => match ($this->customerSalesChannel->platform->type) {
                        PlatformTypeEnum::WOOCOMMERCE => [
                            'name' => 'retina.models.portfolio.store_new_woo_product'
                        ],
                        PlatformTypeEnum::SHOPIFY => [
                            'name' => 'retina.models.portfolio.store_new_shopify_product'
                        ],
                        PlatformTypeEnum::EBAY => [
                            'name' => 'retina.models.portfolio.store_new_ebay_product'
                        ],
                        PlatformTypeEnum::TIKTOK => [
                            'name' => 'retina.models.portfolio.store_new_tiktok_product'
                        ],
                        PlatformTypeEnum::ALLEGRO => [
                            'name' => 'retina.models.portfolio.store_new_allegro_product'
                        ],
                        PlatformTypeEnum::WIX => [
                            'name' => 'retina.models.portfolio.store_new_wix_product'
                        ],
                        default => false
                    },
                    'single_match'                => match ($this->customerSalesChannel->platform->type) {
                        PlatformTypeEnum::WOOCOMMERCE => [
                            'name' => 'retina.models.portfolio.match_to_existing_woo_product'
                        ],
                        PlatformTypeEnum::SHOPIFY => [
                            'name' => 'retina.models.portfolio.match_to_existing_shopify_product'
                        ],
                        PlatformTypeEnum::EBAY => [
                            'name' => 'retina.models.portfolio.match_to_existing_ebay_product'
                        ],
                        PlatformTypeEnum::TIKTOK => [
                            'name' => 'retina.models.portfolio.match_to_existing_tiktok_product'
                        ],
                        PlatformTypeEnum::ALLEGRO => [
                            'name' => 'retina.models.portfolio.match_to_existing_allegro_product'
                        ],
                        PlatformTypeEnum::WIX => [
                            'name' => 'retina.models.portfolio.match_to_existing_wix_product'
                        ],
                        default => false
                    },
                    'itemRoute'                   => [
                        'name'       => 'retina.dropshipping.customer_sales_channels.filtered_products.index',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->slug
                        ]
                    ],
                    'addPortfolioRoute'           => [
                        'name'       => 'retina.models.customer_sales_channel.customer.product.store',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ],
                    'updatePortfolioRoute'        => [
                        'name'       => 'retina.models.portfolio.update',
                        'parameters' => []
                    ],
                    'clonePortfolioRoute'         => [
                        'method'     => 'post',
                        'name'       => 'retina.models.customer_sales_channel.portfolio.clone_manual',
                        'parameters' => [
                            'targetCustomerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ],
                    'batchDeletePortfolioRoute'   => [
                        'name'       => 'retina.models.customer_sales_channel.portfolio.batch.delete',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ],
                        'method'     => 'post'
                    ],
                ],
                'export_options' => self::exportOptions(),
                'download_route' => [
                    'xlsx' => [
                        'name'       => 'retina.dropshipping.customer_sales_channels.portfolios.download',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->slug,
                            'type'                 => 'portfolio_xlsx'
                        ]
                    ],
                    'csv'  => [
                        'name'       => 'retina.dropshipping.customer_sales_channels.portfolios.download',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->slug,
                            'type'                 => 'portfolio_csv'
                        ]
                    ],

                    'extended_properties' => [
                        'name'       => 'retina.dropshipping.customer_sales_channels.portfolios.download',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->slug,
                            'type'                 => 'portfolio_csv_extended_properties'
                        ]
                    ],
                    'json'                => [
                        'name'       => 'retina.dropshipping.customer_sales_channels.portfolios.download',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->slug,
                            'type'                 => 'portfolio_json'
                        ]
                    ],
                    'images'              => [
                        'name'       => 'retina.json.dropshipping.customer_sales_channel.upload_portfolio_zip_images',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id,
                        ]
                    ]
                ],

                'bundle_routes' => [
                    'store'     => [
                        'name'       => 'retina.models.dropshipping.bundles.store_or_update',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ],
                    'update'    => [
                        'name'       => 'retina.models.dropshipping.bundles.update',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ],
                    'delete'    => [
                        'name'       => 'retina.models.dropshipping.bundles.delete',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ],
                    'duplicate' => [
                        'name'       => 'retina.models.dropshipping.bundles.duplicate',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ],
                    'copy_to_channels' => $this->customer->customerSalesChannels()
                        ->whereNot('customer_sales_channels.id', $this->customerSalesChannel->id)
                        ->where('customer_sales_channels.status', CustomerSalesChannelStatusEnum::OPEN)
                        ->with('platform')
                        ->get()
                        ->map(fn (CustomerSalesChannel $channel) => [
                            'id'       => $channel->id,
                            'name'     => $channel->name ?: $channel->reference,
                            'platform' => $channel->platform?->name,
                        ])
                        ->values()
                        ->all(),
                    'images'    => [
                        'get'   => [
                            'name'       => 'retina.dropshipping.products.images.index',
                            'parameters' => []
                        ],
                        'store' => [
                            'name'       => 'retina.models.dropshipping.bundles.products.images.store',
                            'parameters' => [
                                'customerSalesChannel' => $this->customerSalesChannel->id
                            ]
                        ],
                        'edit'  => [
                            'name'       => 'retina.dropshipping.customer_sales_channels.bundles.show',
                            'parameters' => [
                                'customerSalesChannel' => $this->customerSalesChannel->slug
                            ]
                        ],
                    ],
                    'calculate' => [
                        'name'       => 'retina.models.dropshipping.bundles.products.calculate',
                        'parameters' => [
                            'customerSalesChannel' => $this->customerSalesChannel->id
                        ]
                    ],
                    'ai'        => [
                        'generate_images'      => [
                            'name'       => 'retina.models.dropshipping.bundles.products.images.generate',
                            'parameters' => [
                                'customerSalesChannel' => $this->customerSalesChannel->id
                            ]
                        ],
                        'generate_title'       => [
                            'name'       => 'retina.models.dropshipping.bundles.title.generate',
                            'parameters' => []
                        ],
                        'generate_description' => [
                            'name'       => 'retina.models.dropshipping.bundles.description.generate',
                            'parameters' => []
                        ]
                    ],
                ],

                'shop_data' => [
                    'currency_symbol' => $shop->currency->symbol,
                    'currency_code'   => $shop->currency->code,
                ],

                'content'     => [
                    'portfolio_empty' => [
                        'title'       => __("You don't have any items in your portfolio"),
                        'description' => __("To get started, add products to your channel."),
                        'separation'  => __("or"),
                        'add_button'  => __("Add Product"),
                    ]
                ],

                'step' => [
                    'current' => 0
                ],

                'product_count' => $this->customerSalesChannel->number_portfolios,


                'count_product_not_synced' => $countProductsNotSync,
                'already_in_store_notice'  => $this->alreadyInStoreNotice($this->customerSalesChannel),
                'platform_user_id'         => $platformUser?->id,
                'platform_data'            => PlatformsResource::make($this->customerSalesChannel->platform)->toArray(request()),

                CustomerSalesChannelPortfolioTabsEnum::PRODUCTS->value => $this->tab == CustomerSalesChannelPortfolioTabsEnum::PRODUCTS->value ?
                    fn () => DropshippingPortfoliosResource::collection($portfolios)
                    : Inertia::optional(fn () => DropshippingPortfoliosResource::collection($portfolios)),

                CustomerSalesChannelPortfolioTabsEnum::BUNDLES->value => $this->tab == CustomerSalesChannelPortfolioTabsEnum::BUNDLES->value ?
                    fn () => DropshippingPortfoliosResource::collection($portfolios)
                    : Inertia::optional(fn () => DropshippingPortfoliosResource::collection($portfolios)),


                CustomerSalesChannelPortfolioTabsEnum::LOGS->value => $this->tab == CustomerSalesChannelPortfolioTabsEnum::LOGS->value ?
                    fn () => PlatformPortfolioLogsResource::collection(IndexPlatformPortfolioLogs::run($this->customerSalesChannel, CustomerSalesChannelPortfolioTabsEnum::LOGS->value))
                    : Inertia::optional(fn () => PlatformPortfolioLogsResource::collection(IndexPlatformPortfolioLogs::run($this->customerSalesChannel, CustomerSalesChannelPortfolioTabsEnum::LOGS->value))),


                'is_platform_connected'                                     => $this->customerSalesChannel->platform_status,
                'customer_sales_channel'                                    => RetinaCustomerSalesChannelResource::make($this->customerSalesChannel)->toArray(request()),
                'channels'                                                  => CustomerSalesChannelsResourceTOFIX::collection($channels), //  Do now use the resource. Use an array of necessary data
                'download_portfolio_customer_sales_channel_url'             => $last_active_download_portfolio_customer_sales_channel_url,
                'last_created_at_download_portfolio_customer_sales_channel' => $last_created_at_download_portfolio_customer_sales_channel,
                'ebay_warehouse_policy_msg'                                 => [
                    'show_msg'         => $this->customerSalesChannel->platform->type == PlatformTypeEnum::EBAY && EbayOverseasWarehousePolicy::isAffected($this->customer->deliveryAddress->country_code),
                    'customer_country' => $this->customer->deliveryAddress->country->name
                ],
            ]
        )
            ->table($this->tableStructure(prefix: CustomerSalesChannelPortfolioTabsEnum::PRODUCTS->value))
            ->table(IndexPlatformPortfolioLogs::make()->tableStructure(null, CustomerSalesChannelPortfolioTabsEnum::LOGS->value))
            ->table(IndexRetinaBundles::make()->tableStructure($this->customerSalesChannel, null, CustomerSalesChannelPortfolioTabsEnum::BUNDLES->value));
    }

    public function tableStructure(?array $modelOperations = null, $prefix = null): \Closure
    {
        return function (InertiaTable $table) use ($modelOperations, $prefix) {
            if ($prefix) {
                $table
                    ->name($prefix)
                    ->pageName($prefix.'Page');
            }
            $table->withLabelRecord([__('product'), __('products')]);
            $table
                ->withGlobalSearch()
                ->withModelOperations($modelOperations)
                ->withEmptyState([
                    'title' => __('No products found'),
                    'count' => $this->customerSalesChannel->number_portfolios
                ]);

            $table->column(key: 'image', label: '', canBeHidden: false, searchable: true);
            $table->column(key: 'name', label: __('Product'), canBeHidden: false, sortable: true, searchable: true);

            if ($this->customerSalesChannel->platform->type == PlatformTypeEnum::MANUAL) {
                $table->column(key: 'product_state', label: '', canBeHidden: false);
            }

            if ($this->customerSalesChannel->status !== CustomerSalesChannelStatusEnum::CLOSED) {
                $table->column(key: 'actions', label: '', canBeHidden: false);
            }

            if ($this->customerSalesChannel->platform->type !== PlatformTypeEnum::MANUAL) {
                $table->column(key: 'status', label: __('Status'));
                $table->column(key: 'message', label: '', canBeHidden: false);

                $matchesLabel = __($this->customerSalesChannel->platform->name.' product');

                $table->column(key: 'matches', label: $matchesLabel, canBeHidden: false);
                $table->column(key: 'create_new', label: '', canBeHidden: false);
            }


            $table->column(key: 'delete', label: '', canBeHidden: false);
        };
    }

    /**
     * @return array<string, array<int, array{key: string, label: string}>>
     */
    public static function exportOptions(): array
    {
        return [
            'columns'                => [
                ['key' => 'product_code', 'label' => __('Product code')],
                ['key' => 'product_user_reference', 'label' => __('Product user reference')],
                ['key' => 'department_code', 'label' => __('Department code')],
                ['key' => 'department_name', 'label' => __('Department name')],
                ['key' => 'subdepartment_code', 'label' => __('Sub Department code')],
                ['key' => 'subdepartment_name', 'label' => __('Sub Department name')],
                ['key' => 'family_code', 'label' => __('Family code')],
                ['key' => 'family_name', 'label' => __('Family name')],
                ['key' => 'product_name', 'label' => __('Product name')],
                ['key' => 'barcode', 'label' => __('Barcode (EAN/GTIN)')],
                ['key' => 'materials_ingredients', 'label' => __('Materials/Ingredients')],
                ['key' => 'unit_dimensions', 'label' => __('Unit dimensions')],
                ['key' => 'unit_net_weight', 'label' => __('Unit net weight')],
                ['key' => 'package_weight_shipping', 'label' => __('Package weight (shipping)')],
                ['key' => 'country_of_origin', 'label' => __('Country of origin')],
                ['key' => 'tariff_code', 'label' => __('Tariff code')],
                ['key' => 'duty_rate', 'label' => __('Duty rate')],
                ['key' => 'hts_us', 'label' => __('HTS US')],
                ['key' => 'available_quantity', 'label' => __('Stock')],
                ['key' => 'status', 'label' => __('Status')],
                ['key' => 'for_sale', 'label' => __('For sale')],
                ['key' => 'data_updated', 'label' => __('Data updated')],
                ['key' => 'eu_responsible_person', 'label' => __('EU responsible person')],
                ['key' => 'manufacturer', 'label' => __('Manufacturer')],
                ['key' => 'warnings', 'label' => __('Warnings')],
                ['key' => 'how_to_use', 'label' => __('How to use')],
                ['key' => 'sds', 'label' => 'SDS'],
                ['key' => 'ifra', 'label' => 'IFRA'],
                ['key' => 'allergen_declarations', 'label' => __('Allergen Declarations')],
                ['key' => 'cpsr', 'label' => 'CPSR'],
                ['key' => 'declaration_of_conformity', 'label' => __('Declaration of Conformity')],
                ['key' => 'test_reports', 'label' => __('Test Reports')],
            ],
            'product_states'         => [
                ['key' => 'active', 'label' => __('Active')],
                ['key' => 'discontinuing', 'label' => __('Discontinuing')],
                ['key' => 'discontinued', 'label' => __('Discontinued')],
            ],
            'product_availabilities' => [
                ['key' => 'exclude_not_for_sale', 'label' => __('Exclude products that are not for sale')],
                ['key' => 'exclude_out_of_stocks', 'label' => __('Exclude products that are out of stock')],
                ['key' => 'only_not_for_sale', 'label' => __('Only products that are not for sale')],
            ],
        ];
    }

    public function getBreadcrumbs(CustomerSalesChannel $customerSalesChannel): array
    {
        return
            array_merge(
                ShowRetinaCustomerSalesChannelDashboard::make()->getBreadcrumbs($customerSalesChannel),
                [
                    [
                        'type'   => 'simple',
                        'simple' => [
                            'route' => [
                                'name'       => 'retina.dropshipping.customer_sales_channels.portfolios.index',
                                'parameters' => [
                                    $customerSalesChannel->slug
                                ]
                            ],
                            'label' => __('My Products'),
                        ]
                    ]
                ]
            );
    }

    protected function buildUploadSpreadsheetConfig(CustomerSalesChannel $customerSalesChannel): array
    {
        $downloadRoute = 'retina.dropshipping.portfolio_template.export';

        return [
            'event'           => 'action-progress',
            'channel'         => 'retina.personal.'.$this->webUser->id,
            'required_fields' => ['sku', 'title'],
            'template'        => [
                'label' => __('Download template (.xlsx)'),
            ],
            'route'           => [
                'upload'   => [
                    'name'       => 'retina.models.customer_sales_channel.portfolios.bulk_import',
                    'parameters' => [
                        'customerSalesChannel' => $customerSalesChannel->id
                    ]
                ],
                'history'  => [
                    'name'       => 'retina.dropshipping.customer_sales_channels.portfolios.bulk_import_history',
                    'parameters' => [
                        'customerSalesChannel' => $customerSalesChannel->slug
                    ]
                ],
                'download' => [
                    'name'       => $downloadRoute,
                    'parameters' => [
                        'type' => 'xlsx'
                    ]
                ],
            ],
        ];
    }
}
