<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 19 Sep 2023 12:10:17 Malaysia Time, Pantai Lembeng, Bali, Indonesia
 * Copyright (c) 2023, Raul A Perusquia Flores
 */

use App\Actions\CRM\WebUser\Retina\GoogleLoginRetina;
use App\Actions\CRM\WebUser\Retina\RetinaLogin;
use App\Actions\CRM\WebUser\Retina\RetinaLogout;
use App\Actions\CRM\WebUser\Retina\UI\AuthenticateRetinaShopifyUser;
use App\Actions\CRM\WebUser\Retina\UI\ShowFinishPreRetinaRegister;
use App\Actions\CRM\WebUser\Retina\UI\ShowRetinaLogin;
use App\Actions\CRM\WebUser\Retina\UI\ShowRetinaPrepareAccount;
use App\Actions\CRM\WebUser\Retina\UI\ShowRetinaRegisterChooseMethod;
use App\Actions\CRM\WebUser\Retina\UI\ShowRetinaRegisterWithGoogle;
use App\Actions\CRM\WebUser\Retina\UI\ShowRetinaResetWebUserPassword;
use App\Actions\CRM\WebUser\Retina\UI\ShowRetinaResetWebUserPasswordError;
use App\Actions\CRM\WebUser\Retina\UI\ShowStandAloneRegistration;
use App\Actions\CRM\WebUser\Retina\UpdateRetinaWebUserPassword;
use App\Actions\Retina\CRM\ShowRetinaCompanyDetails;
use App\Actions\Retina\CRM\UpdateRetinaCompanyDetails;
use App\Actions\Retina\SysAdmin\RegisterRetinaFromGoogle;
use App\Actions\Retina\SysAdmin\RegisterRetinaFromStandalone;
use App\Actions\Retina\UI\Auth\SendRetinaResetPasswordEmail;
use App\Actions\Retina\UI\Auth\ShowForgotPasswordForm;
use App\Actions\Reviews\GetReviewableReviews;
use App\Actions\Reviews\GetReviews;
use App\Actions\Search\GetIrisSearchFeaturedItems;
use App\Actions\Search\RecordWebsiteSearchClick;
use App\Actions\Search\SearchIrisCatalogue;
use App\Http\Middleware\LogCompanyDetailsVisit;
use Illuminate\Support\Facades\Route;

Route::prefix('json')->name('json.')->group(function () {
    Route::get('reviews', GetReviews::class)->name('reviews.index');
    Route::get('shop/{shop:id}/reviews', [GetReviewableReviews::class, 'inShop'])->name('reviews.shop.show');
    Route::get('product/{product:id}/reviews', [GetReviewableReviews::class, 'inProduct'])->name('reviews.product.show')->withoutScopedBindings();
    Route::get('product-category/{productCategory:id}/reviews', [GetReviewableReviews::class, 'inProductCategory'])->name('reviews.product_category.show');

    Route::middleware(['iris-relax-auth:retina', 'throttle:iris-search'])->group(function () {
        Route::get('search/catalogue', SearchIrisCatalogue::class)->name('search.catalogue');
        Route::post('search/click', RecordWebsiteSearchClick::class)->name('search.click');
        Route::get('search/featured-items', GetIrisSearchFeaturedItems::class)->name('search.featured_items');
    });
});

Route::middleware([LogCompanyDetailsVisit::class, 'signed:relative', 'throttle:30,1'])->group(function () {
    Route::get('company-details/{customer:id}', ShowRetinaCompanyDetails::class)->name('company_details.show')->whereNumber('customer');
    Route::post('company-details/{customer:id}', UpdateRetinaCompanyDetails::class)->name('company_details.update')->whereNumber('customer')->middleware('throttle:6,1,company-details-save|');
    Route::get('company-details/{customer:id}/log-in', [ShowRetinaCompanyDetails::class, 'logIn'])->name('company_details.log_in')->whereNumber('customer');
});

Route::middleware('guest:retina')->group(function () {

    Route::post('login', RetinaLogin::class)->name('login.store');
    Route::post('login-google', GoogleLoginRetina::class)->name('login_google');


    Route::post('register-from-google', RegisterRetinaFromGoogle::class)->name('register_from_google.store')->middleware('throttle:retina-register');
    Route::post('register-from-standalone', RegisterRetinaFromStandalone::class)->name('register_from_standalone.store')->middleware('throttle:retina-register');

    Route::post('reset-password-send', SendRetinaResetPasswordEmail::class)->name('reset-password.send')->middleware('throttle:retina-reset-password');
    Route::patch('reset-password', UpdateRetinaWebUserPassword::class)->name('reset-password.update');


    Route::get('auth-shopify', AuthenticateRetinaShopifyUser::class)->name('auth.shopify');

    Route::get('login', ShowRetinaLogin::class)->name('login.show');


    Route::get('register', ShowRetinaRegisterChooseMethod::class)->name('register');
    Route::get('registration-form', ShowStandAloneRegistration::class)->name('register_standalone');

    Route::get('register-from-google', ShowRetinaRegisterWithGoogle::class)->name('register_from_google');

    Route::get('rp', ShowRetinaResetWebUserPassword::class)->name('reset-password.show');
    Route::get('reset-password-send', ShowForgotPasswordForm::class)->name('reset-password.edit');
    Route::get('reset-password-error', ShowRetinaResetWebUserPasswordError::class)->name('reset-password.error');
});

Route::middleware('retina-auth:retina')->group(function () {
    Route::post('logout', RetinaLogout::class)->name('logout');
    Route::get('prepare-account', ShowRetinaPrepareAccount::class)->name('prepare-account.show');

    Route::get('finish-pre-register', ShowFinishPreRetinaRegister::class)->name('finish_pre_register');
});
