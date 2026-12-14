<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 08 Feb 2024 16:50:59 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

use App\Actions\Retina\Dropshipping\Bundle\UI\RedirectIrisToRetinaBundle;
use App\Actions\Helpers\Media\UI\ShowIrisAudio;
use App\Actions\Iris\Appointment\ShowIrisAppointment;
use App\Actions\Iris\Media\DownloadIrisAttachment;
use Illuminate\Support\Facades\Route;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;
use App\Actions\Web\Webpage\Iris\ShowIrisSitemap;
use App\Actions\Web\Webpage\Iris\ShowIrisWebpage;
use App\Actions\Web\Website\LlmsTxt\ServeLlmsTxt;
use App\Actions\Accounting\Invoice\IrisPdfInvoice;
use App\Actions\Iris\Catalogue\DownloadIrisProduct;
use App\Actions\Web\Webpage\Iris\ShowIrisFavicon;
use App\Actions\Web\Webpage\Iris\ShowIrisRobotsTxt;
use App\Actions\Web\Webpage\Iris\ShowIrisSubSitemap;
use App\Actions\Web\Webpage\Iris\ShowIrisWebpagesList;
use App\Actions\Web\Webpage\Iris\ShowIrisBlogDashboard;
use App\Actions\Web\Webpage\Iris\ShowIrisNewslettersDashboard;
use App\Actions\Web\Webpage\Iris\ShowIrisProductGuidesDashboard;
use App\Actions\Web\Webpage\Iris\ShowIrisBusinessTipsDashboard;
use App\Actions\Web\Webpage\Iris\ShowIrisVideosDashboard;
use App\Actions\Web\Webpage\Iris\ShowIrisDropshippingGuidesDashboard;
use App\Actions\Web\Webpage\Iris\ShowIrisIntegrationsGuidesDashboard;
use App\Actions\Comms\Unsubscribe\ShowUnsubscribeFromAurora;
use App\Actions\Accounting\Payment\CheckoutCom\ReceiveCheckoutComPaymentWebhook;
use App\Actions\Web\Webpage\Iris\ShowIrisCatalogue;
use App\Actions\Iris\Reviews\ShowIrisFamilyReview;
use App\Actions\Iris\Reviews\ShowIrisOrderReview;
use App\Actions\Iris\Reviews\ShowIrisOrderReviewPreview;
use App\Actions\Iris\Reviews\ShowIrisProductReview;
use App\Actions\Iris\Reviews\ShowIrisReviews;
use App\Actions\Iris\Docs\ShowIrisDoc;
use App\Actions\Iris\Docs\ShowIrisDocs;
use App\Http\Middleware\HideRetailPricesFromIrisVisitors;
use App\Http\Middleware\ShortenIrisJsonImageUrls;
use Laravel\Nightwatch\Http\Middleware\Sample;

Route::get('robots.txt', ShowIrisRobotsTxt::class)->name('iris_robots');

Route::withoutMiddleware([StartSession::class, ShareErrorsFromSession::class, VerifyCsrfToken::class])->group(function () {
    Route::get('favicon.ico', ShowIrisFavicon::class)->name('iris_favicon');
    Route::get('{icon}', ShowIrisFavicon::class)->where('icon', 'apple-touch-icon(-\d+x\d+)?(-precomposed)?\.png')->name('iris_apple_touch_icon');
});

Route::get('{path}', function () {
    return redirect('/image_not_found.png');
})->where('path', '.*\.(png|jpe?g|gif)$');


Route::name('webhooks.')->group(function () {
    Route::any('webhooks/checkout-com-payment', ReceiveCheckoutComPaymentWebhook::class)->name('checkout_com_payment');
});

Route::get('/health-ping', function () {
    return response('OK', 200);
});

Route::get('wi/{image}', function () {
    return redirect('/image_not_found.png');
})->where('image', '.*')->name('wi.not_found');


Route::get(".well-known/apple-developer-merchantid-domain-association", function () {
    return config('services.apple_pay.verification_string', '');
})->name("apple-pay-verification");

Route::prefix("disclosure")
    ->name("disclosure.")
    ->group(__DIR__."/disclosure.php");

Route::middleware(Sample::always())->prefix("unsubscribe")
    ->name("unsubscribe.")
    ->group(__DIR__."/unsubscribe.php");


Route::get('/unsubscribe.php', ShowUnsubscribeFromAurora::class)->name('unsubscribe.aurora')->middleware(Sample::always());

Route::middleware([Sample::always(), HideRetailPricesFromIrisVisitors::class, ShortenIrisJsonImageUrls::class])->prefix("json")
    ->name("json.")
    ->group(__DIR__."/json.php");

Route::get('audio/{media:ulid}', ShowIrisAudio::class)->name('audio');
Route::middleware(["iris-relax-auth:retina", HideRetailPricesFromIrisVisitors::class])->group(function () {
    Route::middleware(Sample::always())->prefix("models")
        ->name("models.")
        ->group(__DIR__."/models.php");

    Route::get('attachment/{media:ulid}/download', DownloadIrisAttachment::class)->name('attach.download')->withoutScopedBindings();

    Route::get('data-feed.csv', DownloadIrisProduct::class)->name('shop.data_feed');
    Route::get('{productCategory}/data-feed.csv', [DownloadIrisProduct::class, 'inProductCategory'])->name('product_category.data_feed');
    Route::get('redirect-bundle-to-retina', RedirectIrisToRetinaBundle::class)->name('redirect_bundle_to_retina');

    Route::prefix("catalogue")
        ->name("catalogue.")
        ->group(__DIR__."/catalogue.php");


    Route::prefix("")->group(function () {
        Route::group([], __DIR__.'/system.php');

        Route::get('/sitemap.xml', ShowIrisSitemap::class)->name('iris_sitemap');
        Route::get('/sitemaps/{sitemapType}.xml', ShowIrisSubSitemap::class)
            ->where('sitemapType', 'products|departments|sub_departments|families|contents|blogs|pages|collections')
            ->name('iris_sitemap_sub');
        Route::get('/warming_base.txt', [ShowIrisWebpagesList::class, 'base'])->name('warming.base');
        Route::get('/warming_families.txt', [ShowIrisWebpagesList::class, 'families'])->name('warming.families');
        Route::get('/warming_products.txt', [ShowIrisWebpagesList::class, 'products'])->name('warming.products');

        Route::get('/invoice/{invoice:ulid}', IrisPdfInvoice::class)->name('iris_invoice');
        Route::get('/appointment/{appointment:id}/{token}', ShowIrisAppointment::class)->name('iris_appointment')->whereNumber('appointment');
        Route::get('/attachment/{media:ulid}', DownloadIrisAttachment::class)->name('iris_attachment');
        Route::get('/blog', ShowIrisBlogDashboard::class)->name('iris_blog');
        Route::get('/david-aw-news', ShowIrisNewslettersDashboard::class)->name('iris_newsletters');
        Route::get('/product-guides', ShowIrisProductGuidesDashboard::class)->name('iris_product_guides');
        Route::get('/docs', ShowIrisDocs::class)->name('iris_docs');
        Route::get('/docs/{slug}', ShowIrisDoc::class)->name('iris_doc')->where('slug', '[a-z0-9-]+');
        Route::get('/business-tips', ShowIrisBusinessTipsDashboard::class)->name('iris_business_tips');
        Route::get('/videos', ShowIrisVideosDashboard::class)->name('iris_videos');
        Route::get('/integrations-guides', ShowIrisIntegrationsGuidesDashboard::class)->name('iris_integrations_guides');
        Route::get('/dropshipping-guides', ShowIrisDropshippingGuidesDashboard::class)->name('iris_dropshipping_guides');

        // LLMs.txt for AI crawlers
        Route::get('/llms.txt', ServeLlmsTxt::class)->name('iris_llms_txt');

        //system
        Route::get('/catalogue', ShowIrisCatalogue::class)->name('catalogue_iris');

        Route::get('/reviews', ShowIrisReviews::class)->name('reviews');
        Route::get('/customer-reviews', ShowIrisReviews::class)->name('customer_reviews');

        Route::get('/reviews/product/{product}', ShowIrisProductReview::class)->name('reviews.product');
        Route::get('/reviews/family/{family}', ShowIrisFamilyReview::class)->name('reviews.family');
        Route::get('/review/preview/{token}', ShowIrisOrderReviewPreview::class)->name('order_review.preview');
        Route::get('/review/{order:id}/{token}', ShowIrisOrderReview::class)->name('order_review')->whereNumber('order');

        Route::get('/{path?}', ShowIrisWebpage::class)->name('iris_webpage');
        Route::get('/{parentPath1}/{path}', [ShowIrisWebpage::class, 'deep1'])->name('iris_webpage.deep1');
        Route::get('/{parentPath1}/{parentPath2}/{path}', [ShowIrisWebpage::class, 'deep2'])->name('iris_webpage.deep2');
        Route::get('/{parentPath1}/{parentPath2}/{parentPath3}/{path}', [ShowIrisWebpage::class, 'deep3'])->name('iris_webpage.deep3');
        Route::get('/{parentPath1}/{parentPath2}/{parentPath3}/{parentPath4}/{path}', [ShowIrisWebpage::class, 'deep4'])->name('iris_webpage.deep4');
    });
    // do not put any route below here, put it above {parentPath1}/... routes

});
