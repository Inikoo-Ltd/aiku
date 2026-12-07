{{--
    * Author: Vika Aqordi
    * Created on: 2026-12-07 10:26
    * Github: https://github.com/aqordeon
    * Copyright: 2026
--}}
<div style="font-family: sans-serif; text-align: center; border: 1.2mm solid #000; padding: 2mm;">
    <div style="font-size: 26pt; font-weight: bold; letter-spacing: 1pt;">{{ mb_strtoupper(__('Replacement')) }}</div>
    @if($isFree)
        <div style="font-size: 14pt; font-weight: bold;">{{ mb_strtoupper(__('Free')) }}</div>
    @endif
    <div style="font-size: 12pt; margin-top: 1mm;">{{ $code }}</div>
    @if($originalOrder)
        <div style="font-size: 9pt; margin-top: 1mm;">{{ __('Replaces damaged goods of :reference', ['reference' => $originalOrder]) }}</div>
    @endif
</div>
