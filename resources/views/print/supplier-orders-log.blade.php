@use('App\Enums\SupplierOrderStatus')
@use('App\Support\PrintFormat')
@php($columns = $amounts ? 8 : 7)

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.supplier_orders_title') }}</h1>
    <span class="num">{{ PrintFormat::date($date) }}</span>
</header>

{{-- The paper form's columns (form 08), then the total. --}}
<table class="log supplier-log">
    <colgroup>
        <col style="width: {{ $amounts ? 14 : 16 }}%">
        <col style="width: 9%">
        <col style="width: {{ $amounts ? 14 : 16 }}%">
        <col style="width: 9%">
        <col style="width: 9%">
        <col style="width: {{ $amounts ? 29 : 33 }}%">
        @if ($amounts)
            <col style="width: 9%">
        @endif
        <col style="width: 7%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.order_date') }}</th>
            <th>{{ __('print.supplier') }}</th>
            <th>{{ __('print.receipt_date') }}</th>
            <th>{{ __('print.voucher_number') }}</th>
            <th>{{ __('print.details') }}</th>
            @if ($amounts)
                <th>{{ __('print.total') }}</th>
            @endif
            <th>{{ __('print.status') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($orders as $order)
            <tr>
                <td>@if ($order->customer)<bdi>{{ $order->customer->name }}</bdi>@endif</td>
                <td><span class="num">{{ PrintFormat::date($order->ordered_on) }}</span></td>
                <td>
                    <bdi>{{ $order->supplier->name }}</bdi>
                    @if (filled($order->supplier->contact_person))
                        <div class="line-sub"><bdi>{{ $order->supplier->contact_person }}</bdi></div>
                    @endif
                </td>
                <td>
                    @if ($order->receiptDate())
                        <span class="num">{{ PrintFormat::date($order->receiptDate()) }}</span>
                        @if (! $order->received_on)
                            <div class="line-sub">({{ __('print.expected') }})</div>
                        @endif
                    @endif
                </td>
                <td>@if ($order->voucher_number)<span class="num">{{ $order->voucher_number }}</span>@endif</td>
                <td>
                    @foreach ($order->lines as $line)
                        <div class="goods"><bdi>{{ $line->summary() }}</bdi></div>
                    @endforeach
                    @if ($order->notes)
                        <div class="line-sub"><bdi>{{ $order->notes }}</bdi></div>
                    @endif
                </td>
                @if ($amounts)
                    <td class="price"><span class="num">{{ PrintFormat::money($order->total) }}</span></td>
                @endif
                <td>{{ __('supplier_orders.statuses.'.$order->status->value) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="{{ $columns }}">{{ __('print.empty_log') }}</td>
            </tr>
        @endforelse
    </tbody>
</table>

<p class="line-sub">{{ __('print.orders_count', ['count' => $total]) }}</p>
