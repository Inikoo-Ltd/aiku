<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Enums\Dispatching\PrintStationJob;

use App\Enums\EnumHelperTrait;

enum PrintStationJobKindEnum: string
{
    use EnumHelperTrait;

    case SHIPMENT_LABEL = 'shipment_label';
    case LEAFLET = 'leaflet';
    case PALLET_RETURN_PAPERS = 'pallet_return_papers';
    case TEST_LABEL = 'test_label';

    public function label(): string
    {
        return match ($this) {
            self::SHIPMENT_LABEL       => __('Shipment label'),
            self::LEAFLET              => __('Leaflet, A6'),
            self::PALLET_RETURN_PAPERS => __('Pallet return papers'),
            self::TEST_LABEL           => __('Test label'),
        };
    }
}
