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
        table.lines { margin-top: 20px; border-collapse: collapse; }
        table.lines th { background: #2f3b4c; color: #ffffff; font-size: 7.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5px; text-align: left; padding: 8px 10px; }
        table.lines th.right { text-align: right; }
        table.lines td { padding: 7px 10px; font-size: 8.5pt; line-height: 1.35; border-bottom: 0.5px solid #e3e6ea; }
        table.lines tr.supplier td { background: #e8edf3; color: #1f2937; font-size: 9pt; font-weight: bold; padding: 7px 10px; border-top: 0.5px solid #c5cdd8; border-bottom: 0.5px solid #c5cdd8; page-break-after: avoid; }
        table.lines tr.supplier td.supplier-name { border-left: 3px solid #2f3b4c; }
        table.lines tr.supplier .po-reference { color: #2f3b4c; font-size: 8pt; font-weight: bold; }
        table.lines tr.gap td { padding: 0; height: 8px; border: none; background: #ffffff; }
        table.totals { margin-top: 10px; border-collapse: collapse; page-break-inside: avoid; }
        table.totals td.label, table.totals td.value { background: #2f3b4c; color: #ffffff; font-size: 9.5pt; font-weight: bold; white-space: nowrap; padding: 9px 10px; }
        table.totals td.label { width: 16%; }
        table.totals td.value { width: 24%; }
        .code { color: #111827; white-space: nowrap; }
        .packing { font-size: 7.5pt; font-style: italic; color: #6b7280; }
        .units { color: #111827; }
        .split { color: #9ca3af; }
        .pack-units { color: #4b5563; }
        .amount { color: #111827; white-space: nowrap; }
        .legend { font-size: 6.5pt; color: #6b7280; vertical-align: middle; }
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
            <th class="right" style="width: 20%; white-space: nowrap">{{ __('Quantity ordered') }}</th>
            <th class="right" style="width: 12%; white-space: nowrap">{{ __('Unit cost') }}</th>
            <th class="right" style="width: 18%">{{ __('Amount') }}</th>
        </tr>
        </thead>
        <tbody>
        @foreach($document['sections'] as $section)
            @if(!$loop->first)
                <tr class="gap"><td colspan="5"></td></tr>
            @endif
            <tr class="supplier">
                <td colspan="3" class="supplier-name">
                    {{ $section['supplierName'] }}
                    @if($section['supplierPhone'])<span style="font-weight: normal; color: #5b6573; font-size: 8pt">&nbsp;&nbsp;&#9743;&nbsp;{{ $section['supplierPhone'] }}</span>@endif
                </td>
                <td colspan="2" class="right"><span class="po-reference">{{ $section['references'] }}</span></td>
            </tr>
            @foreach($section['lines'] as $line)
                <tr>
                    <td class="code">{{ $line['code'] }}</td>
                    <td>
                        {{ $line['name'] }}
                        @if($line['isReplacement']) · {{ __('Replacement') }}@endif
                        @if($line['packing'])<br><span class="packing">{{ $line['packing'] }}</span>@endif
                    </td>
                    <td class="right" style="white-space: nowrap">
                        @php($quantityParts = array_filter(['<span class="units">'.e($quantity($line['units'])).'u.</span>', $line['packs'] !== null ? '<span class="pack-units">'.e($quantity($line['packs'])).'pks.</span>' : null, $line['cartons'] !== null ? '<span class="pack-units">'.e($quantity($line['cartons'])).'C.</span>' : null]))
                        {!! implode('<span class="split">&nbsp;|&nbsp;</span>', $quantityParts) !!}
                    </td>
                    <td class="right" style="white-space: nowrap">{{ $money($line['currency'], $line['unitCost']) }}</td>
                    <td class="right amount">{{ $money($line['currency'], $line['amount']) }}</td>
                </tr>
            @endforeach
        @endforeach
        </tbody>
    </table>
    <table class="totals">
        @foreach($document['totals'] as $currencyCode => $total)
            <tr>
                <td class="legend">@if($loop->first){{ __('u. = Units; pks. = Packs; C. = Cartons;') }}@endif</td>
                <td class="label right">{{ __('Total items') }}</td>
                <td class="value right">{{ $money($currencyCode, $total) }}</td>
            </tr>
        @endforeach
    </table>
@endforeach
</body>
</html>
