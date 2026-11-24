@use('App\Support\PrintFormat')
{{-- Weekly plan, maintenance: visits planned this week, and open requests without a visit date. --}}
@include('print.weekly-plan.head', ['section' => 'maintenance'])

<table class="log route plan">
    <colgroup>
        <col style="width: 15%">
        <col style="width: 21%">
        <col style="width: 13%">
        <col style="width: 35%">
        <col style="width: 16%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.weekly_plan.date') }}</th>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.weekly_plan.area') }}</th>
            <th>{{ __('print.weekly_plan.details') }}</th>
            <th>{{ __('print.weekly_plan.handled_by') }}</th>
        </tr>
    </thead>
    @foreach (['scheduled' => 'print.weekly_plan.visits', 'unscheduled' => 'print.weekly_plan.unscheduled'] as $group => $label)
        @if ($content[$group] !== [])
            <tbody>
                <tr class="group"><th colspan="5">{{ __($label) }}</th></tr>
                @foreach ($content[$group] as $request)
                    <tr>
                        <td class="num-cell">
                            @if ($request['visit_on'])
                                <div>{{ PrintFormat::weekday($request['visit_on']) }}</div>
                                <span class="num">{{ PrintFormat::isoDate($request['visit_on']) }}</span>
                            @else
                                <span class="line-sub">{{ __('print.weekly_plan.requested_on') }}</span>
                                <div><span class="num">{{ PrintFormat::isoDate($request['requested_on']) }}</span></div>
                            @endif
                        </td>
                        <td>
                            <b><bdi>{{ $request['customer'] }}</bdi></b>
                            @if ($request['phone'])
                                <div><span class="num">{{ $request['phone'] }}</span></div>
                            @endif
                        </td>
                        <td><bdi>{{ $request['area'] }}</bdi></td>
                        <td class="pre-line"><bdi>{{ $request['details'] }}</bdi></td>
                        <td><bdi>{{ $request['handled_by'] }}</bdi></td>
                    </tr>
                @endforeach
            </tbody>
        @endif
    @endforeach
    @if ($content['scheduled'] === [] && $content['unscheduled'] === [])
        <tbody>
            <tr><td colspan="5">{{ __('print.weekly_plan.empty') }}</td></tr>
        </tbody>
    @endif
</table>
