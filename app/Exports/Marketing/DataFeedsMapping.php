<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 31 Jul 2025 11:42:49 Central European Summer Time, Trnava, Slovakia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Exports\Marketing;

use App\Actions\Catalogue\Product\GetProductsSafetyData;
use App\Helpers\NaturalLanguage;
use Generator;
use Illuminate\Support\Arr;
use Illuminate\Support\LazyCollection;
use Illuminate\Support\Str;

trait DataFeedsMapping
{
    /**
     * The product columns map() reads; the feed queries select only these
     */
    public const array DATA_FEED_PRODUCT_COLUMNS = [
        'products.id',
        'products.state',
        'products.code',
        'products.barcode',
        'products.cpnp_number',
        'products.price',
        'products.units',
        'products.unit',
        'products.name',
        'products.rrp',
        'products.marketing_weight',
        'products.gross_weight',
        'products.marketing_dimensions',
        'products.marketing_ingredients',
        'products.description_title',
        'products.description',
        'products.description_extra',
        'products.country_of_origin',
        'products.tariff_code',
        'products.duty_rate',
        'products.hts_us',
        'products.web_images',
        'products.updated_at',
        'products.available_quantity_updated_at',
        'products.price_updated_at',
        'products.images_updated_at',
        'products.available_quantity',
        'products.is_for_sale',
        'products.is_bundle',
    ];

    /**
     * Pages by id instead of the offset paging FromQuery uses, which rescans every earlier page
     */
    public function generator(): Generator
    {
        yield from $this->withSafetyData($this->query()->lazyById(1000, 'products.id', 'id'));
    }

    /**
     * Reads the safety data of a whole page of rows at once, and leaves it on each row for map()
     */
    protected function withSafetyData(LazyCollection $rows): Generator
    {
        foreach ($rows->chunk(1000) as $page) {
            $safetyData = GetProductsSafetyData::run($page->pluck('id')->filter()->all());

            foreach ($page as $row) {
                $row->safety_data = $safetyData[$row->id] ?? [];

                yield $row;
            }
        }
    }

    /**
     * @return array<string, string>
     */
    protected function safetyDataValues(object $row): array
    {
        $values = [];
        foreach (array_keys(GetProductsSafetyData::HEADINGS) as $key) {
            $values[$key] = implode(', ', Arr::wrap($row->safety_data[$key] ?? null));
        }

        return $values;
    }

    public function feedImageUrl(?string $url): ?string
    {
        return $url;
    }

    public function map($row): array
    {
        $dimensions      = NaturalLanguage::make()->dimensions($row->marketing_dimensions);
        $htmlDescription = trim($row->description_title.' '.$row->description.' '.$row->description_extra);
        $description     = strip_tags($htmlDescription);

        $images = '';

        if ($row->web_images && $rawImages = json_decode($row->web_images, true)) {
            foreach (Arr::get($rawImages, 'all', []) as $image) {
                $images .= $this->feedImageUrl(Arr::get($image, 'original.original'));
                // Add comma if there's multiple image
                if ($image !== end($rawImages['all'])) {
                    $images .= ', ';
                }
            }
        }
        $images = preg_replace('/ $/', '', $images);


        $status       = $row->state;
        $statusString = (string)$status;
        $status       = Str::studly($statusString);

        $availableQuantity = ($row->is_for_sale || $row->is_bundle) ? $row->available_quantity : 0;
        if ($availableQuantity < 0) {
            $availableQuantity = 0;
        }

        if ($row->state == 'discontinued') {
            $availabilityStatus = 'Discontinued';
        } elseif ($row->state == 'discontinuing') {
            $availabilityStatus = 'Discontinuing';
        } else {
            $availabilityStatus = 'Normal';
            if ($availableQuantity == 0) {
                $availabilityStatus = 'OutofStock';
            } elseif ($availableQuantity < 5) {
                $availabilityStatus = 'VeryLow';
            } elseif ($availableQuantity < 20) {
                $availabilityStatus = 'Low';
            }
        }


        return [
            $status,
            $row->code,
            $row->department_code ?? '',
            $row->department_name ?? '',
            $row->subdepartment_code ?? '',
            $row->subdepartment_name ?? '',
            $row->family_code ?? '',
            $row->family_name ?? '',
            $row->barcode,
            $row->cpnp_number ?? '',
            round($row->price, 2),
            round($row->units, 3),
            $row->unit,
            $row->units > 0 ? ($row->price / $row->units) : 0,
            $row->name,
            $row->units > 0 ? ($row->rrp / $row->units) : 0,
            $row->marketing_weight / 1000,
            $row->gross_weight / 1000,
            $dimensions,
            $row->marketing_ingredients ?? '',
            $htmlDescription,
            $description,
            $row->country_of_origin ?? '',
            $row->tariff_code ?? '',
            $row->duty_rate ?? '',
            $row->hts_us ?? '',
            $availabilityStatus,
            $images,
            $row->updated_at,
            $row->available_quantity_updated_at ?? '',
            $row->price_updated_at ?? '',
            $row->images_updated_at ?? '',
            $availableQuantity,
            ($row->is_for_sale || $row->is_bundle) ? 'Yes' : 'No',
            ...array_values($this->safetyDataValues($row)),
        ];
    }


    public function headings(): array
    {
        return [
            'Status',
            'Product code',
            'Department code',
            'Department',
            'Subdepartment code',
            'Subdepartment',
            'Family code',
            'Family',
            'Barcode',
            'CPNP number',
            'Price',
            'Units per outer',
            'Unit label',
            'Unit price',
            'Unit Name',
            'Unit RRP',
            'Unit net weight',
            'Package weight (shipping)',
            'Unit dimensions',
            'Materials/Ingredients',
            'Webpage description (html)',
            'Webpage description (plain text)',
            'Country of origin',
            'Tariff code',
            'Duty rate',
            'HTS US',
            'Stock',
            'Images',
            'Data updated',
            'Stock updated',
            'Price updated',
            'Images updated',
            'Available Quantity',
            'For sale',
            ...array_values(GetProductsSafetyData::HEADINGS),
        ];
    }


}
