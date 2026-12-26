<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}">
<head>
    <meta charset="utf-8">
    <title>{{ __('ui.billing.revenue.title') }}</title>
    <style>
        body { font-family: 'DejaVu Sans', sans-serif; font-size: 11px; color: #000; background: #fff; }
        h1 { font-size: 20px; margin: 0 0 4px; }
        h2 { font-size: 14px; margin: 24px 0 8px; }
        p { margin: 0 0 6px; }
        table { width: 100%; border-collapse: collapse; }
        th, td { border: 1px solid #000; padding: 5px 7px; text-align: left; }
        th { background: #eee; }
        td.num, th.num { text-align: right; }
    </style>
</head>
<body>
    <h1>{{ __('ui.billing.revenue.title') }}</h1>
    <p>{{ __('ui.billing.revenue.generated_on', ['date' => $generatedOn]) }}</p>

    <table>
        <tbody>
            @foreach ($figures as $figure)
                <tr>
                    <th>{{ $figure['label'] }}</th>
                    <td class="num">{{ $figure['value'] }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <h2>{{ __('ui.billing.revenue.movement_chart_title') }}</h2>
    @if ($months === [])
        <p>{{ __('ui.billing.revenue.empty') }}</p>
    @else
        <table>
            <thead>
                <tr>
                    <th>{{ __('ui.billing.revenue.month') }}</th>
                    <th class="num">{{ __('ui.billing.revenue.series.mrr') }}</th>
                    <th class="num">{{ __('ui.billing.revenue.series.new') }}</th>
                    <th class="num">{{ __('ui.billing.revenue.series.expansion') }}</th>
                    <th class="num">{{ __('ui.billing.revenue.series.contraction') }}</th>
                    <th class="num">{{ __('ui.billing.revenue.series.churned') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($months as $month)
                    <tr>
                        <td>{{ $month['month'] }}</td>
                        <td class="num">{{ $month['mrr'] }}</td>
                        <td class="num">{{ $month['new'] }}</td>
                        <td class="num">{{ $month['expansion'] }}</td>
                        <td class="num">{{ $month['contraction'] }}</td>
                        <td class="num">{{ $month['churned'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <h2>{{ __('ui.billing.revenue.definitions_title') }}</h2>
    <p>{{ __('ui.billing.revenue.definition_mrr') }}</p>
    <p>{{ __('ui.billing.revenue.definition_excluded') }}</p>
    <p>{{ __('ui.billing.revenue.definition_churn') }}</p>
    <p>{{ __('ui.billing.revenue.definition_movement') }}</p>
</body>
</html>
