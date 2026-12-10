<html>
<head>
    <title>{{ $order?->slug }}</title>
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
                        www.{{$shop->website->domain}}
                    </div>
                @endif
            </td>

            <td style="text-align: right;">{{ __('Proforma Number') }}<br />
                <b>{{ $order->reference }}</b>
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
                {{__('Proforma')}} {{ $order->reference }}
            </h1>
        </td>
        <td style="text-align: right">
            <div>
                {{ __('Date') }}: <b>{{ ($order->submitted_at ?? $order->date)->copy()->setTimezone($shop->timezone->name)->translatedFormat('j F Y') }}</b>
            </div>
        </td>
    </tr>
</table>
<table width="100%" style="font-family: sans-serif; margin-top: 20px" cellpadding="0">
    <tr>
        <td width="50%" style="vertical-align:bottom;border: 0 solid #888888;">
            <div>
                @if($hide_payment_status)
                    <div>
                        {{ __('Payment State') }}:
                        <b>{{ $order->pay_status->labels()[$order->pay_status->value] }}</b>
                    </div>
                @endif
                
                <div>
                    {{ __('Customer') }}: <b>{{ $order->customer['name'] }}</b>
                    ({{ $order->customer['reference'] }})
                </div>

                @if($order->customer['contact_name'] && $order->customer['contact_name'] !== $order->customer['name'])
                    <div>
                        <span class="address_label">{{ __('Contact Name') }}:</span> <span
                                class="address_value">{{ $order->customer['contact_name'] }}</span>
                    </div>
                @endif

                <div>
                    <span class="address_label">{{ __('Email') }}:</span> <span
                            class="address_value">{{ $order->customer['email'] }}</span>
                </div>

                <div>
                    <span class="address_label">{{ __('Phone') }}:</span> <span
                            class="address_value">{{ $order->customer['phone'] }}</span>
                </div>
                @php($taxNumber = $order->customer?->taxNumber)
                @php($printedTaxNumber = $taxNumber?->number ? \App\Actions\CRM\Customer\CompanyIdLabels::printedTaxNumber($order->billingAddress?->country?->code, $taxNumber->getFormattedTaxNumber(), $taxNumber->valid) : null)
                @if($printedTaxNumber)
                    <div>
                        <span class="address_label">{{ $printedTaxNumber['label'] ?? __('Tax Number') }}:</span> <span
                                class="address_value">{{ $printedTaxNumber['number'] }}</span>
                    </div>
                @endif
            </div>
        </td>
        <td width="50%" style="vertical-align:bottom;border: 0 solid #888888;text-align: right">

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
            $address->country?->name,
        ])->reject(fn ($line) => blank($line) || $line === '0'))
        @if($order->billingAddress)
            <td width="45%" style="border: 0.1mm solid #888888;"><span
                        style="font-size: 7pt; color: #555555; font-family: sans-serif;">{{ __('Billing address') }}:</span>
                @foreach($addressLines($order->billingAddress) as $line)
                <div>{{ $line }}</div>
                @endforeach
            </td>
            <td width="10%">&nbsp;</td>
        @endif
        @php($isCollection = (bool) $order->collection_address_id)
        @php($deliveryAddress = $isCollection ? $order->shop->collectionAddress : $order->deliveryAddress)
        @php($deliveryAddress = $deliveryAddress?->hasAnyLine() ? $deliveryAddress : null)
        @if($deliveryAddress || $isCollection)
            <td width="45%" style="border: 0.1mm solid #888888;"><span
                        style="font-size: 7pt; color: #555555; font-family: sans-serif;">{{ $isCollection ? __('Collection address') : __('Delivery address') }}:</span>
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

<table class="items" width="100%" style="font-size: 9pt; border-collapse: collapse;" cellpadding="8">
    <thead>
    <tr>
        <td style="width:14%;text-align:left">{{ __('Code') }}</td>

        @if($price_breakdown)
            <td style="text-align:left">{{ __('Description') }}</td>
            <td style="text-align:right">{{ __('Qty') }}.</td>
            <td style="text-align:right">{{ __('Gross') }}</td>
            <td style="text-align:right">{{ __('Discount') }}</td>
        @else
            <td style="text-align:left" colspan="2">{{ __('Description') }}</td>
        @endif

        @if($price_breakdown)
        @elseif($pro_mode)
            <td style="text-align:right;width:20% ">{{ __('Unit Price') }}</td>
            <td style="text-align:right;width:20% ">{{ __('Units') }}</td>
        @else
            <td style="text-align:right">{{ __('Discount') }}</td>
            <td style="text-align:left">{{ __('Qty') }}.</td>
        @endif

        <td style="width:14%;text-align:right">{{ __('Amount') }}</td>
    </tr>
    </thead>
    <tbody>
    @if($group_by_tariff_code)
        @php($transactionGroups = $transactions->groupBy(fn ($t) => $t->model->tariff_code ?? __('No Tariff Code')))
    @else
        @php($transactionGroups = collect([$transactions]))
    @endif
    
    @foreach($transactionGroups as $groupKey => $transactions)
        @if($group_by_tariff_code)
            <tr>
                <td colspan="6" style="background-color:#EEEEEE;font-weight:bold;border:0.1mm solid #000000;">
                    {{ __('Tariff Code') }}: {{ $groupKey }}
                </td>
            </tr>
        @endif

        @foreach($transactions as $transaction)
            @php($netAmount = (float) $transaction->net_amount)
            @php($discountFactor = max(0, 1 - (float) ($transaction->current_discount_factor ?? 1)))   
            <tr class="@if($loop->last) last @endif">
                <td style="text-align:left">{{ $transaction->historicAsset?->code }}</td>

                @if($price_breakdown)
                    @php($grossAmount = (float) $transaction->gross_amount)
                    <td style="text-align:left">
                        {{ $transaction->line_name ?? $transaction->historicAsset?->name }}
                        @if($transaction->historicAsset)
                            ({{ $order->currency->symbol }}{{ number_format((float) $transaction->historicAsset->price, 2) }})
                        @endif
                    </td>
                    <td style="text-align:right">{{ packQuantityLabel($transaction->quantity_ordered, soldPackUnits($transaction->historicAsset?->units, $transaction->model?->units)) }}</td>
                    <td style="text-align:right">{{ $order->currency->symbol }}{{ number_format($grossAmount, 2) }}</td>
                    <td style="text-align:right">{{ $grossAmount - $netAmount != 0 ? '-'.$order->currency->symbol.number_format($grossAmount - $netAmount, 2) : '-' }}</td>
                @elseif($pro_mode)
                    <td style="text-align:left" colspan="2">{{ $transaction->line_name ?? $transaction->historicAsset?->name }}</td>
                @else
                    <td style="text-align:left" colspan="2">
                        {{ $transaction->line_name ?? $transaction->historicAsset?->name }}

                        @if($transaction->historicAsset)
                            ({{ $order->currency->symbol }}{{ number_format((float) $transaction->historicAsset->price, 2) }})
                        @endif
                        <br>
                        @if($rrp)
                            RRP: {{ $transaction->model->rrp }} <br>
                        @endif
                        @if($parts)
                            {{ __('Parts') }}: {{ $transaction->line_name ?? $transaction->historicAsset?->name }} <br>
                        @endif
                        @if($commodity_codes)
                            {{ __('Tariff Code') }}: {{ $transaction->model->tariff_code }} <br>
                        @endif
                        @if($barcode)
                            {{ __('Barcode') }}: {{ $transaction->model->barcode }} <br>
                        @endif
                        @if($weight)
                            {{ __('Weight') }}: {{ $transaction->model->marketing_weight }}g <br>
                        @endif
                        @if($country_of_origin)
                            {{ __('Country of Origin') }}: {{ $transaction->model->country_of_origin }} <br>
                        @endif
                        @if($cpnp)
                            CPNP: {{ $transaction->model->cpnp_number }} <br>
                        @endif
                    </td>
                @endif

                @if($price_breakdown)
                @elseif($pro_mode)
                    <td style="text-align:right">
                        @if(!$transaction->quantity_ordered || $transaction->quantity_ordered == 0)
                            {{ $order->currency->symbol }} {{ number_format((float) optional($transaction->historicAsset)->price, 2) }}
                        @elseif($transaction->historicAsset)
                            {{ $order->currency->symbol . ' ' . number_format((float) $transaction->net_amount / $transaction->quantity_ordered, 2) }}
                        @endif
                    </td>
                    <td style="text-align:right">{{ packQuantityLabel($transaction->quantity_ordered, soldPackUnits($transaction->historicAsset?->units, $transaction->model?->units)) }}</td>
                @else
                    <td style="text-align:right">{{ $discountFactor > 0 ? percentage($discountFactor, 1) : '-' }}</td>
                    <td style="text-align:right">{{ packQuantityLabel($transaction->quantity_ordered, soldPackUnits($transaction->historicAsset?->units, $transaction->model?->units)) }}</td>
                @endif

                <td style="text-align:right">{{ $order->currency->symbol }}{{ number_format($netAmount, 2) }}</td>
            </tr>
        @endforeach
    @endforeach
    </tbody>
    <tbody class="totals">
    <tr>
        <td style="border:none" colspan="4"></td>
        <td>{{ __('Charges') }}</td>
        <td>{{ $order->currency->symbol . $order->charges_amount }}</td>
    </tr>

    <tr>
        <td style="border:none" colspan="4"></td>
        <td>{{ __('Shipping') }}</td>
        <td>{{ $order->currency->symbol . $order->shipping_amount }}</td>
    </tr>

    @if((float) $order->amount_off != 0)
        <tr>
            <td style="border:none" colspan="4"></td>
            <td style="color: #16a34a">{{ __('Amount off') }}</td>
            <td style="color: #16a34a">- {{ $order->currency->symbol . number_format($order->amount_off, 2) }}</td>
        </tr>
    @endif

    @if(($adjustmentsNet = $order->transactions->where('model_type', 'Adjustment')->sum('net_amount')) != 0)
        <tr>
            <td style="border:none" colspan="4"></td>
            <td>{{ __('Adjustments') }}</td>
            <td>{{ $order->currency->symbol . number_format($adjustmentsNet, 2) }}</td>
        </tr>
    @endif
    <tr class="total_net">
        <td style="border:none" colspan="4"></td>
        <td>{{__('Total Net')}}</td>
        <td>{{ $order->currency->symbol . $order->net_amount }}</td>
    </tr>

    @include('invoices.templates.pdf.tax-rows', ['document' => $order, 'taxBreakdownOverride' => null])

    <tr class="total">
        <td style="border:none" colspan="4"></td>
        <td><b>{{ __('Total') }}</b></td>
        <td>{{ $order->currency->symbol . $order->total_amount }}</td>
    </tr>

    @if($amountToDeduct > 0)
        <tr class="amount">
            <td style="border:none" colspan="4"></td>
            <td>{{ __('Paid') }}</td>
            <td>{{ $order->currency->symbol . number_format($amountToDeduct, 2, '.', '') }}</td>
        </tr>

        <tr class="total">
            <td style="border:none" colspan="4"></td>
            <td><b>{{ __('To Pay') }}</b></td>
            <td>{{ $order->currency->symbol . number_format((float) $order->total_amount - $amountToDeduct, 2, '.', '') }}</td>
        </tr>
    @endif
    </tbody>

</table>

<br>
@if (!empty($refunds))
    <table class="items" width="100%" style="font-size: 9pt; border-collapse: collapse;" cellpadding="8">
        <tr class="title">
            <td colspan="6">{{ __('Refunds') }}</td>
        </tr>

        <tr class="title">
            <td style="width:14%;text-align:left">{{ __('Code') }}</td>
            <td style="text-align:left" colspan="2">{{ __('Description') }}</td>
            <td style="text-align:left;width:20%">{{ __('Price') }}</td>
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
                <td style="text-align:left">{{  $order->currency->symbol . $refund['price'] }}</td>
                <td style="text-align:right">{{ $refund['quantity'] }}</td>
                <td style="text-align:right">{{ $order->currency->symbol . $refund['total'] }}</td>
            </tr>
        @endforeach
        </tbody>

    </table>
@endif
<br>

@if($order->payments->count() >0)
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
        @foreach($order->payments as $payment)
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
                <td style="text-align:right">{{ $order->currency->symbol . $payment->amount }}</td>
            </tr>
        @endforeach
        </tbody>
        @if($order->payments->contains(fn ($payment) => $payment->paymentAccount->type == \App\Enums\Accounting\PaymentAccount\PaymentAccountTypeEnum::ACCOUNT && $payment->amount < 0))
            <tr>
                <td colspan="5" style="text-align:left; font-size: 7pt;">{{ __('Any outstanding balance has been applied to your customer account balance unless otherwise requested. Please contact Customer Service if you require any assistance.') }}</td>
            </tr>
        @endif

    </table>
@endif
<br>
<br>

@if($shop->proforma_footer)
    <div style="text-align:center;font-size:10pt;">
        {!! $shop->proforma_footer !!}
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
                        {{__('VAT Number')}}:<b>{{$shop->taxNumber?->getFormattedTaxNumber()}}</b><br>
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
