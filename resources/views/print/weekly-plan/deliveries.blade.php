@use('App\Support\Money')
@use('App\Support\PrintFormat')
{{-- Weekly plan, deliveries: day by day in route order. Amounts only for people allowed to see money. --}}
@include('print.weekly-plan.head', ['section' => 'deliveries'])

@php
    $days = array_values(array_filter($content['days'], fn (array $day): bool => $day['deliveries'] !== []));
    $columns = $seesAmounts ? 6 : 5;
@endphp

@if ($content['overdue_count'] > 0)
    <p class="plan-note">{{ __('print.weekly_plan.deliveries_overdue', ['count' => $content['overdue_count']]) }}</p>
@endif

<table class="log route plan">
    <colgroup>
        <col style="width: 5%">
        <col style="width: 8%">
        <col style="width: {{ $seesAmounts ? 20 : 24 }}%">
        <col style="width: {{ $seesAmounts ? 18 : 22 }}%">
        <col style="width: {{ $seesAmounts ? 37 : 41 }}%">
        @if ($seesAmounts)
            <col style="width: 12%">
        @endif
    </colgroup>
    <thead>
        <tr>
            <th>#</th>
            <th>{{ __('print.order_number') }}</th>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.address') }}</th>
            <th>{{ __('print.goods') }}</th>
            @if ($seesAmounts)
                <th>{{ __('print.to_collect') }}</th>
            @endif
        </tr>
    </thead>
    @foreach ($days as $day)
        <tbody>
            <tr class="group">
                <th colspan="{{ $columns }}">{{ PrintFormat::weekday($day['date']) }} <span class="num">{{ PrintFormat::isoDate($day['date']) }}</span></th>
            </tr>
            @foreach ($day['deliveries'] as $delivery)
                <tr>
                    <td class="num-cell"><span class="num">{{ $loop->iteration }}</span></td>
                    <td class="num-cell"><span class="num">{{ $delivery['number'] }}</span></td>
                    <td>
                        <b><bdi>{{ $delivery['customer'] }}</bdi></b>
                        @php
                            $progress = $delivery['warehouse_progress'] ?? null;
                        @endphp
                        @if ($progress && $progress['state'])
                            <div class="line-sub">{{ __('print.weekly_plan.warehouse_'.$progress['state'], ['complete' => $progress['complete'], 'total' => $progress['total']]) }}</div>
                        @endif
                    </td>
                    <td>
                        <b><bdi>{{ $delivery['area'] }}</bdi></b>
                        @if ($delivery['address'])
                            <div><bdi>{{ $delivery['address'] }}</bdi></div>
                        @endif
                        @if ($delivery['floor'])
                            <div class="line-sub">{{ __('print.floor_column') }}: <bdi>{{ $delivery['floor'] }}</bdi></div>
                        @endif
                    </td>
                    <td>@include('print.partials.goods', ['lines' => $delivery['goods']])</td>
                    @if ($seesAmounts)
                        <td class="price"><span class="num">{{ PrintFormat::money($delivery['remaining'] ?? '0') }}</span></td>
                    @endif
                </tr>
            @endforeach
        </tbody>
    @endforeach
    @if ($days === [])
        <tbody>
            <tr><td colspan="{{ $columns }}">{{ __('print.weekly_plan.empty') }}</td></tr>
        </tbody>
    @endif
</table>

@if ($seesAmounts && $days !== [])
    @php
        $total = collect($days)->flatMap(fn (array $day): array => $day['deliveries'])->sum(fn (array $delivery): int => Money::toCents($delivery['remaining'] ?? '0'));
    @endphp
    <table class="totals route-total">
        <colgroup>
            <col style="width: 88%">
            <col style="width: 12%">
        </colgroup>
        <tr>
            <th>{{ __('print.total_to_collect') }}</th>
            <td class="price"><span class="num">{{ PrintFormat::money(Money::fromCents($total)) }}</span></td>
        </tr>
    </table>
@endif
