@use('App\Support\CashBox')
@use('App\Support\Money')
@use('App\Support\PrintFormat')
@php
    $day = \Carbon\Carbon::parse($report['date']);
    $closing = $report['closing_record'];
@endphp

@include('print.partials.letterhead')

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.cash_report_title') }}</h1>
    <span>{{ __('print.date') }}: <span class="num">{{ PrintFormat::date($day) }}</span></span>
</header>

<table class="ledger">
    <colgroup>
        <col style="width: 52%">
        <col style="width: 24%">
        <col style="width: 24%">
    </colgroup>
    <thead>
        <tr>
            <th></th>
            <th>{{ __('print.cash_report_cash') }}</th>
            <th>{{ __('print.cash_report_whish') }}</th>
        </tr>
    </thead>
    <tbody>
        <tr>
            <td><b>{{ __('print.cash_report_opening') }}</b></td>
            <td class="price"><b class="num">{{ PrintFormat::money($report['opening']['cash']) }}</b></td>
            <td class="price"><b class="num">{{ PrintFormat::money($report['opening']['whish']) }}</b></td>
        </tr>

        @foreach (['in' => 'print.cash_report_in', 'out' => 'print.cash_report_out'] as $direction => $heading)
            @php $groups = collect($report['groups'])->where('direction', $direction); @endphp
            <tr>
                <td colspan="3"><b>{{ __($heading) }}</b></td>
            </tr>
            @forelse ($groups as $group)
                <tr>
                    <td>
                        {{ __('cash_box.types.'.$group['type']) }}@if ($group['category'] !== null && $group['category'] !== ''): <bdi>{{ CashBox::categoryLabel($group['category']) }}</bdi>@endif
                        <span class="line-sub">(<span class="num">{{ $group['count'] }}</span>)</span>
                    </td>
                    <td class="price"><span class="num">{{ PrintFormat::money($group['cash']) }}</span></td>
                    <td class="price"><span class="num">{{ PrintFormat::money($group['whish']) }}</span></td>
                </tr>
            @empty
                <tr>
                    <td colspan="3">{{ __('print.cash_report_none') }}</td>
                </tr>
            @endforelse
            <tr>
                <td>{{ __('print.cash_report_total') }}</td>
                <td class="price"><b class="num">{{ PrintFormat::money($report[$direction]['cash']) }}</b></td>
                <td class="price"><b class="num">{{ PrintFormat::money($report[$direction]['whish']) }}</b></td>
            </tr>
        @endforeach

        <tr>
            <td><b>{{ __('print.cash_report_closing') }}</b></td>
            <td class="price"><b class="num">{{ PrintFormat::money($report['closing']['cash']) }}</b></td>
            <td class="price"><b class="num">{{ PrintFormat::money($report['closing']['whish']) }}</b></td>
        </tr>
    </tbody>
</table>

@if ($closing)
    <table class="statement-summary">
        <tr>
            <th>{{ __('print.cash_report_expected') }}</th>
            <th>{{ __('print.cash_report_counted') }}</th>
            <th>{{ __('print.cash_report_difference') }}</th>
        </tr>
        <tr>
            <td class="price"><span class="num">{{ PrintFormat::money($closing->expected_cash) }}</span></td>
            <td class="price"><span class="num">{{ PrintFormat::money($closing->counted_cash) }}</span></td>
            <td class="price"><b class="num">{{ PrintFormat::money($closing->difference) }}</b></td>
        </tr>
    </table>
    <p class="field"><b>{{ __('print.cash_report_closed_by') }}:</b><span class="value"><bdi>{{ $closing->closer?->name }}</bdi></span></p>
    @if ($closing->note)
        <p class="field"><b>{{ __('print.notes') }}:</b><span class="value"><bdi>{{ $closing->note }}</bdi></span></p>
    @endif
@else
    <p class="field">{{ __('print.cash_report_not_closed') }}</p>
@endif

@include('print.partials.footer-note')
