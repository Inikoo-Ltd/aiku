{{--
* Author Louis Perez
* Created on 23-09-2026-11h-34m
* GitHub: https://github.com/louis-perez
* Copyright 2026
--}}

{{--
    A4 sheet of unit labels, laid out by absolute position so every cell lands on the die cut of the
    stock rather than wherever the flow of the page happens to push it. A sheet whose labels lie on
    their side keeps the page upright and turns each label a quarter turn instead.
--}}

@php
    $mm = fn ($value) => number_format($value, 2, '.', '').'mm';
@endphp

@foreach ($cells as $cell)
    <div style="position: absolute; left: {{ $mm($cell['left']) }}; top: {{ $mm($cell['top']) }};@if ($isRotated ?? false) rotate: 90;@endif width: {{ $mm($cellWidth - 2 * $cellPadding) }}; height: {{ $mm($cellHeight - $cellTopPadding - $cellBottomPadding) }}; margin: 0; padding: {{ $mm($cellTopPadding) }} {{ $mm($cellPadding) }} {{ $mm($cellBottomPadding) }}; overflow: hidden;@if ($cutGuides) border: 0.1mm dashed #b0b0b0;@endif">
        @include('labels.templates.pdf.org_stock.'.$level.'_body')
    </div>
@endforeach
