<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 26 Oct 2026 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\GoodsIn\StockDelivery;

use App\Enums\EnumHelperTrait;
use App\Models\SysAdmin\Organisation;
use Illuminate\Support\Arr;

/**
 * How a stock delivery travels, kept in stock_deliveries.data.delivery_type. Only a full container has a container
 * size; LCL shares one, so it still sails with a bill of lading.
 */
enum StockDeliveryTypeEnum: string
{
    use EnumHelperTrait;

    case CONTAINER = 'container';
    case LCL = 'lcl';
    case AIR = 'air';
    case PARCEL = 'parcel';
    case SEA = 'sea';
    case TO_AGENT = 'to_agent';

    public static function labels(): array
    {
        return [
            'container' => __('Full container'),
            'lcl'       => __('LCL (shared container)'),
            'air'       => __('Air freight'),
            'parcel'    => __('Parcel'),
            'sea'       => __('Sea freight'),
            'to_agent'  => __('Delivery to agent'),
        ];
    }

    /**
     * How a stock delivery travels: a supplier or an agent may also say how it usually ships in looser terms (sea
     * freight, delivered to the agent), but a delivery is always one of these.
     *
     * @return array<int, self>
     */
    public static function stockDeliveryCases(): array
    {
        return [self::CONTAINER, self::LCL, self::AIR, self::PARCEL];
    }

    /**
     * @return array<int, array{label: string, value: string}>
     */
    public static function selectOptions(): array
    {
        return collect(self::stockDeliveryCases())->map(fn (self $type) => ['label' => self::labels()[$type->value], 'value' => $type->value])->all();
    }

    /**
     * The Shipping by of a supplier or an agent.
     *
     * @return array<int, array{label: string, value: string}>
     */
    public static function supplierSelectOptions(): array
    {
        return collect(self::labels())->map(fn (string $label, string $value) => ['label' => $label, 'value' => $value])->values()->all();
    }

    /**
     * How an agent usually ships, set on its procurement settings: the type a new shipment starts with and the icon
     * its shipments on the way show.
     */
    public static function usualFor(Organisation $agentOrganisation): self
    {
        $type = self::tryFrom((string) Arr::get($agentOrganisation->settings, 'procurement.default_delivery_type'));

        return in_array($type, self::stockDeliveryCases(), true) ? $type : self::CONTAINER;
    }

    public function icon(): string
    {
        return match ($this) {
            self::CONTAINER, self::LCL, self::SEA => 'fal fa-ship',
            self::AIR                             => 'fal fa-plane',
            self::PARCEL                          => 'fal fa-shipping-fast',
            self::TO_AGENT                        => 'fal fa-warehouse',
        };
    }

    public function sailsWithBillOfLading(): bool
    {
        return in_array($this, [self::CONTAINER, self::LCL, self::SEA]);
    }

    /**
     * @return array<int, string>
     */
    public static function valuesSailingWithBillOfLading(): array
    {
        return collect(self::cases())->filter(fn (self $type) => $type->sailsWithBillOfLading())->map(fn (self $type) => $type->value)->values()->all();
    }

    public static function labelFor(?string $value): ?string
    {
        return $value === null ? null : (self::labels()[$value] ?? $value);
    }
}
