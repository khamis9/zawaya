@use('App\Support\PrintFormat')
{{-- Weekly plan, warehouse: customer orders received and waiting for delivery. --}}
@include('print.weekly-plan.head', ['section' => 'warehouse'])

<table class="log route plan">
    <colgroup>
        <col style="width: 7%">
        <col style="width: 19%">
        <col style="width: 12%">
        <col style="width: 34%">
        <col style="width: 14%">
        <col style="width: 14%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.order_number') }}</th>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.weekly_plan.area') }}</th>
            <th>{{ __('print.goods') }}</th>
            <th>{{ __('print.weekly_plan.received_on') }}</th>
            <th>{{ __('print.weekly_plan.delivery_date') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($content['orders'] as $order)
            <tr>
                <td class="num-cell"><span class="num">{{ $order['number'] }}</span></td>
                <td><b><bdi>{{ $order['customer'] }}</bdi></b></td>
                <td><bdi>{{ $order['area'] }}</bdi></td>
                <td>
                    @if (! empty($order['label']))
                        <b><bdi>{{ $order['label'] }}</bdi></b>
                    @endif
                    @if (! empty($order['ready']))
                        <div class="line-sub">{{ __('print.ready_for_delivery') }}</div>
                    @endif
                    @include('print.partials.goods', ['lines' => $order['goods']])
                </td>
                <td class="num-cell"><span class="num">{{ PrintFormat::isoDate($order['received_on']) }}</span></td>
                <td class="num-cell"><span class="num">{{ PrintFormat::isoDate($order['delivery_date']) }}</span></td>
            </tr>
        @empty
            <tr><td colspan="6">{{ __('print.weekly_plan.empty') }}</td></tr>
        @endforelse
    </tbody>
</table>
