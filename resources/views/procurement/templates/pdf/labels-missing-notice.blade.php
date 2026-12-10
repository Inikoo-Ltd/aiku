{{--
    * Author: Raul Perusquia <raul@inikoo.com>
    * Created on: 2026-12-09, Kuala Lumpur, Malaysia
    * Copyright: 2026
--}}
<div style="font-family: sans-serif; font-size: 9pt;@if($separated) border-top: 0.3mm solid #000; margin-top: 4mm; padding-top: 4mm;@endif">
    @if($printed)
        <div style="font-size: 11pt; font-weight: bold; margin-bottom: 2mm;">{{ __('Products with labels on the next pages: :count', ['count' => $printed]) }}</div>
    @endif
    <div style="font-size: 11pt; font-weight: bold; margin-bottom: 1mm;">{{ __('No labels for these products:') }}</div>
    <table style="width: 100%; border-collapse: collapse; font-family: sans-serif; font-size: 9pt;">
        @foreach($skipped as $item)
            <tr>
                <td style="font-weight: bold; padding: 0.5mm 2mm 0.5mm 0; white-space: nowrap; vertical-align: top;">{{ $item['code'] }}</td>
                <td style="padding: 0.5mm 0; vertical-align: top;">{{ __($item['skipped']) }}</td>
            </tr>
        @endforeach
    </table>
</div>
