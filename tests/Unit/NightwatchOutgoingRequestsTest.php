<?php

use App\Providers\AppServiceProvider;

test('nightwatch records typesense on the private network but still skips other internal traffic and fio', function () {
    expect(AppServiceProvider::nightwatchSkipsOutgoingUrl('http://10.0.0.3:8108/multi_search'))->toBeFalse()
        ->and(AppServiceProvider::nightwatchSkipsOutgoingUrl('http://localhost:8108/multi_search'))->toBeFalse()
        ->and(AppServiceProvider::nightwatchSkipsOutgoingUrl('http://10.0.0.100:11435/api/generate'))->toBeTrue()
        ->and(AppServiceProvider::nightwatchSkipsOutgoingUrl('http://10.0.0.3:13714/render'))->toBeTrue()
        ->and(AppServiceProvider::nightwatchSkipsOutgoingUrl('https://fioapi.fio.cz/v1/rest/periods/***/2026-12-01/2026-12-19/transactions.json'))->toBeTrue()
        ->and(AppServiceProvider::nightwatchSkipsOutgoingUrl('https://api.ebay.com/sell/fulfillment/v1/order'))->toBeFalse();
});
