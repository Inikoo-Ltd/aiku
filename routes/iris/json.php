<?php

/*
 * author Arya Permana - Kirin
 * created on 05-06-2025-14h-26m
 * github: https://github.com/KirinZero0
 * copyright 2025
*/


use App\Actions\Helpers\TaxNumber\GetEuVatNumberFromAdoszam;
use App\Actions\Catalogue\Product\Json\GetIrisBasketTransactions;
use App\Actions\Catalogue\Product\Json\GetIrisBasketTransactionsInCollection;
use App\Actions\Catalogue\Product\Json\GetIrisBasketTransactionsInProduct;
use App\Actions\Catalogue\Product\Json\GetIrisBasketTransactionsInProductCategory;
use App\Actions\Catalogue\Product\Json\GetIrisInStockProductsInCollection;
use App\Actions\Catalogue\Product\Json\GetIrisInStockProductsInProductCategory;
use App\Actions\Catalogue\Product\Json\GetIrisLastOrderedProducts;
use App\Actions\Catalogue\Product\Json\GetIrisOutOfStockProductsInCollection;
use App\Actions\Catalogue\Product\Json\GetIrisInStockNewInProducts;
use App\Actions\Catalogue\Product\Json\GetIrisOutOfStockNewInProducts;
use App\Actions\Catalogue\Product\Json\GetIrisPortfoliosInNewIn;
use App\Actions\Catalogue\Product\Json\GetIrisOutOfStockProductsInProductCategory;
use App\Actions\Catalogue\Product\Json\GetIrisPortfoliosInCollection;
use App\Actions\Catalogue\Product\Json\GetIrisPortfoliosInProductCategory;
use App\Actions\Catalogue\Product\Json\GetIrisProductAlternatives;
use App\Actions\Catalogue\Product\Json\GetIrisProductEcomOrdering;
use App\Actions\Catalogue\Product\Json\GetIrisProductTrends;
use App\Actions\Catalogue\Product\Json\GetIrisProductsInCollection;
use App\Actions\Catalogue\Product\Json\GetIrisProductsInProductCategory;
use App\Actions\Catalogue\Product\Json\GetProductsOfVariant;
use App\Actions\Catalogue\Product\Json\GetVariantAndProducts;
use App\Actions\Catalogue\ProductCategory\Json\GetFamiliesComparisonDetail;
use App\Actions\Catalogue\ProductCategory\Json\GetFamiliesForComparisonOption;
use App\Actions\Catalogue\ProductCategory\Json\GetFamiliesUnderDepartmentPage;
use App\Actions\Catalogue\Shop\Json\FetchProductReviewThirdParty;
use App\Actions\CRM\WebUser\Retina\Json\GetRedirectUrl;
use App\Actions\Dropshipping\CustomerSalesChannel\Json\GetCustomerCollectionSalesChannelIds;
use App\Actions\Dropshipping\CustomerSalesChannel\Json\GetCustomerProductCategorySalesChannelIds;
use App\Actions\Dropshipping\CustomerSalesChannel\Json\GetCustomerProductSalesChannelIds;
use App\Actions\Helpers\Brand\Json\GetIrisBrands;
use App\Actions\Iris\Appointment\GetIrisAppointmentTypes;
use App\Actions\Iris\ProductionCalculator\CalculateIrisProductionEstimate;
use App\Actions\Helpers\Brand\Json\GetIrisShopBrands;
use App\Actions\Helpers\Tag\Json\GetIrisShopTags;
use App\Actions\Helpers\Tag\Json\GetIrisTags;
use App\Actions\Iris\Basket\FetchIrisEcomBasket;
use App\Actions\Iris\Basket\GetIrisBasketTransactionProductData;
use App\Actions\Iris\Catalogue\FetchFamilyListCustomSorted;
use App\Actions\Iris\CRM\GetIrisProductLastSeen;
use App\Actions\Iris\CRM\StoreIrisProductLastSeen;
use App\Actions\Iris\Json\GetBanner;
use App\Actions\Iris\Json\GetIrisFirstHitData;
use App\Actions\Iris\Json\GetIrisFooterData;
use App\Actions\Iris\Json\GetIrisRegistrationData;
use App\Actions\Iris\Json\GetIrisSidebarData;
use App\Actions\Iris\Json\GetRetinaEcomCustomerData;
use App\Actions\Iris\Reviews\FetchIrisReviewsInWebpage;
use App\Actions\Retina\Dropshipping\CustomerSalesChannel\UI\IndexRetinaDropshippingCustomerSalesChannels;
use App\Actions\Retina\Dropshipping\Portfolio\ZentradaWebApi;
use App\Actions\Iris\Blog\GetIrisBlogs;
use App\Actions\Reviews\GetReviewableReviews;
use App\Actions\Reviews\GetReviews;
use App\Actions\Reviews\Iris\GetIrisReviews;
use App\Actions\Search\GetIrisSearchFeaturedItems;
use App\Actions\Search\GetIrisSearchKeepExploring;
use App\Actions\Search\RecordWebsiteSearchClick;
use App\Actions\Search\RecordWebsiteSearchSuggestionsViewed;
use App\Actions\Search\SearchIrisCatalogue;
use App\Actions\Search\SearchIrisCataloguePage;
use App\Actions\Iris\ShoppingAssistant\AskIrisShoppingAssistant;
use App\Actions\Iris\ShoppingAssistant\ForgetIrisShoppingAssistantShopProfile;
use App\Actions\Iris\ShoppingAssistant\GetIrisShoppingAssistantPanel;
use App\Actions\Iris\CustomerClaim\IndexIrisCustomerClaimOrders;
use App\Actions\Iris\CustomerClaim\ShowIrisCustomerClaim;
use App\Actions\Iris\CustomerClaim\ShowIrisCustomerClaimForm;
use App\Actions\Iris\CustomerClaim\StoreIrisCustomerClaim;
use App\Actions\Iris\ShoppingAssistant\HandOverIrisShoppingAssistant;
use App\Actions\Iris\ShoppingAssistant\StoreIrisShoppingAssistantPanelEvent;
use App\Actions\Iris\ShoppingAssistant\IndexIrisShoppingAssistantConversations;
use App\Actions\Iris\ShoppingAssistant\ShowIrisShoppingAssistantConversation;
use App\Actions\Iris\ShoppingAssistant\StoreIrisShoppingAssistantEvent;
use App\Actions\Iris\ShoppingAssistant\StoreIrisShoppingAssistantFeedback;
use App\Actions\Iris\WebsiteDialog\GetIrisWebsiteDialogDismissals;
use App\Actions\Iris\WebsiteDialog\StoreIrisWebsiteDialogDismissal;
use Illuminate\Support\Facades\Route;

Route::middleware(["retina-auth:retina"])->group(function () {
    Route::get('basket/transaction-data', GetIrisBasketTransactions::class)->name('basket.transaction_data');

    Route::get('product-category/{productCategory:id}/portfolio-data', GetIrisPortfoliosInProductCategory::class)->name('product_category.portfolio_data')->whereNumber('productCategory');
    Route::get('product-category/{productCategory:id}/transaction-data', GetIrisBasketTransactionsInProductCategory::class)->name('product_category.transaction_data')->whereNumber('productCategory');
    Route::get('product/{product:id}/transaction-data', GetIrisBasketTransactionsInProduct::class)->name('product.transaction_data')->withoutScopedBindings()->whereNumber('product');

    Route::get('collection/{collection:id}/transaction-data', GetIrisBasketTransactionsInCollection::class)->name('collection.transaction_data')->whereNumber('collection');

    Route::get('website-dialog-dismissals', GetIrisWebsiteDialogDismissals::class)->name('website_dialog_dismissals.index');
    Route::post('website-dialog-dismissals/{websiteDialog:ulid}', StoreIrisWebsiteDialogDismissal::class)->name('website_dialog_dismissals.store')->withoutScopedBindings();

    Route::post('shopping-assistant/ask', AskIrisShoppingAssistant::class)->name('shopping_assistant.ask')->middleware('throttle:shopping-assistant');
    Route::post('shopping-assistant/hand-over', HandOverIrisShoppingAssistant::class)->name('shopping_assistant.hand_over')->middleware('throttle:6,1');
    Route::get('shopping-assistant/panel', GetIrisShoppingAssistantPanel::class)->name('shopping_assistant.panel')->middleware('throttle:30,1');
    Route::delete('shopping-assistant/shop-profile', ForgetIrisShoppingAssistantShopProfile::class)->name('shopping_assistant.shop_profile.delete')->middleware('throttle:10,1');
    Route::post('shopping-assistant/panel/events', StoreIrisShoppingAssistantPanelEvent::class)->name('shopping_assistant.panel.events.store')->middleware('throttle:120,1');
    Route::get('shopping-assistant/conversations', IndexIrisShoppingAssistantConversations::class)->name('shopping_assistant.index')->middleware('throttle:60,1');
    Route::get('shopping-assistant/{conversation:ulid}', ShowIrisShoppingAssistantConversation::class)->name('shopping_assistant.show')->middleware('throttle:120,1')->withoutScopedBindings();
    Route::post('shopping-assistant/{conversation:ulid}/events', StoreIrisShoppingAssistantEvent::class)->name('shopping_assistant.events.store')->middleware('throttle:120,1')->withoutScopedBindings();
    Route::post('shopping-assistant/{conversation:ulid}/feedback', StoreIrisShoppingAssistantFeedback::class)->name('shopping_assistant.feedback.store')->middleware('throttle:60,1')->withoutScopedBindings();

    Route::get('claims/orders', IndexIrisCustomerClaimOrders::class)->name('customer_claims.orders')->middleware('throttle:60,1');
    Route::get('claims/orders/{orderId}/form', ShowIrisCustomerClaimForm::class)->name('customer_claims.form')->middleware('throttle:60,1')->whereNumber('orderId');
    Route::post('claims', StoreIrisCustomerClaim::class)->name('customer_claims.store')->middleware('throttle:10,1');
    Route::get('claims/{ulid}', ShowIrisCustomerClaim::class)->name('customer_claims.show')->middleware('throttle:60,1');
});


Route::middleware(["iris-relax-auth:retina"])->group(function () {
    Route::get('zentrada-web-api', ZentradaWebApi::class)->name('zentrada_web_api');

    Route::get('basket-transaction-product-data/{transaction:id}', GetIrisBasketTransactionProductData::class)->name('basket_transaction_product_data')->whereNumber('transaction');

    Route::get('canonical-redirect', GetRedirectUrl::class)->name('canonical_redirect');
    Route::get('eu-vat-number-from-adoszam', GetEuVatNumberFromAdoszam::class)->name('eu_vat_number_from_adoszam');

    Route::get('product-last-seen/{webpage:id}', GetIrisProductLastSeen::class)->name('product_last_seen.index')->withoutScopedBindings()->whereNumber('webpage');
    Route::post('product-last-seen/{webpage:id}', StoreIrisProductLastSeen::class)->name('product_last_seen.store')->withoutScopedBindings()->whereNumber('webpage');
    Route::get('product/{product:id}/alternatives', GetIrisProductAlternatives::class)->name('product.alternatives')->withoutScopedBindings()->whereNumber('product');
    Route::get('product-trends', GetIrisProductTrends::class)->name('product_trends.index');

    Route::get('search/catalogue', SearchIrisCatalogue::class)->name('search.catalogue')->middleware('throttle:iris-search');
    Route::get('search/catalogue-page', SearchIrisCataloguePage::class)->name('search.catalogue_page')->middleware('throttle:iris-search');
    Route::get('search/keep-exploring', GetIrisSearchKeepExploring::class)->name('search.keep_exploring')->middleware('throttle:iris-search');
    Route::post('search/click', RecordWebsiteSearchClick::class)->name('search.click')->middleware('throttle:iris-search');
    Route::post('search/suggestions-viewed', RecordWebsiteSearchSuggestionsViewed::class)->name('search.suggestions_viewed')->middleware('throttle:iris-search');
    Route::get('search/featured-items', GetIrisSearchFeaturedItems::class)->name('search.featured_items')->middleware('throttle:iris-search');

    Route::get('/sidebar', GetIrisSidebarData::class)->name('sidebar');
    Route::get('/footer', GetIrisFooterData::class)->name('footer');

    Route::get('registration-data', GetIrisRegistrationData::class)->name('registration_data');

    Route::get('appointments', GetIrisAppointmentTypes::class)->name('appointments.index');
    Route::get('production-estimate', CalculateIrisProductionEstimate::class)->name('production_estimate')->middleware('throttle:60,1');

    Route::get('first-hit', GetIrisFirstHitData::class)->name('first_hit');
    Route::get('ecom-customer-data', GetRetinaEcomCustomerData::class)->name('ecom_customer_data');

    Route::get('collection/{collection:id}/portfolio-data', GetIrisPortfoliosInCollection::class)->name('collection.portfolio_data')->whereNumber('collection');
    Route::get('tags', GetIrisTags::class)->name('tags.index');
    Route::get('brands', GetIrisBrands::class)->name('brands.index');

    Route::get('/fetch-basket', FetchIrisEcomBasket::class)->name('fetch_basket');

    Route::get('shop-tags', GetIrisShopTags::class)->name('shops.tags.index');
    Route::get('shop-brands', GetIrisShopBrands::class)->name('shops.brands.index');

    Route::get('product-category/{productCategory:id}/last-ordered-products', GetIrisLastOrderedProducts::class)->name('product_category.last-ordered-products.index')->whereNumber('productCategory');
    Route::get('product-category/{productCategory:id}/products', GetIrisProductsInProductCategory::class)->name('product_category.products.index')->whereNumber('productCategory');
    Route::get('product-category/{productCategory:id}/in-stock-products', GetIrisInStockProductsInProductCategory::class)->name('product_category.in_stock_products.index')->whereNumber('productCategory');
    Route::get('product-category/{productCategory:id}/out-of-stock-products', GetIrisOutOfStockProductsInProductCategory::class)->name('product_category.out_of_stock_products.index')->whereNumber('productCategory');
    Route::get('collection/{collection:id}/products', GetIrisProductsInCollection::class)->name('collection.products.index')->whereNumber('collection');
    Route::get('collection/{collection:id}/in-stock-products', GetIrisInStockProductsInCollection::class)->name('collection.in_stock_products.index')->whereNumber('collection');
    Route::get('collection/{collection:id}/out-of-stock-products', GetIrisOutOfStockProductsInCollection::class)->name('collection.out_of_stock_products.index')->whereNumber('collection');
    Route::get('new-in/in-stock-products', GetIrisInStockNewInProducts::class)->name('new_in.in_stock_products.index');
    Route::get('new-in/out-of-stock-products', GetIrisOutOfStockNewInProducts::class)->name('new_in.out_of_stock_products.index');
    Route::get('new-in/portfolio-data', GetIrisPortfoliosInNewIn::class)->name('new_in.portfolio_data');
    Route::get('customer/{customer:id}/product/{product:id}/channels', GetCustomerProductSalesChannelIds::class)->name('customer.product.channel_ids.index')->withoutScopedBindings()->whereNumber(['customer', 'product']);
    Route::get('customer/{customer:id}/product-category/{productCategory:id}/channels', GetCustomerProductCategorySalesChannelIds::class)->name('customer.product_category.channel_ids.index')->withoutScopedBindings()->whereNumber(['customer', 'productCategory']);
    Route::get('customer/{customer:id}/collection/{collection:id}/channels', GetCustomerCollectionSalesChannelIds::class)->name('customer.collection.channel_ids.index')->withoutScopedBindings()->whereNumber(['customer', 'collection']);

    Route::get('channels', IndexRetinaDropshippingCustomerSalesChannels::class)->name('channels.index');
    Route::get('product/{product:id}', GetIrisProductEcomOrdering::class)->name('product.ecom_ordering_data')->whereNumber('product');

    Route::get('variant/{variant:id}/products', GetProductsOfVariant::class)->name('products.variant')->whereNumber('variant');
    Route::get('variant/{variant:id}', GetVariantAndProducts::class)->name('variant')->whereNumber('variant');


    Route::get('banner/{banner:id}', GetBanner::class)->name('get_banner')->whereNumber('banner');

    // Reviews
    Route::get('reviews', GetReviews::class)->name('reviews.index');
    Route::get('shop/{shop:id}/reviews', [GetReviewableReviews::class, 'inShop'])->name('reviews.shop.show')->whereNumber('shop');
    Route::get('product/{product:id}/reviews', [GetReviewableReviews::class, 'inProduct'])->name('reviews.product.show')->withoutScopedBindings()->whereNumber('product');
    Route::get('product-category/{productCategory:id}/reviews', [GetReviewableReviews::class, 'inProductCategory'])->name('reviews.product_category.show')->whereNumber('productCategory');
    Route::get('product/{product:id}/reviews-third-party', FetchProductReviewThirdParty::class)->name('reviews.third_party.product_review')->whereNumber('product');

    // Families Custom Sort
    Route::get('{webpage:slug}/{productCategory}/families', FetchFamilyListCustomSorted::class)->name('website.category.family_list_sorted');

    // Families list under department page
    Route::get('{productCategory}/family-under-department', GetFamiliesUnderDepartmentPage::class)->name('website.category.family_under_department');
    // Families list for range comparison in Family Page Workshop
    Route::get('{productCategory}/comparison-detail', GetFamiliesComparisonDetail::class)->name('website.category.comparison_detail');
    Route::get('{productCategory}/comparison-option', GetFamiliesForComparisonOption::class)->name('website.category.comparison_option');

    // Blogs
    Route::get('blogs', GetIrisBlogs::class)->name('blogs.index');

    Route::get('{webpage:slug}/reviews', FetchIrisReviewsInWebpage::class)->name('fetch_reviews');
    Route::get('reviews/{webpage:id}', GetIrisReviews::class)->name('fetch_reviews_new')->whereNumber('webpage');

});
