{{-- What the supplier receives. Never the customer's name, phone, address or preform, and no prices unless asked. --}}
@use('App\Support\PrintFormat')

@include('print.partials.letterhead')

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.supplier_order_title') }} <span class="num">{{ $order->displayNumber() }}</span></h1>
    <span>{{ __('print.order_date') }} <span class="num">{{ PrintFormat::date($order->ordered_on) }}</span></span>
</header>

<div class="statement-head">
    <div class="field-row">
        <p class="field"><b>{{ __('print.supplier') }}:</b><span class="value"><bdi>{{ $order->supplier->name }}</bdi></span></p>
        @if ($order->expected_on !== null)
            <p class="field"><b>{{ __('print.expected_date') }}:</b><span class="value num">{{ PrintFormat::date($order->expected_on) }}</span></p>
        @endif
    </div>
</div>

<table class="ledger supplier-order">
    <colgroup>
        @if ($prices)
            <col style="width: 58%">
            <col style="width: 10%">
            <col style="width: 16%">
            <col style="width: 16%">
        @else
            <col style="width: 88%">
            <col style="width: 12%">
        @endif
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.details') }}</th>
            <th>{{ __('print.quantity') }}</th>
            @if ($prices)
                <th>{{ __('print.unit_price') }}</th>
                <th>{{ __('print.total') }}</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @foreach ($order->lines as $line)
            <tr>
                <td>
                    <b><bdi>{{ $line->description }}</bdi></b>
                    @if (filled($line->details))
                        <div class="line-details" dir="auto">{{ $line->details }}</div>
                    @endif
                    @if ($photos && $line->getMedia('images')->isNotEmpty())
                        <div class="photos-note">{{ __('print.see_photos_below') }}</div>
                    @endif
                </td>
                <td class="num-cell"><span class="num">{{ $line->quantity }}</span></td>
                @if ($prices)
                    <td class="price"><span class="num">{{ $line->unit_price === null ? '' : PrintFormat::money($line->unit_price) }}</span></td>
                    <td class="price"><span class="num">{{ $line->unit_price === null ? '' : PrintFormat::money($line->line_total) }}</span></td>
                @endif
            </tr>
        @endforeach
        @if ($prices)
            <tr>
                <td colspan="3"><b>{{ __('print.total') }}</b></td>
                <td class="price"><b class="num">{{ PrintFormat::money($order->total) }}</b></td>
            </tr>
        @endif
    </tbody>
</table>

@include('print.partials.footer-note')

@if ($photos)
    @foreach ($order->lines as $line)
        @php($media = $line->getMedia('images'))
        @foreach ($media as $photo)
            @include('print.supplier-order-photos', ['photo' => $photo, 'line' => $line, 'number' => $loop->parent->iteration, 'position' => $loop->iteration, 'count' => $media->count()])
        @endforeach
    @endforeach
@endif
