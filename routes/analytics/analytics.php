<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sat, 30 May 2026 17:14:04 Indochina Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\Web\Website\Analytics\RecordCookieConsentStat;
use App\Actions\Web\Website\Analytics\RecordWebsiteHit;
use App\Actions\Web\WebVital\StoreWebVitalSample;
use App\Actions\Web\WebpageAbTest\RecordWebpageAbTestClicks;
use Illuminate\Support\Facades\Route;
use Laravel\Nightwatch\Http\Middleware\Sample;

Route::post('analytics/hit', RecordWebsiteHit::class)->name('hit')->middleware(
    [
        'iris-relax-auth:retina',
        Sample::always()
    ]
);

Route::post('analytics/web-vitals', StoreWebVitalSample::class)->name('web_vitals')->middleware('throttle:web-vitals');

Route::post('analytics/cookie-consent', RecordCookieConsentStat::class)->name('cookie_consent')->middleware('throttle:cookie-consent');

Route::post('analytics/ab-clicks', RecordWebpageAbTestClicks::class)->name('ab_clicks')->middleware('throttle:web-vitals');
