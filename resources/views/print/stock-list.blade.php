@use('App\Support\PrintFormat')

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.stock_title') }}</h1>
    <span class="num">{{ PrintFormat::date($date) }}</span>
</header>

<table class="log stock-log">
    <colgroup>
        <col style="width: 24%">
        <col style="width: 7%">
        <col style="width: 12%">
        <col style="width: 10%">
        <col style="width: 14%">
        <col style="width: 23%">
        <col style="width: 10%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.item') }}</th>
            <th>{{ __('print.quantity') }}</th>
            <th>{{ __('print.color') }}</th>
            <th>{{ __('print.date_in') }}</th>
            <th>{{ __('print.location') }}</th>
            <th>{{ __('print.notes') }}</th>
            <th>{{ __('print.status') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($items as $item)
            <tr>
                <td>
                    <b><bdi>{{ $item->name }}</bdi></b>
                    @if ($item->pieces->isNotEmpty())
                        <div class="line-sub"><bdi>{{ $item->piecesSummary() }}</bdi></div>
                    @endif
                </td>
                <td class="center"><span class="num">{{ $item->quantity }}</span></td>
                <td>@if ($item->color)<bdi>{{ $item->color }}</bdi>@endif</td>
                <td class="center"><span class="num">{{ PrintFormat::date($item->stocked_on) }}</span></td>
                <td>@if ($item->location)<bdi>{{ $item->location }}</bdi>@endif</td>
                <td>@if ($item->notes)<bdi>{{ $item->notes }}</bdi>@endif</td>
                <td>
                    {{ __('warehouse.stock.statuses.'.$item->status->value) }}
                    @if ($item->status_changed_on)
                        <div class="line-sub"><span class="num">{{ PrintFormat::date($item->status_changed_on) }}</span></div>
                    @endif
                    @if ($item->soldPreform)
                        <div class="line-sub"><span class="num">#{{ $item->soldPreform->number }}</span></div>
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="7">{{ __('print.empty_stock') }}</td>
            </tr>
        @endforelse
    </tbody>
</table>

<p class="line-sub">{{ __('print.stock_count', ['items' => $total, 'units' => $units]) }}</p>
