<?php

/*
 * Author: Artha <artha@aw-advantage.com>
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

/** @noinspection PhpUnhandledExceptionInspection */

use App\Actions\Catalogue\Shop\UpdateShop;
use App\Actions\Retina\Dropshipping\Portfolio\ZentradaWebApi;
use App\Models\Catalogue\Product;
use App\Models\Catalogue\Shop;
use Illuminate\Support\Str;

beforeAll(function () {
    loadDB();
});

beforeEach(function () {
    [$this->organisation, , $this->shop] = createShop();
    $this->website = createWebsite($this->shop);
    [, $this->product] = createProduct($this->shop);
});

function zentradaFeedProduct(Product $template, array $attributes): Product
{
    $code    = 'ZEN-'.Str::upper(Str::random(8));
    $product = $template->replicate(['slug']);
    $product->forceFill(array_merge([
        'code'                      => $code,
        'slug'                      => Str::lower($code),
        'is_for_sale'               => true,
        'exclusive_for_customer_id' => null,
        'available_quantity'        => 10,
        'barcode'                   => null,
        'web_images'                => ['all' => [['gallery' => ['original_2x' => 'https://media.test/'.$code.'.jpg']]]],
    ], $attributes))->saveQuietly();

    return $product;
}

/**
 * @return array<string, array<string, string>>
 */
function readZentradaFeed(Shop $shop): array
{
    ob_start();
    ZentradaWebApi::make()->handle($shop->fresh())->sendContent();
    $lines = array_values(array_filter(explode("\n", ob_get_clean())));

    $header = str_getcsv(array_shift($lines), ';', '"', '');
    $rows   = [];
    foreach ($lines as $line) {
        $row                     = array_combine($header, str_getcsv($line, ';', '"', ''));
        $rows[$row['item_number']] = $row;
    }

    return ['header' => $header, 'rows' => $rows];
}

test('zentrada feed sells a set as one item at the shop price, with the weight of the whole set and no expiry date', function () {
    $set = zentradaFeedProduct($this->product, [
        'name'                 => 'Jasmine Fragrance Oil 10ml',
        'description'          => '<p>Long lasting</p>',
        'price'                => 8.36,
        'units'                => 10,
        'rrp'                  => 25,
        'available_quantity'   => 18,
        'marketing_weight'     => 40,
        'gross_weight'         => 400,
        'barcode'              => null,
        'marketing_dimensions' => ['l' => 0.06, 'w' => 0.024, 'h' => 0.02, 'type' => 'rectangle', 'units' => 'cm'],
    ]);
    $single = zentradaFeedProduct($this->product, ['name' => 'Set of 3 Candles', 'price' => 29.58, 'units' => 1, 'marketing_dimensions' => ['l' => 0.06, 'w' => 0.024, 'h' => 0.02, 'type' => 'rectangle', 'units' => 'cm']]);

    $feed = readZentradaFeed($this->shop);
    $row  = $feed['rows'][$set->code];

    expect($feed['header'])->toHaveCount(80)
        ->and($feed['header'])->not->toContain('activ_until')
        ->and($row['product_description'])->toBe('Set of 10 Jasmine Fragrance Oil 10ml')
        ->and($row['short_product_description'])->toBe('Long lasting')
        ->and($row['quantity_of_units_per_package'])->toBe('1')
        ->and($row['minimum_order_quantity_in_packing_units'])->toBe('1')
        ->and($row['net_price_per_unit'])->toBe('8.36')
        ->and($row['recommended_retail_price'])->toBe('25.00')
        ->and($row['available_quantity_in_packing_units'])->toBe('18')
        ->and($row['weight'])->toBe('0.4')
        ->and($row['weightNetPcP'])->toBe('0.4')
        ->and($row['weightGrossPcP'])->toBe('0.4')
        ->and($row['ean_code'])->toBe((string) $set->tradeUnits->first()?->barcode)
        ->and($row['ean_ve'])->toBe('')
        ->and($row['lengthPc'])->toBe('')
        ->and($row['promotion_discount'])->toBe('0')
        ->and($feed['rows'][$single->code]['product_description'])->toBe('Set of 3 Candles')
        ->and($feed['rows'][$single->code]['net_price_per_unit'])->toBe('29.58')
        ->and($feed['rows'][$single->code]['lengthPc'])->toBe('6');
});

test('zentrada feed leaves out products without stock or images, exclusive to a customer or with an EXP code', function () {
    $inStock    = zentradaFeedProduct($this->product, ['price' => 10, 'units' => 1]);
    $noStock    = zentradaFeedProduct($this->product, ['price' => 10, 'units' => 1, 'available_quantity' => 0]);
    $unknown    = zentradaFeedProduct($this->product, ['price' => 10, 'units' => 1, 'available_quantity' => null]);
    $exclusive  = zentradaFeedProduct($this->product, ['price' => 10, 'units' => 1, 'exclusive_for_customer_id' => createCustomer($this->shop)->id]);
    $notForSale = zentradaFeedProduct($this->product, ['price' => 10, 'units' => 1, 'is_for_sale' => false]);
    $noImages   = zentradaFeedProduct($this->product, ['price' => 10, 'units' => 1, 'web_images' => []]);
    $expCode    = zentradaFeedProduct($this->product, ['price' => 10, 'units' => 1, 'code' => 'ZEN-'.Str::upper(Str::random(6)).'-01exp']);

    $rows = readZentradaFeed($this->shop)['rows'];

    expect($rows)->toHaveKey($inStock->code)
        ->and($rows)->not->toHaveKey($noStock->code)
        ->and($rows)->not->toHaveKey($unknown->code)
        ->and($rows)->not->toHaveKey($exclusive->code)
        ->and($rows)->not->toHaveKey($notForSale->code)
        ->and($rows)->not->toHaveKey($noImages->code)
        ->and($rows)->not->toHaveKey($expCode->code)
        ->and($rows[$inStock->code]['image'])->toBe('https://media.test/'.$inStock->code.'.jpg');
});

test('zentrada feed takes the promotion and volume prices from the shop settings', function () {
    $pack = zentradaFeedProduct($this->product, ['price' => 5.35, 'units' => 6]);

    UpdateShop::make()->action($this->shop, [
        'zentrada_promotion_discount' => 5,
        'zentrada_tier_1_quantity'    => 10,
        'zentrada_tier_1_discount'    => 15,
        'zentrada_tier_2_quantity'    => 3,
        'zentrada_tier_2_discount'    => 10,
        'zentrada_tier_3_quantity'    => 20,
        'zentrada_tier_3_discount'    => null,
    ]);

    expect($this->shop->fresh()->settings['zentrada'])->toMatchArray([
        'promotion_discount' => 5.0,
        'tier_1_quantity'    => 10,
        'tier_2_discount'    => 10.0,
        'tier_3_discount'    => null,
    ]);

    $row = readZentradaFeed($this->shop)['rows'][$pack->code];

    expect($row['promotion_discount'])->toBe('5')
        ->and($row['volumedbasedpricing_quantity1'])->toBe('3')
        ->and($row['volumebasedpricing_price1'])->toBe('4.82')
        ->and($row['volumedbasedpricing_quantity2'])->toBe('10')
        ->and($row['volumebasedpricing_price2'])->toBe('4.55')
        ->and($row['volumedbasedpricing_quantity3'])->toBe('')
        ->and($row['volumebasedpricing_price3'])->toBe('');

    UpdateShop::make()->action($this->shop, ['zentrada_promotion_discount' => null]);

    expect(readZentradaFeed($this->shop)['rows'][$pack->code]['promotion_discount'])->toBe('0');
});

test('zentrada feed keeps names and descriptions within what zentrada accepts', function () {
    $product = zentradaFeedProduct($this->product, [
        'price'       => 5.96,
        'units'       => 1,
        'name'        => 'Display Set of 70 Incense Smudge Bricks and Burner - 7 Earthy Himalaya Incense',
        'description' => '<p class="x">Call +44 1234 567890 or mail sales@awgifts.eu, see https://www.awgifts.eu/x <b>Handmade</b> &amp; boxed</p><ul><li>70 bricks</li></ul>',
    ]);

    $row = readZentradaFeed($this->shop)['rows'][$product->code];

    expect($row['product_description'])->toBe('Display Set of 70 Incense Smudge Bricks and Burner')
        ->and(mb_strlen($row['short_product_description']))->toBeLessThanOrEqual(1000)
        ->and($row['short_product_description'])->toStartWith('Call')
        ->and($row['short_product_description'])->toContain('<strong>Handmade</strong> & boxed<br>70 bricks')
        ->and($row['short_product_description'])->not->toContain('567890')
        ->and($row['short_product_description'])->not->toContain('@')
        ->and($row['short_product_description'])->not->toContain('awgifts')
        ->and($row['short_product_description'])->not->toContain('<p')
        ->and(ZentradaWebApi::make()->restrictedHtml('<b>'.str_repeat('a', 1200).'</b>', 1000))->toHaveLength(1000)->toEndWith('</strong>');
});

test('zentrada feed links the public product documents', function () {
    $product = zentradaFeedProduct($this->product, ['price' => 10, 'units' => 1]);

    $declaration = createAttachedMedia('Product', $product->id, 'doc');
    $howToUse    = createAttachedMedia('Product', $product->id, 'how_to_use');
    createAttachedMedia('Product', $product->id, 'doc_private');

    $row = readZentradaFeed($this->shop)['rows'][$product->code];

    expect($row['certificate_CE'])->toBe('https://'.$this->website->domain.'/attachment/'.$declaration->ulid.'/download')
        ->and($row['instructionsDocument1'])->toBe('https://'.$this->website->domain.'/attachment/'.$howToUse->ulid.'/download')
        ->and($row['certificate_additional'])->toBe('');
});

test('zentrada feed always sends GPSRIsRequired as 1 or 2', function () {
    $withWarnings = zentradaFeedProduct($this->product, ['price' => 10, 'units' => 1, 'gpsr_warnings' => '<p>Keep away from children</p>', 'gpsr_manual' => null]);
    $withManual   = zentradaFeedProduct($this->product, ['price' => 10, 'units' => 1, 'gpsr_warnings' => null, 'gpsr_manual' => 'Light the wick']);
    $withNeither  = zentradaFeedProduct($this->product, ['price' => 10, 'units' => 1, 'gpsr_warnings' => null, 'gpsr_manual' => '']);

    $rows = readZentradaFeed($this->shop)['rows'];

    expect($rows[$withWarnings->code]['GPSRIsRequired'])->toBe('1')
        ->and($rows[$withManual->code]['GPSRIsRequired'])->toBe('1')
        ->and($rows[$withNeither->code]['GPSRIsRequired'])->toBe('2')
        ->and(collect($rows)->pluck('GPSRIsRequired')->unique()->diff(['1', '2']))->toBeEmpty();
});
