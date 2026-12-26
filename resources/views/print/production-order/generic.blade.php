@use('App\Support\PrintFormat')
@php
    $media = $photos ? $order->getMedia('images')->concat($order->items->flatMap->getMedia('images')) : collect();
@endphp

@includeWhen($order->cancelled_at, 'print.partials.watermark', ['text' => __('print.cancelled_order')])
@include('print.production-order.partials.head', ['order' => $order])

<table class="pieces" style="margin-block-start: -0.5pt">
    <colgroup>
        <col style="width: 34%">
        <col style="width: 12%">
        <col style="width: 18%">
        <col style="width: 36%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.piece') }}</th>
            <th>{{ __('print.quantity') }}</th>
            <th>{{ __('print.measurements_cm') }}</th>
            <th>{{ __('print.notes') }}</th>
        </tr>
    </thead>
    <tbody>
        @foreach ($order->items as $item)
            <tr>
                <td><bdi>{{ $item->name }}</bdi></td>
                <td><span class="num">{{ $item->quantity }}</span></td>
                <td><span class="num">{{ PrintFormat::measurements($item->length_cm, $item->depth_cm) }}</span></td>
                <td class="pre-line"><bdi>{{ $item->notes }}</bdi></td>
            </tr>
        @endforeach
    </tbody>
</table>

@if ($order->details || $order->remarks || $media->isNotEmpty())
    <div class="details after-table">
        <p class="heading-small">{{ __('print.details') }}</p>
        @if ($order->details)
            <p class="pre-line"><bdi>{{ $order->details }}</bdi></p>
        @endif
        @if ($order->remarks)
            <p class="heading-small">{{ __('print.notes') }}</p>
            <p class="pre-line"><bdi>{{ $order->remarks }}</bdi></p>
        @endif
        @include('print.production-order.partials.photos', ['media' => $media])
    </div>
@endif
