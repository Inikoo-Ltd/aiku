<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 14 Feb 2025 12:51:18 Central Indonesia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2025, Raul A Perusquia Flores
 */

namespace App\Actions\Accounting\Invoice;

use App\Actions\CRM\Customer\Hydrators\CustomerHydrateInvoices;
use App\Actions\Helpers\CurrencyExchange\GetCurrencyExchange;
use App\Actions\Helpers\SerialReference\GetSerialReference;
use App\Actions\OrgAction;
use App\Actions\Traits\Rules\WithNoStrictRules;
use App\Actions\Traits\WithFixedAddressActions;
use App\Actions\Traits\WithOrderExchanges;
use App\Enums\Accounting\Invoice\InvoiceTypeEnum;
use App\Enums\Helpers\SerialReference\SerialReferenceModelEnum;
use App\Models\Accounting\Invoice;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Str;

class StoreRefund extends OrgAction
{
    use WithFixedAddressActions;
    use WithOrderExchanges;
    use WithNoStrictRules;

    /**
     * @throws \Throwable
     */
    public function handle(Invoice $invoice, array $modelData): Invoice
    {


        if (Arr::get($invoice->shop->settings, 'invoicing.stand_alone_refund_numbers')) {
            $reference = GetSerialReference::run(
                container: $this->shop,
                modelType: SerialReferenceModelEnum::REFUND
            );
        } else {
            $count     = $invoice->refunds->count() + 1;
            $reference = $invoice->reference.'-refund-'.$count;
        }


        data_set($modelData, 'reference', $reference);
        data_set($modelData, 'type', InvoiceTypeEnum::REFUND);
        data_set($modelData, 'total_amount', 0);
        data_set($modelData, 'gross_amount', 0);
        data_set($modelData, 'goods_amount', 0);
        data_set($modelData, 'net_amount', 0);
        data_set($modelData, 'grp_net_amount', 0);
        data_set($modelData, 'org_net_amount', 0);
        data_set($modelData, 'tax_amount', 0);
        data_set($modelData, 'in_process', true);
        data_set($modelData, 'original_invoice_id', $invoice->id);
        data_set($modelData, 'customer_id', $invoice->customer_id);
        data_set($modelData, 'currency_id', $invoice->currency_id);
        data_set($modelData, 'tax_category_id', $invoice->tax_category_id);
        data_set($modelData, 'tax_number', $invoice->tax_number);
        data_set($modelData, 'tax_number_status', $invoice->getRawOriginal('tax_number_status'));
        data_set($modelData, 'tax_number_valid', $invoice->tax_number_valid);
        data_set($modelData, 'identity_document_type', $invoice->identity_document_type);
        data_set($modelData, 'identity_document_number', $invoice->identity_document_number);
        data_set($modelData, 'identity_document_number_alt', $invoice->identity_document_number_alt);
        data_set($modelData, 'fiscal_name', $invoice->fiscal_name);

        if ($language = Arr::get($invoice->data ?? [], 'language')) {
            data_set($modelData, 'data.language', $language);
        }

        data_set($modelData, 'uuid', Str::uuid());
        data_set($modelData, 'invoice_category_id', $invoice->invoice_category_id);
        data_set($modelData, 'platform_id', $invoice->platform_id);
        data_set($modelData, 'customer_sales_channel_id', $invoice->customer_sales_channel_id);
        data_set($modelData, 'master_shop_id', $invoice->master_shop_id);
        data_set($modelData, 'address_id', $invoice->address_id);
        data_set($modelData, 'billing_country_id', $invoice->billing_country_id);
        data_set($modelData, 'delivery_address_id', $invoice->delivery_address_id);
        data_set($modelData, 'delivery_country_id', $invoice->delivery_country_id);
        data_set($modelData, 'tax_liability_at', $invoice->tax_liability_at);
        data_set($modelData, 'order_id', $invoice->order_id);



        $date = now();
        data_set($modelData, 'date', $date, overwrite: false);

        $orgExchange = GetCurrencyExchange::run($invoice->shop->currency, $invoice->organisation->currency);
        $grpExchange = GetCurrencyExchange::run($invoice->shop->currency, $invoice->group->currency);

        data_set($modelData, 'org_exchange', $orgExchange);
        data_set($modelData, 'grp_exchange', $grpExchange);


        data_set($modelData, 'group_id', $invoice->group_id);
        data_set($modelData, 'organisation_id', $invoice->organisation_id);
        data_set($modelData, 'shop_id', $invoice->shop_id);
        data_set($modelData, 'effective_total', Arr::get($modelData, 'total_amount', 0));

        return DB::transaction(function () use ($invoice, $modelData) {
            /** @var Invoice $refund */
            $refund = $invoice->refunds()->create($modelData);
            $refund->stats()->create();

            if ($refund->customer_id) {
                CustomerHydrateInvoices::dispatch($refund->customer_id)->delay($this->hydratorsDelay);
            }

            return $refund;
        });
    }

    public function rules(): array
    {
        return [
            'is_tax_only'   => ['sometimes', 'boolean']
        ];
    }

    /**
     * @throws \Throwable
     */
    public function action(Invoice $invoice, array $modelData): Invoice
    {
        $this->initialisationFromShop($invoice->shop, $modelData);

        return $this->handle($invoice, $this->validatedData);
    }
}
