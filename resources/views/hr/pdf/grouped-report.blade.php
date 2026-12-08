<html>
<head>
    <style>
        body { font-family: sans-serif; font-size: 8pt; color: #1f2937; }
        h1 { font-size: 13pt; font-weight: normal; margin: 0 0 2px 0; }
        .sub { color: #6b7280; font-size: 8.5pt; margin-bottom: 8px; }
        table { border-collapse: collapse; width: 100%; }
        th { font-weight: normal; text-align: left; color: #6b7280; padding: 3px 4px; border-bottom: 0.2mm solid #d1d5db; }
        td { padding: 3px 4px; border-bottom: 0.1mm solid #f3f4f6; }
        .right { text-align: right; }
        tr.group td { font-size: 9.5pt; padding-top: 10px; border-bottom: 0.2mm solid #9ca3af; }
        tr.total td { color: #374151; border-bottom: none; font-weight: bold; }
        tr.grand td { font-size: 9.5pt; font-weight: bold; border-top: 0.3mm solid #374151; padding-top: 6px; }
    </style>
</head>
<body>
<h1>{{ $title }}</h1>
<div class="sub">{{ $subtitle }} · {{ __('Grouped by') }} {{ strtolower($report['group_label']) }}</div>
@php($columns = $report['columns'])
@php($format = fn ($column, $value) => isset($column['decimals']) && $value !== '' ? number_format((float) $value, $column['decimals']) : $value)
<table>
    <thead>
    <tr>
        @foreach ($columns as $column)
            <th class="{{ ($column['align'] ?? '') === 'right' ? 'right' : '' }}">{{ $column['label'] }}</th>
        @endforeach
    </tr>
    </thead>
    <tbody>
    @forelse ($report['groups'] as $group)
        <tr class="group"><td colspan="{{ count($columns) }}">{{ $group['label'] }}</td></tr>
        @foreach ($group['rows'] as $row)
            <tr>
                @foreach ($columns as $column)
                    <td class="{{ ($column['align'] ?? '') === 'right' ? 'right' : '' }}">{{ $format($column, $row[$column['key']] ?? '') }}</td>
                @endforeach
            </tr>
        @endforeach
        <tr class="total">
            @foreach ($columns as $index => $column)
                <td class="{{ ($column['align'] ?? '') === 'right' ? 'right' : '' }}">{{ $index === 0 ? __('Total').' ('.$group['count'].')' : (isset($group['totals'][$column['key']]) ? $format($column, $group['totals'][$column['key']]) : '') }}</td>
            @endforeach
        </tr>
    @empty
        <tr><td colspan="{{ count($columns) }}">{{ __('Nothing in this period') }}</td></tr>
    @endforelse
    @if ($report['count'])
        <tr class="grand">
            @foreach ($columns as $index => $column)
                <td class="{{ ($column['align'] ?? '') === 'right' ? 'right' : '' }}">{{ $index === 0 ? __('Grand total').' ('.$report['count'].')' : (isset($report['totals'][$column['key']]) ? $format($column, $report['totals'][$column['key']]) : '') }}</td>
            @endforeach
        </tr>
    @endif
    </tbody>
</table>
</body>
</html>
