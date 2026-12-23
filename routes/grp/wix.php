<?php

/*
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\Catalogue\Shop\External\Wix\AuthenticateWixExternalShop;
use App\Actions\Dropshipping\Wix\User\AuthenticateWixAccount;
use Illuminate\Support\Facades\Route;

/*
 * The post-installation callback of the Wix external install flow. It sits on the single fixed
 * aiku domain because the URL is handed to Wix per install, while retina is served per website
 * domain. The paths stay fixed because Wix refuses a post-installation URL it has not registered
 * (PRE-204); who started the install travels in the signed state query parameter.
 */

Route::get('link', AuthenticateWixAccount::class)->name('link');
Route::get('link-external-shop', AuthenticateWixExternalShop::class)->name('link_external_shop');
