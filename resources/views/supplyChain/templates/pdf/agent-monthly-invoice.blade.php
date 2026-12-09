<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>{{ $type->labels()[$type->value] }} {{ __("invoice") }} {{ $month->format('F Y') }}</title>
    <style>
        @page {
            margin-top: 12mm;
            margin-bottom: 20mm;
            margin-left: 14mm;
            margin-right: 14mm;
            margin-footer: 8mm;
            footer: invoiceFooter;
        }
        body { font-family: sans-serif; font-size: 9pt; color: #222; }
        td { vertical-align: top; }
        .muted { color: #777; }
        .label { color: #777; font-size: 7.5pt; text-transform: uppercase; letter-spacing: 0.5pt; }
        .num { text-align: right; white-space: nowrap; }

        .company-name { font-size: 16pt; font-weight: bold; color: #111; }
        .company-details { font-size: 8.5pt; color: #555; line-height: 1.4; }
        .document-title { font-size: 17pt; white-space: nowrap; font-weight: bold; color: #111; text-align: right; text-transform: uppercase; letter-spacing: 1pt; }

        table.meta { border-collapse: collapse; margin-top: 6px; }
        table.meta td { padding: 3px 0 3px 14px; font-size: 9pt; }
        table.meta td.meta-label { color: #777; text-align: right; }
        table.meta td.meta-value { font-weight: bold; text-align: right; }

        .rule { border-top: 0.6mm solid #222; margin: 14px 0 16px; }

        table.parties { width: 100%; border-collapse: separate; border-spacing: 0; }
        table.parties td.party { width: 49%; border: 0.2mm solid #ccc; padding: 10px 12px; background-color: #fafafa; line-height: 1.45; }
        table.parties td.gap { width: 2%; }
        .party-name { font-size: 11pt; font-weight: bold; margin: 3px 0 2px; }

        table.items { width: 100%; border-collapse: collapse; margin-top: 20px; }
        table.items thead td { background-color: #222; color: #fff; font-size: 7.5pt; font-weight: bold; text-transform: uppercase; letter-spacing: 0.5pt; padding: 7px 8px; }
        table.items tbody td { border-bottom: 0.2mm solid #e2e2e2; padding: 6px 8px; }
        table.items tr.supplier td { background-color: #f1f1f1; font-weight: bold; border-bottom: 0.2mm solid #ccc; padding-top: 8px; }
        table.items tr.subtotal td { font-weight: bold; border-bottom: 0.4mm solid #999; }

        table.summary { width: 50%; border-collapse: collapse; margin-top: 18px; }
        table.summary td { padding: 6px 10px; border-bottom: 0.2mm solid #e2e2e2; }
        table.summary tr.exchange td { color: #777; font-size: 8pt; }
        table.summary tr.missing td { color: #b00020; font-weight: bold; }
        table.summary tr.due td { background-color: #222; color: #fff; font-size: 11pt; font-weight: bold; border-bottom: none; }

        h3 { font-size: 10pt; margin: 22px 0 0; }
        .note { margin-top: 26px; padding: 12px 14px; border-left: 1.2mm solid #222; background-color: #f4f4f4; font-size: 10.5pt; }
        .footer { border-top: 0.2mm solid #ccc; padding-top: 5px; font-size: 7.5pt; color: #777; }
    </style>
</head>
<body>
    @php
        $isCommission = $type === \App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyInvoiceTypeEnum::COMMISSION;
        $isCombined   = $type === \App\Enums\SupplyChain\AgentMonthlyInvoice\AgentMonthlyInvoiceTypeEnum::COMBINED;
        $commissionMonth = $isCombined && $invoice ? \Carbon\Carbon::parse($invoice->data['commission_month']) : $month;
        $commissionUpTo  = \Carbon\Carbon::parse($invoice?->data['up_to'] ?? $commissionMonth->copy()->endOfMonth());
        $money = function (string $currencyCode, float $amount) use ($currencySymbols): string {
            $symbol = $currencySymbols[$currencyCode] ?? $currencyCode;

            return $symbol.(preg_match('/^\p{L}+$/u', $symbol) ? ' ' : '').number_format($amount, 2);
        };
        $percentage = fn (float $value): string => rtrim(rtrim(number_format($value, 2), '0'), '.').'%';
        $amountDue = $invoice
            ? (float) $invoice->amount
            : ($converted['commission'] ?? null);
        $commissionDue   = $isCombined ? (float) ($invoice?->data['commission_amount'] ?? 0) : $amountDue;
        $commissionLabel = $isCombined ? __("Commission") : __("Amount due");
        $retainerNote    = $retainer ? __(":share% of the monthly retainer of :total, your share of the goods shipped :from to :to (:goods of :goodsTotal)", [
            'share'      => round($retainer['share'] * 100, 2),
            'total'      => $money($currencyCode, (float) $retainer['total']),
            'from'       => \Carbon\Carbon::parse($retainer['from'])->format('M Y'),
            'to'         => \Carbon\Carbon::parse($retainer['to'])->format('M Y'),
            'goods'      => $money($currencyCode, (float) $retainer['goods']),
            'goodsTotal' => $money($currencyCode, (float) $retainer['goods_total']),
        ]) : null;
    @endphp

    <htmlpagefooter name="invoiceFooter">
        <table width="100%" class="footer">
            <tr>
                <td>
                    {{ $organisation->name }}
                    @if($organisation->address) · {{ str_replace("\n", ', ', $organisation->address->formatted_address) }}@endif
                </td>
                <td class="num">{{ __("Page") }} {PAGENO} / {nbpg}</td>
            </tr>
        </table>
    </htmlpagefooter>

    <table width="100%">
        <tr>
            <td width="55%">
                <div class="company-name">{{ $organisation->name }}</div>
                <div class="company-details">
                    {!! nl2br(e($organisation->address?->formatted_address)) !!}
                    @if($organisation->phone)<br>{{ __("Tel") }}: {{ $organisation->phone }}@endif
                    @if($organisation->email)<br>{{ $organisation->email }}@endif
                </div>
            </td>
            <td width="45%" class="num">
                <div class="document-title">{{ $type->labels()[$type->value] }} {{ __("invoice") }}</div>
                <table class="meta" align="right">
                    @if($invoice)
                        <tr>
                            <td class="meta-label">{{ __("Invoice") }}</td>
                            <td class="meta-value">{{ $invoice->reference }}</td>
                        </tr>
                    @endif
                    <tr>
                        <td class="meta-label">{{ __("Date") }}</td>
                        <td class="meta-value">{{ ($invoice?->updated_at ?? now())->format('j M Y') }}</td>
                    </tr>
                    <tr>
                        <td class="meta-label">{{ __("Period") }}</td>
                        <td class="meta-value">{{ $month->format('F Y') }}</td>
                    </tr>
                </table>
            </td>
        </tr>
    </table>

    <div class="rule"></div>

    <table class="parties">
        <tr>
            <td class="party">
                <div class="label">{{ __("To") }}</div>
                <div class="party-name">{{ $billedOrganisation?->name }}</div>
                {!! nl2br(e($billedOrganisation?->address?->formatted_address)) !!}
                @if($billedOrganisation?->phone)<br>{{ __("Tel") }}: {{ $billedOrganisation?->phone }}@endif
                @if($billedOrganisation?->email)<br>{{ $billedOrganisation?->email }}@endif
            </td>
            <td class="gap"></td>
            <td class="party">
                <div class="label">{{ __("Covering") }}</div>
                @if($isCombined)
                    <div class="party-name">{{ __("Commission and retainer") }}</div>
                    {{ __("Commission up to :date", ['date' => $commissionUpTo->format('j M Y')]) }} · {{ __("Retainer") }} {{ $month->format('F Y') }}
                @else
                    @if($isCommission)
                        <div class="party-name">{{ __("Purchase orders dispatched") }}</div>
                        {{ __("Up to :date, not invoiced before", ['date' => $commissionUpTo->format('j M Y')]) }}
                    @else
                        <div class="party-name">{{ __("Monthly retainer") }}</div>
                        {{ $month->copy()->startOfMonth()->format('j M Y') }} – {{ $month->copy()->endOfMonth()->format('j M Y') }}
                    @endif
                @endif
                <br><br>
                <div class="label">{{ __("Amount due") }}</div>
                <div class="party-name">{{ $amountDue !== null ? $money($currencyCode, $amountDue) : '—' }}</div>
            </td>
        </tr>
    </table>

    @if($isCombined)
        <table class="items">
            <thead>
                <tr>
                    <td width="80%">{{ __("Description") }}</td>
                    <td width="20%" class="num">{{ __("Amount") }}</td>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>{{ __("Commission") }} · {{ $commissionMonth->format('F Y') }}</td>
                    <td class="num">{{ $money($currencyCode, $commissionDue) }}</td>
                </tr>
                <tr>
                    <td>
                        {{ __("Monthly retainer") }} · {{ $month->format('F Y') }}
                        @if($retainerNote)<br><span style="color: #666; font-size: 8pt">{{ $retainerNote }}</span>@endif
                    </td>
                    <td class="num">{{ $money($currencyCode, (float) ($invoice?->data['retainer_amount'] ?? 0)) }}</td>
                </tr>
            </tbody>
        </table>
        <table class="summary" align="right">
            <tr class="due">
                <td>{{ __("Amount due") }}</td>
                <td class="num">{{ $money($currencyCode, (float) $invoice?->amount) }}</td>
            </tr>
        </table>
        <div style="clear: both"></div>
        <h3>{{ __("Commission details") }} · {{ __("up to :date", ['date' => $commissionUpTo->format('j M Y')]) }}</h3>
    @endif

    @if(($isCommission || $isCombined) && $commission)
        <table class="items">
            <thead>
                <tr>
                    <td width="26%">{{ __("Purchase order") }}</td>
                    <td width="22%">{{ __("Organisation") }}</td>
                    <td width="12%">{{ __("Dispatched") }}</td>
                    <td width="16%" class="num">{{ __("Products") }}</td>
                    <td width="8%" class="num">{{ __("Rate") }}</td>
                    <td width="16%" class="num">{{ __("Commission") }}</td>
                </tr>
            </thead>
            <tbody>
                @forelse($commission['suppliers'] as $supplier)
                    <tr class="supplier">
                        <td colspan="6">{{ $supplier['code'] }} · {{ $supplier['name'] }} <span class="muted">({{ $supplier['currency_code'] }})</span></td>
                    </tr>
                    @foreach($supplier['purchase_orders'] as $purchaseOrder)
                        <tr>
                            <td>{{ $purchaseOrder['reference'] }}</td>
                            <td>{{ $purchaseOrder['organisation'] }}</td>
                            <td>{{ \Carbon\Carbon::parse($purchaseOrder['shipped_at'])->format('j M Y') }}</td>
                            <td class="num">{{ $money($supplier['currency_code'], $purchaseOrder['products']) }}</td>
                            <td class="num">{{ $percentage($purchaseOrder['percentage']) }}</td>
                            <td class="num">{{ $money($supplier['currency_code'], $purchaseOrder['commission']) }}</td>
                        </tr>
                    @endforeach
                    <tr class="subtotal">
                        <td colspan="3" class="num">{{ __("Subtotal") }} {{ $supplier['code'] }}</td>
                        <td class="num">{{ $money($supplier['currency_code'], $supplier['products']) }}</td>
                        <td></td>
                        <td class="num">{{ $money($supplier['currency_code'], $supplier['commission']) }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="muted">{{ __("No purchase orders dispatched to invoice") }}</td>
                    </tr>
                @endforelse
            </tbody>
        </table>

        @if(count($commission['left_out'] ?? []))
            <p style="color: #666; font-size: 8pt">{{ trans_choice(':count order left out, its agent fee was charged on its container: :references|:count orders left out, their agent fee was charged on their containers: :references', count($commission['left_out']), ['count' => count($commission['left_out']), 'references' => implode(', ', $commission['left_out'])]) }}</p>
        @endif

        @if(count($commission['partners']))
            <h3>{{ __("By organisation") }}</h3>
            <table class="items" style="margin-top: 6px">
                <thead>
                    <tr>
                        <td width="56%">{{ __("Organisation") }}</td>
                        <td width="22%" class="num">{{ __("Products") }}</td>
                        <td width="22%" class="num">{{ __("Commission") }}</td>
                    </tr>
                </thead>
                <tbody>
                    @foreach($commission['partners'] as $partner)
                        <tr>
                            <td>{{ $partner['organisation'] }} <span class="muted">({{ $partner['currency_code'] }})</span></td>
                            <td class="num">{{ $money($partner['currency_code'], $partner['products']) }}</td>
                            <td class="num">{{ $money($partner['currency_code'], $partner['commission']) }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        @if(count($commission['totals']))
            <table class="summary" align="right">
                @foreach($commission['totals'] as $index => $total)
                    @php($line = $converted['lines'][$index] ?? null)
                    <tr>
                        <td>{{ __("Total products") }}</td>
                        <td class="num">{{ $money($total['currency_code'], $total['products']) }}</td>
                    </tr>
                    <tr>
                        <td>{{ __("Commission") }}</td>
                        <td class="num">{{ $money($total['currency_code'], $total['commission']) }}</td>
                    </tr>
                    @if($line && $total['currency_code'] !== $currencyCode)
                        <tr class="exchange">
                            <td>{{ __("Exchange rate") }} {{ \Carbon\Carbon::parse($line['exchange_date'])->format('j M Y') }}</td>
                            <td class="num">{{ $money($currencyCode, 1) }} = {{ $money($total['currency_code'], 1 / $line['exchange']) }}</td>
                        </tr>
                        <tr>
                            <td>{{ __("Commission in :currency", ['currency' => $currencyCode]) }}</td>
                            <td class="num">{{ $money($currencyCode, $line['commission']) }}</td>
                        </tr>
                    @endif
                @endforeach
                @if($commissionDue !== null)
                    <tr class="due">
                        <td>{{ $commissionLabel }}</td>
                        <td class="num">{{ $money($currencyCode, $commissionDue) }}</td>
                    </tr>
                @else
                    <tr class="missing">
                        <td colspan="2">{{ __("No exchange rate to :currency available", ['currency' => $currencyCode]) }}</td>
                    </tr>
                @endif
            </table>
        @endif
    @elseif(!$isCombined)
        <table class="items">
            <thead>
                <tr>
                    <td width="80%">{{ __("Description") }}</td>
                    <td width="20%" class="num">{{ __("Amount") }}</td>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td>
                        {{ __("Monthly retainer") }} · {{ $month->format('F Y') }}
                        @if($retainerNote)<br><span style="color: #666; font-size: 8pt">{{ $retainerNote }}</span>@endif
                    </td>
                    <td class="num">{{ $money($currencyCode, (float) $invoice?->amount) }}</td>
                </tr>
            </tbody>
        </table>
        <table class="summary" align="right">
            <tr class="due">
                <td>{{ __("Amount due") }}</td>
                <td class="num">{{ $money($currencyCode, (float) $invoice?->amount) }}</td>
            </tr>
        </table>
    @endif

</body>
</html>
