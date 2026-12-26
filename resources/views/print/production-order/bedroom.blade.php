@use('App\Support\PrintFormat')
@php
    $preform = $order->preform;
    $hasMarks = $order->cancelled_at || $order->updated_after_sending_at || $order->sent_at === null;
    // With no pieces entered yet, four empty boxes, like the paper form.
    $boxes = $order->items->isEmpty() ? collect(array_fill(0, 4, null)) : $order->items;
    $rows = $boxes->chunk(2);
    $rowsClass = match (true) {
        $rows->count() <= 2 => 'rows-2',
        $rows->count() === 3 => 'rows-3',
        default => 'rows-many',
    };
    $orderMedia = $photos ? $order->getMedia('images') : collect();
@endphp

@includeWhen($order->cancelled_at, 'print.partials.watermark', ['text' => __('print.cancelled_order')])

<table class="form {{ $rowsClass }}">
    <colgroup>
        <col style="width: 15%">
        <col style="width: 18.33%">
        <col style="width: 15%">
        <col style="width: 18.33%">
        <col style="width: 15%">
        <col style="width: 18.34%">
    </colgroup>
    <thead>
        <tr>
            <th colspan="6" class="form-title">{{ __('print.bedroom_title') }}</th>
        </tr>
        @if ($hasMarks)
            <tr>
                <td colspan="6" class="marks">@include('print.production-order.partials.marks')</td>
            </tr>
        @endif
        <tr>
            <th>{{ __('print.name') }}</th>
            <td><bdi>{{ $preform->customer->name }}</bdi></td>
            <th>{{ __('print.order_number') }}</th>
            <td><span class="num">{{ $preform->number }}</span></td>
            <th>{{ __('print.order_date') }}</th>
            <td><span class="num">{{ PrintFormat::date($preform->order_date) }}</span></td>
        </tr>
        <tr>
            <th>{{ __('print.receipt_date') }}</th>
            <td><span class="num">{{ PrintFormat::date($preform->delivery_date) }}</span></td>
            <th>{{ __('print.model_name') }}</th>
            <td><bdi>{{ $order->model_name }}</bdi></td>
            <th>{{ __('print.furniture_color') }}</th>
            <td><bdi>{{ $order->color }}</bdi></td>
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            <tr>
                @foreach ($row->values()->pad(2, null) as $item)
                    <td colspan="3" class="box">
                        <div class="box-head">
                            @if ($item)
                                <span>
                                    <bdi>{{ $item->name }}</bdi>
                                    @if ($measurements = PrintFormat::measurements($item->length_cm, $item->depth_cm))
                                        <span class="num">({{ $measurements }} {{ __('print.cm') }})</span>
                                    @endif
                                </span>
                                @if ($item->quantity > 1)
                                    <span class="num">× {{ $item->quantity }}</span>
                                @endif
                            @endif
                        </div>
                        @if ($item?->notes)
                            <div class="box-body pre-line"><bdi>{{ $item->notes }}</bdi></div>
                        @endif
                        @if ($item && $photos)
                            @include('print.production-order.partials.photos', ['media' => $item->getMedia('images')])
                        @endif
                    </td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>

@if ($order->details || $order->remarks || $orderMedia->isNotEmpty())
    <div class="details after-table">
        <p class="heading-small">{{ __('print.details') }}</p>
        @if ($order->details)
            <p class="pre-line"><bdi>{{ $order->details }}</bdi></p>
        @endif
        @if ($order->remarks)
            <p class="heading-small">{{ __('print.notes') }}</p>
            <p class="pre-line"><bdi>{{ $order->remarks }}</bdi></p>
        @endif
        @include('print.production-order.partials.photos', ['media' => $orderMedia])
    </div>
@endif
