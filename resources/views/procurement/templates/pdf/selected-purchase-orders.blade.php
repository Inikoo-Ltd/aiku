{{--
    * Author: Vika Aqordi
    * Created on: 2026-12-16 10:54
    * Github: https://github.com/aqordeon
    * Copyright: 2026
--}}
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ __('Purchase Order') }}</title>
    <style>
        body { font-family: sans-serif; font-size: 9pt; color: #222; }
        table { width: 100%; border-collapse: collapse; }
        td { vertical-align: top; }
        .small { font-size: 7.5pt; }
        .tiny { font-size: 6.5pt; }
        .right { text-align: right; }
        .center { text-align: center; }
        .muted { color: #777; }
        h1 { font-size: 15pt; margin: 0; }
        .reference { font-size: 13pt; font-weight: bold; }
        .address-box { border: 0.5px solid #999; padding: 6px 12px 8px 12px; font-size: 10pt; }
        table.lines { margin-top: 18px; border: 0.5px solid #555; }
        table.lines th { font-weight: normal; text-align: left; padding: 5px 8px; border: 0.5px solid #555; }
        table.lines th.right { text-align: right; }
        table.lines td { padding: 5px 8px; border-left: 0.5px solid #555; border-right: 0.5px solid #555; border-top: 0.5px solid #ccc; }
        table.lines tr.supplier td { font-weight: bold; border-top: 0.5px solid #555; border-bottom: 0.5px solid #555; page-break-after: avoid; }
        table.lines tr.total td { border-top: 0.5px solid #555; font-weight: bold; }
        .packing { font-size: 7.5pt; font-style: italic; }
    </style>
</head>
<body>
@php($symbol = fn (?string $code) => $currencySymbols[$code] ?? $code)
@php($money = fn (?string $code, $value) => $symbol($code).' '.number_format((float) $value, fmod((float) $value, 1.0) == 0.0 ? 0 : max(2, strlen(rtrim(substr(strrchr(number_format((float) $value, 4, '.', ''), '.'), 1), '0')))))
@php($quantity = fn ($value) => rtrim(rtrim(number_format((float) $value, 3), '0'), '.'))

@foreach($documents as $index => $document)
    @php($organisation = $document['organisation'])
    @php($legalShop = $document['legalShop'])
    @php($companyName = $legalShop?->company_name ?? $organisation->name)

    <htmlpageheader name="header{{ $index }}">
        <table>
            <tr>
                <td style="width: 60%">
                    <div style="font-size: 10pt">{{ $companyName }}</div>
                    @if($organisation->address)
                        <div class="small">{!! nl2br(e($organisation->address->formatted_address)) !!}</div>
                    @endif
                </td>
                <td class="right">
                    <div style="font-size: 10pt">{{ __('Purchase order no.') }}</div>
                    <div class="reference">{{ $document['reference'] }}</div>
                    @if($document['submittedAt'])
                        <div>{{ __('Submitted') }}: <strong>{{ $document['submittedAt']->translatedFormat('D j M Y') }}</strong></div>
                    @endif
                </td>
            </tr>
        </table>
    </htmlpageheader>

    <htmlpagefooter name="footer{{ $index }}">
        <table style="border-top: 0.5px solid #555; padding-top: 8px">
            <tr>
                <td class="small" style="width: 36%; padding-top: 6px">
                    {{ $companyName }}<br>
                    @if($legalShop?->taxNumber){{ __('VAT Number') }}: <strong>{{ $legalShop->taxNumber->getFormattedTaxNumber() }}</strong><br>@endif
                    @if($legalShop?->identity_document_number){{ __('Registration Number') }}: {{ $legalShop->identity_document_number }}@endif
                </td>
                <td class="center" style="width: 28%; padding-top: 6px">{{ __('Page :page of :pages', ['page' => '{PAGENO}', 'pages' => '{nbpg}']) }}</td>
                <td class="small right" style="width: 36%; padding-top: 6px">
                    @if($document['submittedBy']){{ __('Submitted by :name', ['name' => $document['submittedBy']]) }}<br>@endif
                    @if($organisation->phone){{ $organisation->phone }}<br>@endif
                    @if($organisation->email){{ $organisation->email }}@endif
                </td>
            </tr>
        </table>
    </htmlpagefooter>

    @if($index > 0)
        <pagebreak resetpagenum="1" odd-header-name="header{{ $index }}" odd-header-value="on" odd-footer-name="footer{{ $index }}" odd-footer-value="on" />
    @else
        <sethtmlpageheader name="header{{ $index }}" value="on" show-this-page="1" />
        <sethtmlpagefooter name="footer{{ $index }}" value="on" />
    @endif

    <table style="margin-top: 14px">
        <tr>
            <td style="width: 55%">
                <h1>{{ __('Purchase Order') }}</h1>
                @if($document['agentOrganisation'])
                    <div style="font-size: 11pt; font-weight: bold">{{ $document['agentOrganisation']->name }}</div>
                @endif
            </td>
            <td class="right" style="font-size: 10pt">
                @if($document['currencies']->isNotEmpty())<div>{{ __('Currency') }}: <strong>{{ $document['currencies']->implode(', ') }}</strong></div>@endif
                @if($document['incoterms']->isNotEmpty())<div>{{ __('Incoterm') }}: <strong>{{ $document['incoterms']->implode(', ') }}</strong></div>@endif
                @if($document['portsOfImport']->isNotEmpty())<div>{{ __('Port of import') }}: <strong>{{ $document['portsOfImport']->implode(', ') }}</strong></div>@endif
                @if($document['cbm'] > 0)<div>{{ __('CBM') }}: <strong>{{ number_format($document['cbm'], 1) }} m³</strong></div>@endif
            </td>
        </tr>
    </table>

    <table style="margin-top: 22px">
        <tr>
            @if($document['agentOrganisation'])
                <td class="address-box" style="width: 47%">
                    <div class="tiny muted">{{ __("Supplier's address") }}:</div>
                    @if($document['agentOrganisation']->contact_name){{ $document['agentOrganisation']->contact_name }}<br>@endif
                    {!! nl2br(e($document['agentOrganisation']->address?->formatted_address ?? $document['agentOrganisation']->name)) !!}
                </td>
            @else
                <td style="width: 47%"></td>
            @endif
            <td style="width: 6%"></td>
            <td class="address-box" style="width: 47%">
                <div class="tiny muted">{{ __('Ship to address') }}:</div>
                {!! nl2br(e($document['deliveryAddress'] ?? $companyName)) !!}
            </td>
        </tr>
    </table>

    <table class="lines">
        <thead>
        <tr>
            <th style="width: 12%">{{ __('Reference') }}</th>
            <th>{{ __('Unit description') }}</th>
            <th class="right" style="width: 18%">{{ __('Quantity ordered') }}</th>
            <th class="right" style="width: 12%">{{ __('Unit cost') }}</th>
            <th class="right" style="width: 18%">{{ __('Amount') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach($document['sections'] as $section)
            <tr class="supplier">
                <td colspan="3" style="border-right: none">
                    {{ $section['supplierName'] }}
                    @if($section['supplierPhone'])<span style="font-weight: normal; padding-left: 12px">&#9743;{{ $section['supplierPhone'] }}</span>@endif
                </td>
                <td colspan="2" class="right" style="border-left: none; font-weight: normal">{{ $section['references'] }}</td>
            </tr>
            @foreach($section['lines'] as $line)
                <tr>
                    <td style="white-space: nowrap">{{ $line['code'] }}</td>
                    <td>
                        {{ $line['name'] }}
                        @if($line['isReplacement'])<strong> · {{ __('Replacement') }}</strong>@endif
                        @if($line['packing'])<br><span class="packing">{{ $line['packing'] }}</span>@endif
                    </td>
                    <td class="right" style="white-space: nowrap">
                        {{ $quantity($line['units']) }}u.@if($line['packs'] !== null) | {{ $quantity($line['packs']) }}pks.@endif @if($line['cartons'] !== null)| {{ $quantity($line['cartons']) }}C.@endif
                    </td>
                    <td class="right" style="white-space: nowrap">{{ $money($line['currency'], $line['unitCost']) }}</td>
                    <td class="right" style="white-space: nowrap">{{ $money($line['currency'], $line['amount']) }}</td>
                </tr>
            @endforeach
        @endforeach
        @foreach($document['totals'] as $currencyCode => $total)
            <tr class="total">
                <td colspan="4" class="right">{{ __('Total items') }}</td>
                <td class="right" style="white-space: nowrap">{{ $money($currencyCode, $total) }}</td>
            </tr>
        @endforeach
        </tbody>
    </table>
    <div class="tiny" style="margin-top: 2px">{{ __('u. = Units; pks. = Packs; C. = Cartons;') }}</div>
@endforeach
</body>
</html>
