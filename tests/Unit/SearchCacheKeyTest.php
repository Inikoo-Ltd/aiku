<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 02 Aug 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

use App\Actions\Dispatching\DeliveryNote\Search\GetDeliveryNoteSearchSchema;
use App\Actions\Search\Search;
use App\Actions\Search\SearchCatalogue;
use App\Models\Dispatching\DeliveryNote;

test('short queries cache without choking on nested options', function () {
    SearchCatalogue::shouldRun()->andReturn(['results' => []]);

    $results = Search::make()->handle('catalogue', 'e', [
        'shop_id'       => 1,
        'is_in_website' => true,
        'boosts'        => [11, 22, 33],
        'language'      => 'en',
    ]);

    expect($results)->toBe(['results' => []]);
});

test('goods out search reads delivery note emails and phones', function () {
    $queryBy = explode(',', GetDeliveryNoteSearchSchema::run()['search-parameters']['query_by']);

    expect($queryBy)->toContain('email', 'phone', 'tracking');
});

test('a tracking number added after the label refreshes the delivery note search index', function () {
    $deliveryNote = new DeliveryNote();
    $deliveryNote->setRawAttributes(['id' => 1, 'tracking_number' => null], true);
    $deliveryNote->tracking_number = '3836853597';
    $deliveryNote->syncChanges();

    expect($deliveryNote->searchIndexShouldBeUpdated())->toBeTrue();
});
