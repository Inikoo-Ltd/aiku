<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Created: Thu, 06 Aug 2026, Bali, Indonesia
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Actions\SupplyChain\Supplier;

use App\Actions\Traits\WithPullIntoJsonColumn;
use App\Enums\GoodsIn\StockDelivery\StockDeliveryTypeEnum;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

trait WithSupplierJsonColumns
{
    use WithPullIntoJsonColumn;

    private const DATA_FIELDS = [
        'delivery_type',
        'incoterm',
        'port_of_export',
        'port_of_import',
        'production_waiting_time',
        'delivery_time',
        'extra_emails',
    ];

    private const BILL_OF_LADING_FIELDS = [
        'incoterm',
        'port_of_export',
        'port_of_import',
    ];

    private const SETTINGS_FIELDS = [
        'default_product_allow_on_demand',
        'default_product_country_origin',
        'payment_terms',
        'default_deposit_percentage',
        'minimum_order',
        'cooling_period',
        'po_by_email',
        'po_email',
        'pre_order_lead_time',
        'pre_order_lead_time_unit',
        'pre_order_order_by_date',
        'terms_note',
    ];

    /**
     * @param array<string, mixed> $modelData
     *
     * @return array<string, mixed>
     */
    protected function pullSupplierJsonColumns(array $modelData, bool $clearsEmpty = false): array
    {
        $modelData = $this->pullIntoJsonColumn($modelData, 'data', self::DATA_FIELDS, $clearsEmpty);

        return $this->pullIntoJsonColumn($modelData, 'settings', self::SETTINGS_FIELDS, $clearsEmpty);
    }

    /**
     * @param array<string, mixed> $modelData
     */
    protected function isLeavingBillOfLadingDelivery(array $modelData): bool
    {
        return Arr::exists($modelData, 'delivery_type')
            && !StockDeliveryTypeEnum::tryFrom((string) Arr::get($modelData, 'delivery_type'))?->sailsWithBillOfLading();
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    protected function supplierJsonFieldRules(): array
    {
        return [
            'delivery_type'                   => ['sometimes', 'nullable', Rule::enum(StockDeliveryTypeEnum::class)],
            'incoterm'                        => ['sometimes', 'nullable', 'string', 'max:8'],
            'port_of_export'                  => ['sometimes', 'nullable', 'string', 'max:255'],
            'port_of_import'                  => ['sometimes', 'nullable', 'string', 'max:255'],
            'production_waiting_time'         => ['sometimes', 'nullable', 'integer', 'min:0'],
            'delivery_time'                   => ['sometimes', 'nullable', 'integer', 'min:0'],
            'extra_emails'                    => ['sometimes', 'nullable', 'array', 'max:20'],
            'extra_emails.*'                  => ['email:rfc', 'max:255'],

            'default_product_allow_on_demand' => ['sometimes', 'boolean'],
            'default_product_country_origin'  => ['sometimes', 'nullable', 'exists:countries,id'],
            'payment_terms'                   => ['sometimes', 'nullable', 'string', 'max:255'],
            'default_deposit_percentage'      => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:100'],
            'minimum_order'                   => ['sometimes', 'nullable', 'numeric', 'min:0'],
            'cooling_period'                  => ['sometimes', 'nullable', 'integer', 'min:0'],
            'po_by_email'                     => ['sometimes', 'boolean'],
            'po_email'                        => ['sometimes', 'nullable', 'email', 'max:255'],
            'pre_order_lead_time'             => ['sometimes', 'nullable', 'integer', 'min:1', 'max:1000'],
            'pre_order_lead_time_unit'        => ['sometimes', 'nullable', 'string', 'in:days,weeks'],
            'pre_order_order_by_date'         => ['sometimes', 'nullable', 'date'],
            'terms_note'                      => ['sometimes', 'nullable', 'string', 'max:2000'],
        ];
    }
}
