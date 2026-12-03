@use('App\Support\Money')
@use('App\Support\PreformProfit')
@use('App\Support\PrintFormat')

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.profits_title') }}</h1>
    <span class="num">{{ PrintFormat::date($date) }}</span>
</header>

<table class="statement-summary">
    <tr>
        <th>{{ __('print.profits_sales') }}</th>
        <th>{{ __('print.profits_cost') }}</th>
        <th>{{ __('print.profits_profit') }}</th>
        <th>{{ __('print.profits_average') }}</th>
    </tr>
    <tr>
        <td class="price"><span class="num">{{ PrintFormat::money(Money::fromCents($summary['sales'])) }}</span></td>
        <td class="price"><span class="num">{{ PrintFormat::money(Money::fromCents($summary['cost'])) }}</span></td>
        <td class="price"><b class="num">{{ PrintFormat::money(Money::fromCents($summary['profit'])) }}</b></td>
        <td class="price">@if ($summary['percent'] !== null)<span class="num">{{ number_format($summary['percent'], 1) }}%</span>@endif</td>
    </tr>
</table>

<table class="log profits-log">
    <colgroup>
        <col style="width: 7%">
        <col style="width: 20%">
        <col style="width: 10%">
        <col style="width: 9%">
        <col style="width: 13%">
        <col style="width: 11%">
        <col style="width: 11%">
        <col style="width: 11%">
        <col style="width: 8%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.profits_number') }}</th>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.profits_order_date') }}</th>
            <th>{{ __('print.profits_status') }}</th>
            <th>{{ __('print.profits_seller') }}</th>
            <th>{{ __('print.profits_sales') }}</th>
            <th>{{ __('print.profits_cost') }}</th>
            <th>{{ __('print.profits_profit') }}</th>
            <th>{{ __('print.profits_percent') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($preforms as $preform)
            @php
                $sales = Money::toCents($preform->total);
                $cost = Money::toCents((string) $preform->getAttribute('profit_cost'));
                $percent = PreformProfit::percent($sales - $cost, $sales);
            @endphp
            <tr>
                <td><span class="num">#{{ $preform->number }}</span></td>
                <td><bdi>{{ $preform->customer->name }}</bdi></td>
                <td><span class="num">{{ PrintFormat::date($preform->order_date) }}</span></td>
                <td>{{ __('status.'.$preform->status->value) }}</td>
                <td>@if ($preform->seller)<bdi>{{ $preform->seller->name }}</bdi>@endif</td>
                <td class="price"><span class="num">{{ PrintFormat::money(Money::fromCents($sales)) }}</span></td>
                <td class="price">
                    <span class="num">{{ PrintFormat::money(Money::fromCents($cost)) }}</span>
                    @if ($preform->getAttribute('cost_missing'))
                        <div class="line-sub">{{ __('print.profits_missing') }}</div>
                    @endif
                </td>
                <td class="price"><b class="num">{{ PrintFormat::money(Money::fromCents($sales - $cost)) }}</b></td>
                <td class="price">@if ($percent !== null)<span class="num">{{ number_format($percent, 1) }}%</span>@endif</td>
            </tr>
        @empty
            <tr>
                <td colspan="9">{{ __('print.empty_log') }}</td>
            </tr>
        @endforelse
    </tbody>
</table>

<p class="line-sub">{{ __('print.profits_count', ['count' => $summary['count'], 'missing' => $summary['missing']]) }}</p>
