@use('App\Support\LineSummary')
@use('App\Support\Money')
@use('App\Support\Phone')
@use('App\Support\PrintFormat')
@php
    $collect = $deliveries->sum(fn ($preform): int => max(0, Money::toCents($preform->remainingAmount())));
@endphp

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>
        {{ __('print.delivery_sheet_title') }}
        <span class="sheet-date">
            {{ $date->locale(app()->getLocale())->translatedFormat('l') }}
            <span class="num">{{ PrintFormat::date($date) }}</span>
        </span>
    </h1>
    <span>{{ __('print.deliveries_count', ['count' => $deliveries->count()]) }}</span>
</header>

<table class="route">
    <colgroup>
        <col style="width: 4%">
        <col style="width: 7%">
        <col style="width: 16%">
        <col style="width: {{ $amounts ? 18 : 20 }}%">
        <col style="width: 8%">
        <col style="width: {{ $amounts ? 22 : 26 }}%">
        <col style="width: {{ $amounts ? 13 : 19 }}%">
        @if ($amounts)
            <col style="width: 12%">
        @endif
    </colgroup>
    <thead>
        <tr>
            <th>#</th>
            <th>{{ __('print.order_number') }}</th>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.address') }}</th>
            <th>{{ __('print.floor_column') }}</th>
            <th>{{ __('print.goods') }}</th>
            <th>{{ __('print.notes') }}</th>
            @if ($amounts)
                <th>{{ __('print.to_collect') }}</th>
            @endif
        </tr>
    </thead>
    <tbody>
        @forelse ($deliveries as $preform)
            <tr>
                <td class="num-cell"><span class="num">{{ $loop->iteration }}</span></td>
                <td class="num-cell"><span class="num">{{ $preform->number }}</span></td>
                <td>
                    <b><bdi>{{ $preform->customer->name }}</bdi></b>
                    <div><span class="num">{{ Phone::present($preform->customer->phone)['display'] ?? '' }}</span></div>
                </td>
                <td>
                    <b><bdi>{{ $preform->customer->area->name }}</bdi></b>
                    @if ($preform->customer->address)
                        <div><bdi>{{ $preform->customer->address }}</bdi></div>
                    @endif
                </td>
                <td class="num-cell"><bdi>{{ $preform->customer->floor }}</bdi></td>
                <td>@include('print.partials.goods', ['lines' => LineSummary::all($preform->lines)])</td>
                <td class="pre-line"><bdi>{{ $preform->delivery_note }}</bdi></td>
                @if ($amounts)
                    <td class="price"><span class="num">{{ PrintFormat::money($preform->remainingAmount()) }}</span></td>
                @endif
            </tr>
        @empty
            <tr>
                <td colspan="{{ $amounts ? 8 : 7 }}">{{ __('print.empty_day') }}</td>
            </tr>
        @endforelse
    </tbody>
</table>

@if ($amounts && $deliveries->isNotEmpty())
    <table class="totals route-total">
        <colgroup>
            <col style="width: 88%">
            <col style="width: 12%">
        </colgroup>
        <tr>
            <th>{{ __('print.total_to_collect') }}</th>
            <td class="price"><span class="num">{{ PrintFormat::money(Money::fromCents($collect)) }}</span></td>
        </tr>
    </table>
@endif
