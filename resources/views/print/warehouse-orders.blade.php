@use('App\Support\LineSummary')
@use('App\Support\PrintFormat')

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.warehouse_orders_title') }}</h1>
    <span class="num">{{ PrintFormat::date($date) }}</span>
</header>

{{-- Form 07's columns: name, order, in the warehouse, receipt date, delivery date, notes. --}}
<table class="log warehouse-log">
    <colgroup>
        <col style="width: 16%">
        <col style="width: 32%">
        <col style="width: 9%">
        <col style="width: 10%">
        <col style="width: 10%">
        <col style="width: 23%">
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
        @forelse ($orders as $preform)
            <tr>
                <td>
                    <bdi>{{ $preform->customer->name }}</bdi>
                    <div class="line-sub"><span class="num">#{{ $preform->number }}</span></div>
                </td>
                <td>@include('print.partials.goods', ['lines' => LineSummary::all($preform->lines)])</td>
                <td class="center">{{ $preform->isInWarehouse() ? __('common.yes') : __('common.no') }}</td>
                <td class="center">@if ($preform->warehouse_received_on)<span class="num">{{ PrintFormat::date($preform->warehouse_received_on) }}</span>@endif</td>
                <td class="center"><span class="num">{{ PrintFormat::date($preform->delivery_date) }}</span></td>
                <td>@if ($preform->warehouse_note)<bdi>{{ $preform->warehouse_note }}</bdi>@endif</td>
            </tr>
        @empty
            <tr>
                <td colspan="6">{{ __('print.empty_log') }}</td>
            </tr>
        @endforelse
    </tbody>
</table>

<p class="line-sub">{{ __('print.orders_count', ['count' => $total]) }}</p>
