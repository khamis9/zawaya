@use('App\Enums\PreformStatus')
@use('App\Support\LineDestinations')
@use('App\Support\LineSummary')
@use('App\Support\Phone')
@use('App\Support\PrintFormat')

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.orders_log_title') }}</h1>
    <span class="num">{{ PrintFormat::date($date) }}</span>
</header>

<table class="log">
    <colgroup>
        <col style="width: 16%">
        <col style="width: 11%">
        <col style="width: 9%">
        <col style="width: 9%">
        <col style="width: 11%">
        <col style="width: 44%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.phone') }}</th>
            <th>{{ __('print.order_date') }}</th>
            <th>{{ __('print.receipt_date') }}</th>
            <th>{{ __('print.area') }}</th>
            <th>{{ __('print.details') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($groups as $day => $preforms)
            <tr class="group">
                <th colspan="6">
                    <span class="num">{{ PrintFormat::date($preforms->first()->delivery_date) }}</span>
                    · {{ __('print.orders_count', ['count' => $preforms->count()]) }}
                </th>
            </tr>
            @foreach ($preforms as $preform)
                <tr>
                    <td>
                        <bdi>{{ $preform->customer->name }}</bdi>
                        @if ($preform->status === PreformStatus::Pending)
                            <div class="line-sub">({{ __('status.pending') }})</div>
                        @endif
                    </td>
                    <td><span class="num">{{ Phone::present($preform->customer->phone)['display'] ?? '' }}</span></td>
                    <td><span class="num">{{ PrintFormat::date($preform->order_date) }}</span></td>
                    <td><span class="num">{{ PrintFormat::date($preform->delivery_date) }}</span></td>
                    <td><bdi>{{ $preform->customer->area->name }}</bdi></td>
                    <td>@include('print.partials.goods', [
                        'lines' => LineSummary::all($preform->lines),
                        'destinations' => $preform->lines->map(fn ($line) => LineDestinations::of($line))->values()->all(),
                    ])</td>
                </tr>
            @endforeach
        @empty
            <tr>
                <td colspan="6">{{ __('print.empty_log') }}</td>
            </tr>
        @endforelse
    </tbody>
</table>
