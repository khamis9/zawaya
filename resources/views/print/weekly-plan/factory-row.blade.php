@use('App\Support\PrintFormat')
<tr>
    <td class="num-cell">
        <span class="num">{{ $order['preform_number'] }}</span>
        @if ($withDate)
            <div class="line-sub"><span class="num">{{ PrintFormat::isoDate($order['delivery_date']) }}</span></div>
        @endif
    </td>
    <td>
        <b><bdi>{{ $order['model_name'] }}</bdi></b>
        <div class="line-sub">{{ __('production_orders.types.'.$order['type']) }}</div>
    </td>
    <td><bdi>{{ $order['color'] }}</bdi></td>
    <td>
        @foreach ($order['items'] as $item)
            <div class="goods">
                <span class="num">{{ $item['quantity'] }} ×</span>
                <bdi>{{ $item['size'] !== null ? app(\App\Support\CatalogLists::class)->sizeName($item['size']) : $item['name'] }}</bdi>
                @if ($item['notes'])
                    <span class="line-sub">(<bdi>{{ $item['notes'] }}</bdi>)</span>
                @endif
            </div>
        @endforeach
        @if ($order['details'])
            <div class="line-sub pre-line"><bdi>{{ $order['details'] }}</bdi></div>
        @endif
    </td>
    <td>
        <bdi>{{ $order['customer'] }}</bdi>
        @if ($order['area'])
            <div class="line-sub"><bdi>{{ $order['area'] }}</bdi></div>
        @endif
    </td>
    <td class="num-cell">
        {{ $order['sent'] ? __('print.weekly_plan.state_sent') : __('print.weekly_plan.state_draft') }}
        @if ($order['updated_after_sending'])
            <div class="line-sub">{{ __('print.weekly_plan.state_updated') }}</div>
        @endif
        @if ($order['needs_review'] ?? false)
            <div class="line-sub">{{ __('print.weekly_plan.state_review') }}</div>
        @endif
    </td>
</tr>
