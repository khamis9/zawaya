@use('App\Support\PrintFormat')
{{-- Weekly plan, factory section: what to finish this week, by delivery day. No prices. --}}
@include('print.weekly-plan.head', ['section' => 'factory'])

@php
    $days = array_values(array_filter($content['days'], fn (array $day): bool => $day['orders'] !== []));
@endphp

<table class="log route plan">
    <colgroup>
        <col style="width: 9%">
        <col style="width: 20%">
        <col style="width: 13%">
        <col style="width: 30%">
        <col style="width: 14%">
        <col style="width: 14%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.order_number') }}</th>
            <th>{{ __('print.weekly_plan.model') }}</th>
            <th>{{ __('print.weekly_plan.color') }}</th>
            <th>{{ __('print.weekly_plan.quantities') }}</th>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.weekly_plan.state') }}</th>
        </tr>
    </thead>
    @if ($content['overdue'] !== [])
        <tbody>
            <tr class="group"><th colspan="6">{{ __('print.weekly_plan.overdue') }}</th></tr>
            @foreach ($content['overdue'] as $order)
                @include('print.weekly-plan.factory-row', ['order' => $order, 'withDate' => true])
            @endforeach
        </tbody>
    @endif
    @foreach ($days as $day)
        <tbody>
            <tr class="group">
                <th colspan="6">{{ PrintFormat::weekday($day['date']) }} <span class="num">{{ PrintFormat::isoDate($day['date']) }}</span></th>
            </tr>
            @foreach ($day['orders'] as $order)
                @include('print.weekly-plan.factory-row', ['order' => $order, 'withDate' => false])
            @endforeach
        </tbody>
    @endforeach
    @if ($days === [] && $content['overdue'] === [])
        <tbody>
            <tr><td colspan="6">{{ __('print.weekly_plan.empty') }}</td></tr>
        </tbody>
    @endif
</table>
