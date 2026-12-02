@use('App\Support\PrintFormat')
@use('App\Models\WarehouseEntry')

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.warehouse_orders_title') }}</h1>
    <span class="num">{{ PrintFormat::date($date) }}</span>
</header>

{{-- Form 07's columns: name, order, where the goods are, receipt date, delivery date, notes. One row per order. --}}
<table class="log warehouse-log">
    <colgroup>
        <col style="width: 17%">
        <col style="width: 29%">
        <col style="width: 14%">
        <col style="width: 10%">
        <col style="width: 10%">
        <col style="width: 20%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.name') }}</th>
            <th>{{ __('print.order') }}</th>
            <th>{{ __('print.in_warehouse') }}</th>
            <th>{{ __('print.receipt_date') }}</th>
            <th>{{ __('print.delivery_date') }}</th>
            <th>{{ __('print.notes') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($orders as $entry)
            @php
                $order = $entry->order;
            @endphp
            <tr>
                <td>
                    <bdi>{{ $entry->preform->customer->name }}</bdi>
                    <div class="line-sub"><span class="num">#{{ $entry->preform->number }}</span></div>
                </td>
                <td>
                    @if ($entry->kind === WarehouseEntry::SUPPLIER)
                        <b><bdi>{{ $order?->supplier->name }}</bdi></b>
                        @foreach ($order?->lines ?? [] as $line)
                            <div class="line-sub"><bdi>{{ $line->summary() }}</bdi></div>
                        @endforeach
                    @else
                        <b><bdi>{{ $order?->model_name }}</bdi></b>
                    @endif
                </td>
                <td class="center">
                    {{ __('print.warehouse_state.'.$entry->state->value) }}
                    @if ($entry->preform_ready && $entry->state->value === 'arrived')
                        <div class="line-sub">{{ __('print.ready_for_delivery') }}</div>
                    @endif
                </td>
                <td class="center">@if ($entry->arrived_on)<span class="num">{{ PrintFormat::isoDate($entry->arrived_on) }}</span>@endif</td>
                <td class="center"><span class="num">{{ PrintFormat::date($entry->preform->delivery_date) }}</span></td>
                <td>@if ($order?->warehouse_note)<bdi>{{ $order->warehouse_note }}</bdi>@endif</td>
            </tr>
        @empty
            <tr>
                <td colspan="6">{{ __('print.empty_log') }}</td>
            </tr>
        @endforelse
    </tbody>
</table>

<p class="line-sub">{{ __('print.orders_count', ['count' => $total]) }}</p>
