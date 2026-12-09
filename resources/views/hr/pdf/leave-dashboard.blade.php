<html>
<head>
    <style>
        body { font-family: sans-serif; font-size: 7pt; color: #1f2937; }
        h1 { font-size: 13pt; font-weight: normal; margin: 0 0 4px 0; }
        .sub { color: #6b7280; font-size: 8pt; margin-bottom: 6px; }
        table { border-collapse: separate; border-spacing: 1px; width: 100%; }
        th { font-weight: normal; text-align: center; padding: 1px 0; color: #374151; }
        td { height: 16px; text-align: center; padding: 0; }
        td.name { text-align: left; padding: 0 4px; white-space: nowrap; background: #f3f4f6; }
        td.dept { text-align: left; padding: 0 4px; white-space: nowrap; color: #6b7280; background: #f3f4f6; }
        td.day { background: #f3f4f6; }
        td.weekend { background: #b3b3b3; color: #e5e7eb; }
        td.holiday { background: #fecaca; }
        td.leave { font-size: 6.5pt; }
        .legend span { display: inline-block; margin-right: 10px; }
        .swatch { display: inline-block; width: 8px; height: 8px; }
    </style>
</head>
<body>
<h1>{{ $grid['title'] }}</h1>
<div class="sub">{{ __(count($grid['rows']) === 1 ? ':count employee' : ':count employees', ['count' => count($grid['rows'])]) }}@if ($department) · {{ __('Department') }}: {{ __($department) }}@endif</div>
<table>
    <thead>
    <tr>
        <th width="18%"></th>
        <th width="12%"></th>
        @foreach ($grid['days'] as $day)
            <th width="{{ round(70 / count($grid['days']), 2) }}%">@if ($day['is_today'])<b>{{ $day['day'] }}</b><span style="color: #4f46e5;">&bull;</span>@else{{ $day['day'] }}@endif<br>{{ $day['weekday'] }}</th>
        @endforeach
    </tr>
    </thead>
    <tbody>
    @foreach ($grid['rows'] as $row)
        <tr>
            <td class="name">{{ $surnameFirst ? $row['surname_first'] : $row['name'] }}</td>
            <td class="dept">{{ $row['department'] }}</td>
            @foreach ($row['cells'] as $cell)
                @if ($cell['kind'] === 'leave')
                    <td class="leave" colspan="{{ $cell['span'] }}" style="background: {{ $cell['leave']['color'] }}; color: {{ $cell['leave']['text_color'] }};">{{ $cell['span'] >= 4 ? $cell['leave']['type_label'] : $cell['leave']['code'] }}{{ $cell['leave']['status'] === 'pending' ? '?' : '' }}</td>
                @elseif ($cell['kind'] === 'weekend')
                    <td class="weekend">&times;</td>
                @elseif ($cell['kind'] === 'holiday')
                    <td class="holiday"></td>
                @else
                    <td class="day"></td>
                @endif
            @endforeach
        </tr>
    @endforeach
    </tbody>
</table>
<div class="legend" style="margin-top: 8px;">
    @foreach ($grid['legend'] as $item)
        <span><span class="swatch" style="background: {{ $item['color'] }}; border: 0.1mm solid #9ca3af;"></span> {{ $item['code'] }} {{ $item['label'] }}</span>
    @endforeach
    <span><span class="swatch" style="background: #fecaca;"></span> {{ __('Public holiday') }}</span>
    <span>? {{ __('Pending approval') }}</span>
</div>
</body>
</html>
