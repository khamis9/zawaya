@use('App\Support\PrintFormat')
{{-- Weekly plan, suppliers: goods expected this week, and late ones. --}}
@include('print.weekly-plan.head', ['section' => 'suppliers'])

<table class="log route plan">
    <colgroup>
        <col style="width: 7%">
        <col style="width: 17%">
        <col style="width: 17%">
        <col style="width: 31%">
        <col style="width: 14%">
        <col style="width: 14%">
    </colgroup>
    <thead>
        <tr>
            <th>#</th>
            <th>{{ __('print.weekly_plan.supplier') }}</th>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.weekly_plan.items') }}</th>
            <th>{{ __('print.weekly_plan.expected_on') }}</th>
            <th>{{ __('print.weekly_plan.total') }}</th>
        </tr>
    </thead>
    @foreach (['overdue' => 'print.weekly_plan.overdue', 'expected' => 'print.weekly_plan.this_week'] as $group => $label)
        @if ($content[$group] !== [])
            <tbody>
                <tr class="group"><th colspan="6">{{ __($label) }}</th></tr>
                @foreach ($content[$group] as $order)
                    <tr>
                        <td class="num-cell"><span class="num">#{{ $order['id'] }}</span></td>
                        <td>
                            <b><bdi>{{ $order['supplier'] }}</bdi></b>
                            @if ($order['voucher_number'])
                                <div class="line-sub">{{ __('print.weekly_plan.voucher') }}: <span class="num">{{ $order['voucher_number'] }}</span></div>
                            @endif
                        </td>
                        <td>
                            <bdi>{{ $order['customer'] }}</bdi>
                            @if ($order['preform_number'])
                                <div class="line-sub">{{ __('print.order_number') }} <span class="num">{{ $order['preform_number'] }}</span></div>
                            @endif
                        </td>
                        <td>
                            @foreach ($order['items'] as $item)
                                <div class="goods"><bdi>{{ $item }}</bdi></div>
                            @endforeach
                        </td>
                        <td class="num-cell"><span class="num">{{ PrintFormat::isoDate($order['expected_on']) }}</span></td>
                        <td class="price"><span class="num">{{ PrintFormat::money($order['total']) }}</span></td>
                    </tr>
                @endforeach
            </tbody>
        @endif
    @endforeach
    @if ($content['overdue'] === [] && $content['expected'] === [])
        <tbody>
            <tr><td colspan="6">{{ __('print.weekly_plan.empty') }}</td></tr>
        </tbody>
    @endif
</table>
