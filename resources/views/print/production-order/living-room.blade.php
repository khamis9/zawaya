@use('App\Support\CatalogLists')
@use('App\Support\PrintFormat')

{{-- One or two orders on an A4 page; a single order takes the top half. --}}
@php
    $lists = app(CatalogLists::class);
@endphp
<div class="halves">
    @foreach ($orders as $order)
        @php
            // The sizes on the order, in the order the sizes are listed; with none yet, every size on offer.
            $position = $lists->sizes()->keys()->flip();
            $sized = $order->items->whereNotNull('size_type')->sortBy(fn ($item) => $position[$item->size_type] ?? PHP_INT_MAX)->values();
            $unsized = $order->items->whereNull('size_type');
            $blank = $sized->isEmpty() && $unsized->isEmpty() ? $lists->activeSizes()->values() : collect();
            $media = $photos ? $order->items->flatMap->getMedia('images')->concat($order->getMedia('images')) : collect();
        @endphp
        <article @class(['half', 'full-page' => $fullPage])>
            @includeWhen($order->cancelled_at, 'print.partials.watermark', ['text' => __('print.cancelled_order')])
            @include('print.production-order.partials.head', ['order' => $order])

            <div class="half-body">
                <div class="details">
                    @if ($order->details)
                        <p class="pre-line"><bdi>{{ $order->details }}</bdi></p>
                    @endif
                    @if ($order->remarks)
                        <p class="heading-small">{{ __('print.notes') }}</p>
                        <p class="pre-line"><bdi>{{ $order->remarks }}</bdi></p>
                    @endif
                    @if ($photos)
                        @include('print.production-order.partials.photos', ['media' => $media])
                    @endif
                </div>
                <div class="half-sizes">
                    <div class="size-heading">{{ __('print.size_and_quantity') }}</div>
                    <ul class="size-rows">
                        @foreach ($sized as $item)
                            @php
                                $measurements = PrintFormat::measurements($item->length_cm, $item->depth_cm);
                            @endphp
                            <li>
                                <div class="size-line">
                                    <span class="size-name"><bdi>{{ $lists->sizeName($item->size_type) }}</bdi></span>
                                    <span class="size-quantity"><span class="num">{{ $item->quantity }}</span></span>
                                </div>
                                @if ($measurements || $item->side)
                                    <div class="size-detail">
                                        @if ($measurements)
                                            <span class="num">{{ $measurements }}</span> {{ __('print.cm') }}
                                        @endif
                                        @if ($measurements && $item->side)
                                            ·
                                        @endif
                                        @if ($item->side)
                                            {{ __('print.sides.'.$item->side->value) }}
                                        @endif
                                    </div>
                                @endif
                            </li>
                        @endforeach
                        {{-- Nothing entered yet: a blank line per size, like the paper form. --}}
                        @foreach ($blank as $size)
                            <li>
                                <div class="size-line">
                                    <span class="size-name"><bdi>{{ $size->name() }}</bdi></span>
                                    <span class="size-quantity"></span>
                                </div>
                            </li>
                        @endforeach
                    </ul>
                    {{-- Pieces without a size, as plain lines. --}}
                    @if ($unsized->isNotEmpty())
                        <ul class="size-pieces">
                            @foreach ($unsized as $item)
                                @php
                                    $measurements = PrintFormat::measurements($item->length_cm, $item->depth_cm);
                                @endphp
                                <li>
                                    <span class="num">{{ $item->quantity }} ×</span>
                                    <bdi>{{ $item->name }}</bdi>
                                    @if ($measurements)
                                        <span>(<span class="num">{{ $measurements }}</span> {{ __('print.cm') }})</span>
                                    @endif
                                    @if ($item->notes)
                                        <span>(<bdi>{{ $item->notes }}</bdi>)</span>
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </div>
            </div>
        </article>
    @endforeach
</div>
