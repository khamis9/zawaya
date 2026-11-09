@use('App\Enums\LivingRoomSize')

{{-- One or two orders on an A4 page; a single order takes the top half. --}}
<div class="halves">
    @foreach ($orders as $order)
        <article @class(['half', 'full-page' => $fullPage])>
            @includeWhen($order->cancelled_at, 'print.partials.watermark', ['text' => __('print.cancelled_order')])
            @include('print.production-order.partials.head', ['order' => $order, 'sizes' => LivingRoomSize::cases()])

            <div class="half-body">
                <div class="details">
                    @if ($order->details)
                        <p class="pre-line"><bdi>{{ $order->details }}</bdi></p>
                    @endif
                    @if ($photos)
                        @include('print.production-order.partials.photos', ['media' => $order->getMedia('images')])
                    @endif
                </div>
                <div class="half-sizes">
                    <div class="size-grid">
                        @foreach (LivingRoomSize::cases() as $size)
                            <div class="size-quantity"><span class="num">{{ $order->items->firstWhere('size_type', $size)?->quantity }}</span></div>
                        @endforeach
                    </div>
                </div>
            </div>
        </article>
    @endforeach
</div>
