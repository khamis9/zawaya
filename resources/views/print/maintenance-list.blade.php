@use('App\Support\Phone')
@use('App\Support\PrintFormat')

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.maintenance_title') }}</h1>
    <span class="num">{{ PrintFormat::date($date) }}</span>
</header>

{{-- Form 06's columns: customer, phone, request date, visit date, area, details; then the status. --}}
<table class="log maintenance-log">
    <colgroup>
        <col style="width: 15%">
        <col style="width: 11%">
        <col style="width: 9%">
        <col style="width: 9%">
        <col style="width: 11%">
        <col style="width: 35%">
        <col style="width: 10%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.phone') }}</th>
            <th>{{ __('print.request_date') }}</th>
            <th>{{ __('print.visit_date') }}</th>
            <th>{{ __('print.area') }}</th>
            <th>{{ __('print.details') }}</th>
            <th>{{ __('print.status') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($requests as $request)
            <tr>
                <td>
                    <bdi>{{ $request->customer->name }}</bdi>
                    @if ($request->preform)
                        <div class="line-sub"><span class="num">#{{ $request->preform->number }}</span></div>
                    @endif
                </td>
                <td><span class="num">{{ Phone::present($request->customer->phone)['display'] ?? '' }}</span></td>
                <td class="center"><span class="num">{{ PrintFormat::date($request->requested_on) }}</span></td>
                <td class="center">@if ($request->visit_on)<span class="num">{{ PrintFormat::date($request->visit_on) }}</span>@endif</td>
                <td><bdi>{{ $request->customer->area->name }}</bdi></td>
                <td>
                    <bdi>{{ $request->details }}</bdi>
                    @if ($request->handled_by)
                        <div class="line-sub">{{ __('print.handled_by') }}: <bdi>{{ $request->handled_by }}</bdi></div>
                    @endif
                </td>
                <td>{{ __('maintenance.statuses.'.$request->status->value) }}</td>
            </tr>
        @empty
            <tr>
                <td colspan="7">{{ __('print.empty_maintenance') }}</td>
            </tr>
        @endforelse
    </tbody>
</table>

<p class="line-sub">{{ __('print.requests_count', ['count' => $total]) }}</p>
