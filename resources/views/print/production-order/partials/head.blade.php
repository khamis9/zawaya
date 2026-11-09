@use('App\Support\PrintFormat')
@php
    $preform = $order->preform;
    $hasMarks = $order->cancelled_at || $order->updated_after_sending_at || $order->sent_at === null;
@endphp

<table class="form">
    <colgroup>
        <col style="width: 13%">
        <col style="width: 20%">
        <col style="width: 13%">
        <col style="width: 20%">
        <col style="width: 14%">
        <col style="width: 20%">
    </colgroup>
    <tr>
        <th colspan="6" class="form-title">{{ __('print.production_order_title') }}</th>
    </tr>
    @if ($hasMarks)
        <tr>
            <td colspan="6" class="marks">@include('print.production-order.partials.marks')</td>
        </tr>
    @endif
    <tr>
        <th>{{ __('print.customer_name') }}</th>
        <td><bdi>{{ $preform->customer->name }}</bdi></td>
        <th>{{ __('print.address') }}</th>
        <td colspan="3"><bdi>{{ PrintFormat::address($preform->customer) }}</bdi></td>
    </tr>
    <tr>
        <th>{{ __('print.order_number') }}</th>
        <td><span class="num">{{ $preform->number }}</span></td>
        <th>{{ __('print.order_date') }}</th>
        <td><span class="num">{{ PrintFormat::date($preform->order_date) }}</span></td>
        <th>{{ __('print.receipt_date') }}</th>
        <td><span class="num">{{ PrintFormat::date($preform->delivery_date) }}</span></td>
    </tr>
    <tr>
        <th>{{ __('print.model_name') }}</th>
        <td><bdi>{{ $order->model_name }}</bdi></td>
        <th>{{ __('print.furniture_color') }}</th>
        @isset($sizes)
            <td><bdi>{{ $order->color }}</bdi></td>
            <th colspan="2" class="size-heading">
                <div class="size-grid size-labels">
                    @foreach ($sizes as $size)
                        <div>{{ __('print.sizes.'.$size->value) }}</div>
                    @endforeach
                </div>
            </th>
        @else
            <td colspan="3"><bdi>{{ $order->color }}</bdi></td>
        @endisset
    </tr>
</table>
