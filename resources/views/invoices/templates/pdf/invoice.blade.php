<html>
<head>
    <title>{{ $invoice->slug }}</title>
    <style>
        @page {
            size: 8.27in 11.69in; /* <length>{1,2} | auto | portrait | landscape */
            /* 'em' 'ex' and % are not allowed; length values are width height */
            margin-top: 15%; /* <any of the usual CSS values for margins> */
            /*(% of page-box width for LR, of height for TB) */
            margin-bottom: 13%;
            margin-right: 8%;
            margin-left: 8%;
            margin-header: 1mm; /* <any of the usual CSS values for margins> */
            margin-footer: 5mm; /* <any of the usual CSS values for margins> */
            marks: 'cross'; /*crop | cross | none*/
            header: myHeader;
            footer: myFooter;
            /* background: ...
            background-image: ...
            background-position ...
            background-repeat ...
            background-color ...
            background-gradient: ... */
        }

        body {
            font-family: sans-serif;
            font-size: 10pt;
        }

        p {
            margin: 0;
        }

        h1 {
            font-size: 14pt
        }

        td {
            vertical-align: top;
        }

        .items td {
            border-left: 0.1mm solid #000000;
            border-right: 0.1mm solid #000000;
            border-bottom: 0.1mm solid #cfcfcf;
            padding-bottom: 4px;
            padding-top: 5px;
        }


        .items tbody.out_of_stock td {
            color: #777;
            font-style: italic
        }

        .items tbody.totals td {
            text-align: right;
            border: 0.1mm solid #222;
        }

        .items tr.total_net td {
            border-top: 0.3mm solid #000;
        }

        .items tr.total td {
            border-top: 0.3mm solid #000;
            border-bottom: 0.3mm solid #000;
        }

        .items tr.last td {

            border-bottom: 0.1mm solid #000000;
        }

        table thead td, table tr.title td {
            background-color: #EEEEEE;
            text-align: center;
            border: 0.1mm solid #000000;
        }

        .items td.blank_total {
            background-color: #FFFFFF;
            border: 0 none #000000;
            border-top: 0.1mm solid #000000;
            border-right: 0.1mm solid #000000;
        }


        div.inline {
            float: left;
        }

        .clearBoth {
            clear: both;
        }

        .hide {
            display: none
        }
    </style>
</head>
<body>
@php($order = $invoice->order)
@php($billedOrders = $order ? \App\Models\Ordering\Order::whereIn('id', $invoice->invoiceTransactions()->whereNotNull('order_id')->pluck('order_id')->push($order->id)->unique())->get(['id', 'gross_amount', 'goods_amount']) : collect())
@php($itemsGross = (float) $billedOrders->sum('gross_amount'))
@php($itemsNet = (float) $billedOrders->sum('goods_amount'))
<htmlpageheader name="myHeader">
    <br><br>
    <table width="100%" style="font-size: 9pt;">
        <tr>
            <td style="width:250px;padding-left:10px;">
                {{$shop->organisation->name}}
                <div style="font-size:7pt">
                    {{$shop->name}}
                </div>
                <div style="font-size:7pt">
                    {{$shop->address->address_line_1}}
                </div>
                <div style="font-size:7pt">
                    {{$shop->address->address_line_2}}
                </div>
                <div style="font-size:7pt">
                    {{$shop->address->locality}} {{$shop->address->postal_code}}
                </div>
                @if($shop->website)
                    <div style="font-size:7pt">
                        {{$shop->website->domain}}
                    </div>
                @endif
            </td>

            <td style="text-align: right;">
                {{ $invoiceNumberLabel }}
                <br>
                <b>{{ $invoice->reference }}</b>
            </td>

        </tr>
    </table>
</htmlpageheader>

<sethtmlpageheader name="myHeader" value="on" show-this-page="1" />
<sethtmlpagefooter name="myFooter" value="on" />

<table width="100%" style="margin-top: 40px">
    <tr>
        <td>
            <h1>
                {{ $typeLabel }} {{ $invoice->reference }}
            </h1>
            @if($order)
                <h3>
                    {{ __('Order') }}: #{{ $order->reference }}
                </h3>
            @endif
        </td>
        <td style="text-align: right">
            <div>
                {{ $dateLabel }}: <b>{{ $invoice->date?->copy()->setTimezone($shop->timezone->name)->translatedFormat('j F Y') }}</b>
            </div>
            @if($invoice->is_pastpay && $invoice->date)
                <div style="text-align: right">
                    {{ __('Payment due date') }}: <b>{{ $invoice->date->copy()->addDays((int) data_get($invoice->order?->data, 'pastpay.termDays', 30))->setTimezone($shop->timezone->name)->translatedFormat('j F Y') }}</b>
                </div>
            @endif
            @if($invoice->tax_liability_at && data_get($invoice->organisation->settings, 'invoicing.show_tax_liability_date'))
                <div style="text-align: right">
                    {{ __('Tax liability date') }}: <b>{{ $invoice->tax_liability_at->copy()->setTimezone($shop->timezone->name)->translatedFormat('j F Y') }}</b>
                </div>
            @endif

            @if($invoice->order && $invoice->order->submitted_at )
                <div style="text-align: right">
                    {{ __('Order date') }}: <b>{{ $invoice->order->submitted_at->copy()->setTimezone($shop->timezone->name)->translatedFormat('j F Y') }}</b>
                </div>
            @endif
            @if($invoice->originalInvoice)
                <div style="text-align: right">
                    {{ __('Original invoice number') }}: <b>{{ $invoice->originalInvoice->reference }}</b>
                </div>
            @endif


        </td>
    </tr>
</table>
@if($goesAsEInvoice ?? false)
    <div style="font-family: sans-serif; margin-top: 10px; font-size: 9pt"><b>{{ __('This document was also sent as a Peppol e-invoice. Do not book it twice.') }}</b></div>
@endif
<table width="100%" style="font-family: sans-serif; margin-top: 20px" cellpadding="0">
    <tr>
        <td width="50%" style="vertical-align:bottom;border: 0 solid #888888;">
            <div>
                @if(!$hide_payment_status)
                <div>
                    {{ __('Payment State') }}: <b>{{ $invoice->pay_status->labels()[$invoice->pay_status->value] }}</b>
                </div>
                @endif
                
                <div>
                    {{ __('Customer') }}: <b>{{ $invoice->customer['name'] }}</b>
                    ({{ $invoice->customer['reference'] }})
                </div>

                @if($invoice->customer['contact_name'] && $invoice->customer['contact_name'] !== $invoice->customer['name'])
                    <div>
                        <span class="address_label">{{ __('Contact Name') }}:</span> <span
                                class="address_value">{{ $invoice->customer['contact_name'] }}</span>
                    </div>
                @endif

                    @if($invoice->customer['email'])
                <div>
                    <span class="address_label">{{ __('Email') }}:</span> 
                    <span class="address_value">{{ $invoice->customer['email'] }}</span>
                </div>
                    @endif
                    @if($invoice->customer['phone'])
                <div>

                    <span class="address_label">{{ __('Phone') }}:</span>
                    <span class="address_value">{{ $invoice->customer['phone'] }}</span>
                </div>
                    @endif
                @php($printedTaxNumber = \App\Actions\CRM\Customer\CompanyIdLabels::printedTaxNumber($invoice->billingAddress?->country?->code, $invoice->tax_number, $invoice->tax_number_valid))
                @if($printedTaxNumber)
                    <div>
                        <span class="address_label">{{ $printedTaxNumber['label'] ?? $companyIdLabels['vat'] ?? __('Tax Number') }}:</span>
                        <span class="address_value">{{ $printedTaxNumber['number'] }}</span>
                    </div>
                @endif
                @if($invoice->identity_document_number)
                    <div>
                        <span class="address_label">{{ $companyIdLabels['id'] ?? data_get($shop->settings, 'customer.identity_document_number') ?? __('Identity Document Number') }}:</span>
                        <span class="address_value"> {{$invoice->identity_document_number}} </span>
                    </div>
                @endif
                    @if($invoice->fiscal_name)
                        <div>
                            <span class="address_label">{{ __('Fiscal name') }}:</span>
                            <span class="address_value">{{ $invoice->fiscal_name }}</span>
                        </div>
                    @endif
                @if($invoice->identity_document_number_alt)
                    <div>
                        <span class="address_label">{{ $companyIdLabels['alt'] ?? data_get($shop->settings, 'customer.identity_document_number_alt') ?? __('Identity Document Number Alt.') }}:</span>
                        <span class="address_value"> {{$invoice->identity_document_number_alt}} </span>
                    </div>
                @endif
            </div>
        </td>
        <td width="50%" style="vertical-align:bottom;border: 0 solid #888888;text-align: right">
            @php($isRefund = $invoice->type == \App\Enums\Accounting\Invoice\InvoiceTypeEnum::REFUND)
            @php($incoterms ??= null)
            @php($netWeight ??= null)
            @if(!$isRefund && $deliveryNote && $deliveryNote->getNumberParcels())
                <div style="text-align: right">{{__('Boxes')}}: <b>{{ $deliveryNote->getNumberParcels() }}</b></div>
            @endif
            @if(!$isRefund && $incoterms)
                <div style="text-align: right">{{__('Incoterms')}}: <b>{{ $incoterms }}</b></div>
            @endif
            @if(!$isRefund && ($netWeight || $deliveryNote))
                <div style="text-align: right">
                    @if($netWeight)
                        {{__('Net Weight')}}: <b>{{ $netWeight }}</b>
                    @endif
                    @if($deliveryNote)
                        {{ $netWeight ? __('Gross Weight') : __('Weight') }}: <b>{{ $deliveryNote->getBestWeight() }}</b>
                    @endif
                </div>
            @endif
            @if(!$isRefund && $show_dispatch_totals && $dispatch_total_skos !== null)
                <div style="text-align: right">{{__('Total SKO')}}: <b>{{ number_format($dispatch_total_skos, 0) }}</b></div>
                <div style="text-align: right">{{__('Total Units')}}: <b>{{ number_format($dispatch_total_units, 0) }}</b></div>
            @endif
        </td>

    </tr>
</table>
<table width="100%" style="font-family: sans-serif;" cellpadding="10">
    <tr>
        @php($addressLines = fn ($address) => collect([
            $address->address_line_1,
            $address->address_line_2,
            $address->administrative_area,
            $address->locality,
            $address->postal_code,
            $address->country->name,
        ])->reject(fn ($line) => blank($line) || $line === '0'))
        @if($invoice->billingAddress)
            <td width="45%" style="border: 0.1mm solid #888888;"><span
                        style="font-size: 7pt; color: #555555; font-family: sans-serif;">{{ __('Billing address') }}:</span>
                @foreach($addressLines($invoice->billingAddress) as $line)
                <div>{{ $line }}</div>
                @endforeach
            </td>
            <td width="10%">&nbsp;</td>
        @endif
        @php($isCollection = $isCollection ?? false)
        @if($deliveryAddress || $isCollection)
            <td width="45%" style="border: 0.1mm solid #888888;">
                <span
                        style="font-size: 7pt; color: #555555; font-family: sans-serif;">{{ $isCollection ? __('Collection address') : __('Delivery address') }}:
                </span>
                @if($recipientName && !$isCollection)
                <div>{{ $recipientName }}</div>
                @endif
                @if($deliveryAddress)
                    @foreach($addressLines($deliveryAddress) as $line)
                <div>{{ $line }}</div>
                    @endforeach
                @else
                <div>{{ __('For collection') }}</div>
                @endif
            </td>
        @else
            <td width="45%"></td>
        @endif
    </tr>
</table>
<br>

@php($hidePriceQtyColumns = $isRefund && $transactions->every(fn ($t) => $t->is_refund && !($t->net_amount == 0 && $t->tax_amount != 0) && refundQuantityLabel($t->quantity, soldPackUnits($t->historicAsset?->units, $t->model?->units)) === null))
@php($isTaxOnlyRefund = $isRefund && $invoice->is_tax_only)
@php($showDiscountColumn = !empty($show_discounts) && !$isRefund)
@php($exportByTariffCode = !empty($export_by_tariff_code) && !$isRefund)
@php($totalsFillerColspan = $exportByTariffCode ? 3 : ($hidePriceQtyColumns ? 2 : ($isTaxOnlyRefund ? 3 : 4)))
@php($totalsLabelColspan = $showDiscountColumn || $exportByTariffCode ? 2 : 1)
<table class="items" width="100%" style="font-size: 9pt; border-collapse: collapse;" cellpadding="8">
    @if($exportByTariffCode)
    <thead>
    <tr>
        <td style="width:14%;text-align:left">{{ __('Code') }}</td>
        <td style="width:10%;text-align:left">{{ __('Origin') }}</td>
        <td style="text-align:left">{{ __('Description') }}</td>
        <td style="width:22%;text-align:left">{{ __('Codes') }}</td>
        <td style="width:8%;text-align:right">{{ __('Qty') }}</td>
        <td style="width:12%;text-align:right">{{ __('Amount') }}</td>
    </tr>
    </thead>
    <tbody>
        @foreach($tariffExportRows as $row)
            <tr class="@if($loop->last) last @endif">
                <td style="text-align:left">{{ $row['tariff_code'] }}</td>
                <td style="text-align:left">{{ $row['origin'] }}</td>
                <td style="text-align:left">{{ $row['description'] }}</td>
                <td style="text-align:left">{{ $row['codes'] }}</td>
                <td style="text-align:right">{{ trimDecimalZeros($row['quantity']) }}</td>
                <td style="text-align:right">{{ $invoice->currency->symbol . number_format($row['net_amount'], 2) }}</td>
            </tr>
        @endforeach
    </tbody>
    @else
    <thead>
    <tr>
        <td style="width:14%;text-align:left">{{ __('Code') }}</td>

        <td style="text-align:left" colspan="2">{{ __('Description') }}</td>
        @if($hidePriceQtyColumns)
        @elseif($isTaxOnlyRefund)
            <td style="text-align:left;width:20%">{{ __('Notes') }}</td>
        @elseif($pro_mode)
            <td style="text-align:right;width:18%">{{ __('Unit Price') }}</td>
            <td style="text-align:right">{{ __('Units') }}</td>
        @else
            <td style="text-align:left;width:18%">{{ __('Price') }}</td>
            <td style="text-align:left">{{ __('Qty') }}.</td>
        @endif

        @if($showDiscountColumn)
            <td style="text-align:right;width:11%">{{ __('Discount') }}</td>
        @endif

        <td style="width:14%;text-align:right">{{ __('Amount') }}</td>
    </tr>
    </thead>
    <tbody>

        @if($group_by_tariff_code)
            @php($transactionGroups = $transactions->groupBy(fn($t) => $t->model?->tariff_code ?? __('No Tariff Code')))
        @else
            @php($transactionGroups = collect([$transactions]))
        @endif

        @foreach($transactionGroups as $tariffCode => $groupTransactions)
            @if($group_by_tariff_code)
                <tr>
                    <td colspan="{{ $showDiscountColumn ? 7 : 6 }}" style="background-color:#EEEEEE;font-weight:bold;border:0.1mm solid #000000;">
                        {{ __('Tariff Code') }}: {{ $tariffCode }}
                    </td>
                </tr>
            @endif

            @foreach($groupTransactions as $transaction)
                <tr class="@if($loop->last && $loop->parent->last) last @endif">
                    <td style="text-align:left">{{ $transaction->historicAsset?->code }}</td>

                    <td style="text-align:left" colspan="2">
                        @if($transaction->historicAsset)
                            {{ $transaction->issuedName($invoice) }}
                            @if(isset($transaction->pallet))
                                <br>
                                {{ __('Pallet') }}: {{$transaction->customerPallet}} ({{ $transaction->pallet }})
                            @endif
                            @if(isset($transaction->handling_date))
                                <br>
                                {{ __('Date') }}: {{ $transaction->handling_date }}
                            @endif
                            @if(!empty($show_batch_code) && !empty($transaction->batch_codes))
                                <br>
                                {{ __('Batch Codes') }}: {{ $transaction->batch_codes }}
                            @endif
                            @if($invoice->order?->preOrder && $preOrderNote = \App\Actions\Ordering\PreOrder\GetProductPreOrder::make()->lineNote($invoice->shop, data_get($transaction->transaction?->data, 'pre_order')))
                                <br>
                                {{ $preOrderNote }}
                            @endif
                            @if($rrp && $transaction->model?->rrp)
                                <br>
                                RRP: {{ $transaction->model->rrp }}
                            @endif
                            @if($parts)
                                <br>
                                {{ __('Parts') }}: {{ $transaction->issuedName($invoice) }}
                            @endif
                            @if($commodity_codes && $transaction->model?->tariff_code)
                                <br>
                                {{ __('Tariff Code') }}: {{ $transaction->model->tariff_code }}
                            @endif
                            @if($barcode && $transaction->model?->barcode)
                                <br>
                                {{ __('Barcode') }}: {{ $transaction->model->barcode }}
                            @endif
                            @if($weight && $transaction->model?->marketing_weight)
                                <br>
                                {{ __('Weight') }}: {{ $transaction->model->marketing_weight }}g
                            @endif
                            @if($country_of_origin && $transaction->model?->country_of_origin)
                                <br>
                                {{ __('Country of Origin') }}: {{ $transaction->model->country_of_origin }}
                            @endif
                            @if($cpnp && $transaction->model?->cpnp_number)
                                <br>
                                CPNP: {{ $transaction->model->cpnp_number }}
                            @endif
                        @endif
                    </td>
                    @php($sameGrossNet = $transaction->gross_amount == $transaction->net_amount)
                    @php($taxOnlyRefundLine = $transaction->is_refund && $transaction->net_amount == 0 && $transaction->tax_amount != 0)
                    @php($refundQtyDisplay = $transaction->is_refund && !$taxOnlyRefundLine ? refundQuantityLabel($transaction->quantity, soldPackUnits($transaction->historicAsset?->units, $transaction->model?->units)) : null)
                    @php($discretionaryRefundLine = $transaction->is_refund && !$taxOnlyRefundLine && $refundQtyDisplay === null)

                    @if($hidePriceQtyColumns)
                    @elseif($pro_mode)
                        <td style="text-align:right">
                            @if($taxOnlyRefundLine)
                                {{ __('VAT refund') }}
                            @elseif($discretionaryRefundLine)
                            @elseif($transaction->quantity==0 || $transaction->quantity==null)
                            @elseif($transaction->historicAsset)
                                @if($sameGrossNet)
                                    {{ $invoice->currency->symbol . number_format($transaction->net_amount / $transaction->quantity, 2) }}
                                @else
                                    <s>{{ $invoice->currency->symbol . number_format($transaction->gross_amount / $transaction->quantity, 2) }}</s><br>
                                    {{ $invoice->currency->symbol . number_format($transaction->net_amount / $transaction->quantity, 2) }}
                                @endif
                            @endif
                        </td>
                        @if(!$isTaxOnlyRefund)
                            <td style="text-align:right">{{ $transaction->is_refund ? ($refundQtyDisplay ?? '') : packQuantityLabel($transaction->quantity, soldPackUnits($transaction->historicAsset?->units, $transaction->model?->units)) }}</td>
                        @endif
                    @else
                        <td style="text-align:left">
                            @if($taxOnlyRefundLine)
                                {{ __('VAT refund') }}
                            @elseif($discretionaryRefundLine)
                            @elseif($transaction->quantity==0 || $transaction->quantity==null)
                            @elseif($transaction->historicAsset)
                                @if($sameGrossNet)
                                    {{ $invoice->currency->symbol . number_format($transaction->net_amount / $transaction->quantity, 2) }}
                                @else
                                    <s>{{ $invoice->currency->symbol . number_format($transaction->gross_amount / $transaction->quantity, 2) }}</s><br>
                                    {{ $invoice->currency->symbol . number_format($transaction->net_amount / $transaction->quantity, 2) }}
                                @endif
                            @endif
                        </td>
                        @if(!$isTaxOnlyRefund)
                            <td style="text-align:right">{{ $transaction->is_refund ? ($refundQtyDisplay ?? '') : packQuantityLabel($transaction->quantity, soldPackUnits($transaction->historicAsset?->units, $transaction->model?->units)) }}</td>
                        @endif
                    @endif
                    @if($showDiscountColumn)
                        <td style="text-align:right">
                            {{ discountPercentageLabel($transaction->gross_amount, $transaction->net_amount) }}
                            @if(!empty($discountOfferNames[$transaction->id]))
                                <br><span style="font-size:7pt;color:#555">{{ $discountOfferNames[$transaction->id] }}</span>
                            @endif
                        </td>
                    @endif
                    @if($taxOnlyRefundLine)
                        <td style="text-align:right">{{ $invoice->currency->symbol . number_format(-$transaction->tax_amount, 2) }}</td>
                    @elseif ($sameGrossNet)
                        <td style="text-align:right">{{ $invoice->currency->symbol . $transaction->net_amount }}</td>
                    @else
                        <td style="text-align:right">
                            <s>{{ $invoice->currency->symbol . $transaction->gross_amount }}</s> <br>
                            {{ $invoice->currency->symbol . $transaction->net_amount }}
                        </td>
                    @endif
                </tr>

                {{-- BUNDLE SUB-ITEMS --}}
                @if(!empty($transaction->bundle_components))
                    @foreach($transaction->bundle_components->where('quantity', '>', 0) as $bundleComponent)
                        @php($linkedProduct = $bundleComponent->product)
                        @php($quantity = trimDecimalZeros($bundleComponent->quantity))
                        @php($unitPrice = $bundleComponent->unit_price)
                        @php($lineTotal = $bundleComponent->amount)
                        <tr style="background-color:#fafafa;">
                            <td style="text-align:left; padding-left:20px; color:#555; font-size:8pt;">
                                ↳ {{ $linkedProduct?->code ?? '' }}
                            </td>

                            <td style="text-align:left; color:#333; font-size:8pt;" colspan="2">
                                {{ $linkedProduct?->nameIn($translateTo ?? null, $linkedProduct->name) ?? '' }}

                                @if($commodity_codes && $linkedProduct?->tariff_code)
                                    <br>
                                    {{ __('Tariff Code') }}: {{ $linkedProduct->tariff_code }}
                                @endif

                                @if($country_of_origin && $linkedProduct?->country_of_origin)
                                    <br>
                                    {{ __('Country of Origin') }}: {{ $linkedProduct->country_of_origin }}
                                @endif
                            </td>

                            @if($pro_mode)
                                <td style="text-align:right; font-size:8pt; color:#555;">
                                    {{ $invoice->currency->symbol . number_format($unitPrice, 2) }}
                                </td>
                                <td style="text-align:right; font-size:8pt; color:#555;">
                                    {{ $quantity }}
                                </td>
                            @else
                                <td style="text-align:left; font-size:8pt; color:#555;">
                                    {{ $invoice->currency->symbol . number_format($unitPrice, 2) }}
                                </td>
                                <td style="text-align:right; font-size:8pt; color:#555;">
                                    {{ $quantity }}
                                </td>
                            @endif

                            @if($showDiscountColumn)
                                <td></td>
                            @endif

                            <td style="text-align:right; font-size:8pt; color:#555;">
                                {{ $invoice->currency->symbol . number_format($lineTotal, 2) }}
                            </td>
                        </tr>
                    @endforeach
                @endif
            @endforeach
        @endforeach

    </tbody>
    @endif
    <tbody class="totals">
        @if ($isRefund)

            <tr class="total_net">
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}">{{ __('Total Net') }}</td>
                <td>{{ $invoice->currency->symbol . $invoice->net_amount }}</td>
            </tr>

            @include('invoices.templates.pdf.tax-rows', ['document' => $invoice, 'fillerColspan' => $totalsFillerColspan, 'labelColspan' => $totalsLabelColspan])

            <tr class="total">
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}"><b>{{ __('Total') }}</b></td>
                <td>{{ $invoice->currency->symbol . $invoice->total_amount }}</td>
            </tr>

        @elseif ($order && ($itemsNet != $itemsGross))

            <tr>
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}">{{ __('Total Gross') }}</td>
                <td>{{ $invoice->currency->symbol . number_format($itemsGross, 2) }}</td>
            </tr>

            <tr>
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}" style="color: #16a34a">{{ __('Discounts') }}</td>
                <td style="color: #16a34a">- {{ $invoice->currency->symbol . number_format($itemsGross - $itemsNet, 2) }}</td>
            </tr>

            <tr>
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}">{{ __('Items Net') }}</td>
                <td>{{ $invoice->currency->symbol . number_format($itemsNet, 2) }}</td>
            </tr>

            <tr>
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}">{{ __('Charges') }}</td>
                <td>{{ $invoice->currency->symbol . $invoice->charges_amount }}</td>
            </tr>

            @if((float) $invoice->packaging_amount > 0)
                <tr>
                    <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                    <td colspan="{{ $totalsLabelColspan }}">{{ __('Packaging') }}</td>
                    <td>{{ $invoice->currency->symbol . $invoice->packaging_amount }}</td>
                </tr>
            @endif

            @if((float) $invoice->leaflet_amount > 0)
                <tr>
                    <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                    <td colspan="{{ $totalsLabelColspan }}">{{ __('Add-ons') }}</td>
                    <td>{{ $invoice->currency->symbol . $invoice->leaflet_amount }}</td>
                </tr>
            @endif

            <tr>
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}">{{ __('Shipping') }}</td>
                <td>{{ $invoice->currency->symbol . $invoice->shipping_amount }}</td>
            </tr>

            @if((float) $invoice->amount_off != 0)
                <tr>
                    <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                    <td colspan="{{ $totalsLabelColspan }}" style="color: #16a34a">{{ __('Amount off') }}</td>
                    <td style="color: #16a34a">- {{ $invoice->currency->symbol . number_format($invoice->amount_off, 2) }}</td>
                </tr>
            @endif


            @if(($adjustmentsNet = $invoice->invoiceTransactions->where('model_type', 'Adjustment')->sum('net_amount')) != 0)
                <tr>
                    <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                    <td colspan="{{ $totalsLabelColspan }}">{{ __('Adjustments') }}</td>
                    <td>{{ $invoice->currency->symbol . number_format($adjustmentsNet, 2) }}</td>
                </tr>
            @endif
            <tr class="total_net">
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}">{{__('Total Net')}}</td>
                <td>{{ $invoice->currency->symbol . $invoice->net_amount }}</td>
            </tr>

            @include('invoices.templates.pdf.tax-rows', ['document' => $invoice, 'fillerColspan' => $totalsFillerColspan, 'labelColspan' => $totalsLabelColspan])

            <tr class="total">
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}"><b>{{ __('Total') }}</b></td>
                <td>{{ $invoice->currency->symbol . $invoice->total_amount }}</td>
            </tr>

        @else

            <tr>
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}">{{ __('Charges') }}</td>
                <td>{{ $invoice->currency->symbol . $invoice->charges_amount }}</td>
            </tr>

            @if((float) $invoice->packaging_amount > 0)
                <tr>
                    <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                    <td colspan="{{ $totalsLabelColspan }}">{{ __('Packaging') }}</td>
                    <td>{{ $invoice->currency->symbol . $invoice->packaging_amount }}</td>
                </tr>
            @endif

            @if((float) $invoice->leaflet_amount > 0)
                <tr>
                    <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                    <td colspan="{{ $totalsLabelColspan }}">{{ __('Add-ons') }}</td>
                    <td>{{ $invoice->currency->symbol . $invoice->leaflet_amount }}</td>
                </tr>
            @endif

            <tr>
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}">{{ __('Shipping') }}</td>
                <td>{{ $invoice->currency->symbol . $invoice->shipping_amount }}</td>
            </tr>

            @if((float) $invoice->amount_off != 0)
                <tr>
                    <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                    <td colspan="{{ $totalsLabelColspan }}" style="color: #16a34a">{{ __('Amount off') }}</td>
                    <td style="color: #16a34a">- {{ $invoice->currency->symbol . number_format($invoice->amount_off, 2) }}</td>
                </tr>
            @endif


            @if(($adjustmentsNet = $invoice->invoiceTransactions->where('model_type', 'Adjustment')->sum('net_amount')) != 0)
                <tr>
                    <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                    <td colspan="{{ $totalsLabelColspan }}">{{ __('Adjustments') }}</td>
                    <td>{{ $invoice->currency->symbol . number_format($adjustmentsNet, 2) }}</td>
                </tr>
            @endif
            <tr class="total_net">
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}">{{__('Total Net')}}</td>
                <td>{{ $invoice->currency->symbol . $invoice->net_amount }}</td>
            </tr>

            @include('invoices.templates.pdf.tax-rows', ['document' => $invoice, 'fillerColspan' => $totalsFillerColspan, 'labelColspan' => $totalsLabelColspan])

            <tr class="total">
                <td style="border:none" colspan="{{ $totalsFillerColspan }}"></td>
                <td colspan="{{ $totalsLabelColspan }}"><b>{{ __('Total') }}</b></td>
                <td>{{ $invoice->currency->symbol . $invoice->total_amount }}</td>
            </tr>
        @endif
    </tbody>

</table>

<br>
@if(data_get($invoice->data, 'cross_dispatch'))
    <table class="items" width="100%" style="font-size: 9pt; border-collapse: collapse;" cellpadding="8">
        <thead>
        <tr>
            <td style="text-align:left">{{ __('Orders shipped') }}</td>
            <td style="width:16%;text-align:right">{{ __('Amount') }}</td>
        </tr>
        </thead>
        <tbody>
        @foreach($invoice->invoiceTransactions->where('model_type', 'Charge')->sortBy('id') as $crossDispatchLine)
            <tr class="@if($loop->last) last @endif">
                <td style="text-align:left">{{ data_get($crossDispatchLine->data, 'cross_dispatch.description') }}</td>
                <td style="text-align:right">{{ $invoice->currency->symbol . number_format($crossDispatchLine->net_amount, 2) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <br>
@endif
@if(!empty($outOfStockTransactions) && count($outOfStockTransactions))
    <table class="items" width="100%" style="font-size: 9pt; border-collapse: collapse;" cellpadding="8">
        <tr class="title">
            <td colspan="5">{{ __('Ordered but not supplied (out of stock)') }}</td>
        </tr>

        <tr class="title">
            <td style="width:14%;text-align:left">{{ __('Code') }}</td>
            <td style="text-align:left" colspan="2">{{ __('Description') }}</td>
            <td style="width:14%;text-align:right">{{ __('Qty ordered') }}</td>
            <td style="width:14%;text-align:right">{{ __('Qty not supplied') }}</td>
        </tr>

        <tbody class="out_of_stock">
        @foreach($outOfStockTransactions as $transaction)
            <tr class="@if($loop->last) last @endif">
                <td style="text-align:left">{{ $transaction->historicAsset?->code }}</td>
                <td style="text-align:left" colspan="2">
                    @if(!$pro_mode && $transaction->model && $transaction->model->units > 1)
                        {{ trimDecimalZeros($transaction->model->units) }}x
                    @endif
                    {{ $transaction->issuedName($invoice) }}
                </td>
                <td style="text-align:right">{{ trimDecimalZeros($transaction->transaction?->quantity_ordered ?? 0) }}</td>
                <td style="text-align:right">{{ trimDecimalZeros($transaction->quantity_not_supplied ?? 0) }}</td>
            </tr>
            @foreach(collect($transaction->bundle_components ?? [])->where('quantity_not_supplied', '>', 0) as $bundleComponent)
                <tr>
                    <td style="text-align:left; padding-left:20px; font-size:8pt;">↳ {{ $bundleComponent->product?->code }}</td>
                    <td style="text-align:left; font-size:8pt;" colspan="2">{{ $bundleComponent->product?->nameIn($translateTo ?? null, $bundleComponent->product->name) }}</td>
                    <td></td>
                    <td style="text-align:right; font-size:8pt;">{{ trimDecimalZeros($bundleComponent->quantity_not_supplied) }}</td>
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
    <div style="font-size: 8pt; color: #777; margin-top: 2mm;">
        {{ __('These quantities were out of stock, have not been supplied and are not charged on this invoice.') }}
    </div>
    <br>
@endif

@if (!empty($refunds))
    <table class="items" width="100%" style="font-size: 9pt; border-collapse: collapse;" cellpadding="8">
        <tr class="title">
            <td colspan="6">{{ __('Refunds') }}</td>
        </tr>

        <tr class="title">
            <td style="width:14%;text-align:left">{{ __('Code') }}</td>
            <td style="text-align:left" colspan="2">{{ __('Description') }}</td>
            <td style="text-align:left;width:18%">{{ __('Price') }}</td>
            <td style="text-align:left">{{ __('Qty') }}</td>
            <td style="width:14%;text-align:right">{{ __('Amount') }}</td>
        </tr>

        <tbody>
        @foreach($refunds as $refund)
            <tr class="@if($loop->last) last @endif">
                <td style="text-align:left">
                    {{ $refund['code'] }}
                </td>
                <td style="text-align:left" colspan="2">
                    {{ $refund['description'] }}
                </td>
                <td style="text-align:left">{{  $invoice->currency->symbol . $refund['price'] }}</td>
                <td style="text-align:right">{{ trimDecimalZeros($refund['quantity']) }}</td>
                <td style="text-align:right">{{ $invoice->currency->symbol . $refund['total'] }}</td>
            </tr>
        @endforeach
        </tbody>

    </table>
@endif
<br>

@if($invoice->payments->count() >0)
    <table class="items" width="100%" style="font-size: 7pt; border-collapse: collapse;" cellpadding="4">
        <tr class="title">
            <td colspan="5">{{ __('Payments') }}</td>
        </tr>

        <tr class="title">
            <td style="width:20%;text-align:left">{{ __('Method') }}</td>
            <td style="text-align:right">{{ __('Date') }}</td>
            <td style="text-align:left">{{ __('Status') }}</td>
            <td style="text-align:left">{{ __('Reference') }}</td>
            <td style="text-align:right; width:14%;">{{ __('Amount') }}</td>
        </tr>

        <tbody>
        @foreach($invoice->payments as $payment)
            <tr class="@if($loop->last) last @endif">
                <td style="text-align:left">
                    @if($payment->paymentAccount->type == \App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum::ACCOUNT)
                        {{ __('Credit Balance') }}
                    @else
                        {{ \App\Models\Accounting\Payment::methodLabel($payment->sub_method ?: $payment->method) ?: $payment->paymentAccount['name'] }}
                    @endif
                </td>
                <td style="text-align:right">
                    {{ $payment->updated_at?->copy()->setTimezone($shop->timezone->name)->translatedFormat('M j, Y H:i') }}
                </td>
                <td style="text-align:left">{{ $payment->state->labels()[$payment->state->value] }}</td>
                <td style="text-align:left">{{ $payment->reference }}</td>
                <td style="text-align:right">{{ $invoice->currency->symbol . $payment->amount }}</td>
            </tr>
        @endforeach
        </tbody>
        @if($invoice->payments->contains(fn ($payment) => $payment->paymentAccount->type == \App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum::ACCOUNT && $payment->amount < 0))
            <tr>
                <td colspan="5" style="text-align:left; font-size: 7pt;">{{ __('Any outstanding balance has been applied to your customer account balance unless otherwise requested. Please contact Customer Service if you require any assistance.') }}</td>
            </tr>
        @endif

    </table>
@endif
<br>
<br>

@if($invoice->order?->preOrder?->terms)
    <div style="font-size: 8pt;">
        <strong>{{ \App\Actions\Ordering\PreOrder\GetPreOrderText::make()->handle($invoice->shop, 'terms_link') }}</strong>
        <ul>
            @foreach($invoice->order->preOrder->terms as $term)
                <li>{{ $term }}</li>
            @endforeach
        </ul>
    </div>
@endif

@if($invoice->footer)
    <div>
        {!! $invoice->footer !!}
    </div>
@endif

<htmlpagefooter name="myFooter">
    <div
            style="border-top: 1px solid #000000; font-size: 9pt; text-align: center; padding-top: 5mm; margin-top: 5mm;"></div>
    <table width="100%">
        <tr>
        <tr>
            <td width="33%" style="color:#000;text-align: left;">
                <small>
                    {{$shop->name}}<br>
                    @if($shop->taxNumber)
                        {{__('VAT Number')}}:<b>{{$shop->taxNumber->getFormattedTaxNumber()}}</b><br>
                    @endif
                    @if($shop->identity_document_number)
                        {{__('Registration Number')}}: {{$shop->identity_document_number}}
                    @endif
                </small>
            </td>
            <td width="33%" style="color:#000;text-align: center">
                {{ __('Page') }} {PAGENO} {{ __('of') }} {nbpg}
            </td>
            <td width="34%" style="text-align: right;">
                <small>{{$shop->phone}}<br>
                    {{$shop->email}}
                </small>
            </td>
        </tr>
    </table>
    <br><br>
</htmlpagefooter>
</body>
</html>
