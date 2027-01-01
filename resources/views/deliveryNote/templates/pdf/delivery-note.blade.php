<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Delivery Note - {{ $deliveryNote->reference }}</title>
    <style>
        body { font-family: sans-serif; font-size: 8pt; }
        h1 { font-size: 14pt; }
        table { width: 100%; border-collapse: collapse; margin-top: 10px; }
        td, th { padding: 8px; border: 0.1mm solid #000; }
        .header, .footer { font-size: 9pt; text-align: center; }
        .items td { border: 0.1mm solid #000; }
        .items thead td { background-color: #EEEEEE; text-align: center; }
        .totals td { text-align: right; border: 0.1mm solid #000; }
        .total-row td { font-weight: bold; text-align: right; border-top: 0.3mm solid #000; }
    </style>
</head>
<body>

<!-- Header Section -->
<div class="header">
    <h1>Delivery Note</h1>
    <p>Delivery Note No: {{ $deliveryNote->reference }} | Date: {{ \Carbon\Carbon::parse($deliveryNote->date)->format('jS F, Y') }}</p>
</div>

@php
    $totalQuantity = $items->sum(fn($i) => $i->quantity_required ?? 0);
    $totalSkos     = $deliveryNote->total_skos > 0 ? $deliveryNote->total_skos : null;
    $totalUnits    = $deliveryNote->total_units > 0 ? $deliveryNote->total_units : null;
@endphp

<!-- Picker / Packer -->
@if($deliveryNote->pickerUser || $deliveryNote->packerUser)
<div style="margin-top: 10px;">
    @if($deliveryNote->pickerUser)
        <div><strong>Picked by:</strong> {{ $deliveryNote->pickerUser->contact_name }}@if($deliveryNote->picked_at) on {{ $deliveryNote->picked_at->format('jS F') }} at {{ $deliveryNote->picked_at->format('H:i') }}@endif</div>
    @endif
    @if($deliveryNote->packerUser)
        <div><strong>Packed by:</strong> {{ $deliveryNote->packerUser->contact_name }}@if($deliveryNote->packed_at) on {{ $deliveryNote->packed_at->format('jS F') }} at {{ $deliveryNote->packed_at->format('H:i') }}@endif</div>
    @endif
</div>
@endif

<!-- Company and Customer Details -->
<table>
    <tr>
        <td style="width: 50%;">
            <strong>From:</strong> <br>
            {{$deliveryNote->shop->name}} <br>
            {!! nl2br(e($shopAddress ?? 'Delivery Address')) !!}<br>
            @if($shop->phone)
            Phone: {{$shop->phone}} <br>
            @endif
            @if($shop->email)
            Email: {{$shop->email}}
            @endif
        </td>
        <td style="width: 50%;">
            <strong>To:</strong> <br>
            {{ $customer->name ?? 'Customer Name' }}<br>
            {!! nl2br(e($deliveryAddress ?? 'Delivery Address')) !!}<br>
        </td>
    </tr>
</table>

<!-- Summary Row -->
<table>
    <tr>
        @if($deliveryNote->getNumberParcels())
            <td><strong>Boxes:</strong> {{ $deliveryNote->getNumberParcels() }}</td>
        @endif
        <td><strong>Weight:</strong> {{ $deliveryNote->getBestWeight() }}</td>
        @if($totalSkos !== null)
            <td><strong>Total SKO:</strong> {{ number_format($totalSkos, 0) }}</td>
            <td><strong>Total Units:</strong> {{ number_format($totalUnits, 0) }}</td>
        @endif
    </tr>
</table>

<!-- Delivery Details -->
<table>
    <tr>
        <td><strong>Order Number:</strong> {{ $order->reference }}</td>
        <td><strong>Issued Date:</strong> {{ \Carbon\Carbon::parse($order->in_warehouse_at)->format('jS F, Y') }}</td>
    </tr>
</table>

<!-- Items Section -->
<table class="items">
    <thead>
        <tr>
            <td>Item Code</td>
            <td>Item Name</td>
            <td>Required</td>
            <td>Picked</td>
            <td>Packed</td>
        </tr>
    </thead>
    <tbody>
        @foreach ($items as $item)
        <tr>
            <td>{{ $item->orgStock->code }}</td>
            <td>{{ $item->orgStock->name }} [Pack of {{$item->orgStock->packed_in}}]
                @if($freeLineNote = \App\Actions\Dispatching\DeliveryNote\PdfPackingList::freeLineNote($item->transaction))<br><strong>{{ $freeLineNote }}</strong>@endif
                @foreach ($item->pickings->whereNotNull('batch_code_id')->groupBy('batch_code_id') as $batchPickings)
                    <br><small>{{ __('Batch') }} {{ $batchPickings->first()->batchCode->code }}@if($batchPickings->first()->batchCode->expiry_date) · {{ __('Best before') }} {{ $batchPickings->first()->batchCode->expiry_date->format('d/m/Y') }}@endif × {{ number_format($batchPickings->sum('quantity'), 0) }}</small>
                @endforeach
            </td>
            <td>{{ number_format($item->quantity_required,0) }}</td>
            <td>{{ number_format($item->quantity_picked ?? 0, 0) }}</td>
            <td>{{ number_format($item->quantity_packed ?? 0, 0) }}</td>
        </tr>
        @endforeach
    </tbody>
</table>

<!-- Footer Section -->
<div class="footer">

</div>

</body>
</html>
