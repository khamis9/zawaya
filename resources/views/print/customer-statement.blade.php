@use('App\Support\CustomerLedger')
@use('App\Support\Money')
@use('App\Support\Phone')
@use('App\Support\PrintFormat')
@php
    $summary = $account['summary'];
    $hasHeld = Money::toCents($summary['held']) > 0;
@endphp

@include('print.partials.letterhead')

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.statement_title') }}</h1>
    <span>{{ __('print.printed_on') }} <span class="num">{{ PrintFormat::date($date) }}</span></span>
</header>

<div class="statement-head">
    <div class="field-row">
        <p class="field"><b>{{ __('print.customer_name') }}:</b><span class="value"><bdi>{{ $customer->name }}</bdi></span></p>
        <p class="field"><b>{{ __('print.phone') }}:</b><span class="value num">{{ Phone::present($customer->phone)['display'] ?? '' }}</span></p>
    </div>
    <p class="field"><b>{{ __('print.address') }}:</b><span class="value"><bdi>{{ PrintFormat::address($customer) }}</bdi></span></p>
</div>

<table class="statement-summary">
    <tr>
        <th>{{ __('print.statement_ordered') }}</th>
        <th>{{ __('print.statement_paid') }}</th>
        <th>{{ __('print.remaining') }}</th>
        @if ($hasHeld)
            <th>{{ __('print.statement_held') }}</th>
        @endif
    </tr>
    <tr>
        <td class="price"><span class="num">{{ PrintFormat::money($summary['ordered']) }}</span></td>
        <td class="price"><span class="num">{{ PrintFormat::money($summary['paid']) }}</span></td>
        <td class="price"><b class="num">{{ PrintFormat::money($summary['remaining']) }}</b></td>
        @if ($hasHeld)
            <td class="price"><span class="num">{{ PrintFormat::money($summary['held']) }}</span></td>
        @endif
    </tr>
</table>

<table class="ledger">
    <colgroup>
        <col style="width: 13%">
        <col style="width: 45%">
        <col style="width: 14%">
        <col style="width: 14%">
        <col style="width: 14%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.date') }}</th>
            <th>{{ __('print.statement_description') }}</th>
            <th>{{ __('print.statement_charge') }}</th>
            <th>{{ __('print.statement_payment') }}</th>
            <th>{{ __('print.statement_balance') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($account['entries'] as $entry)
            <tr @class(['voided' => $entry['voided']])>
                <td class="num-cell"><span class="num">{{ PrintFormat::date(\Carbon\Carbon::parse($entry['date'])) }}</span></td>
                <td>
                    <span class="description">{{ CustomerLedger::describe($entry) }}</span>
                    @if ($entry['voided'])
                        <div class="line-sub">{{ __('payments.voided') }}@if ($entry['void_reason']): <bdi>{{ $entry['void_reason'] }}</bdi>@endif</div>
                    @elseif ($entry['note'])
                        <div class="line-sub"><bdi>{{ $entry['note'] }}</bdi></div>
                    @endif
                </td>
                <td class="price amount">@if ($entry['charge'] !== null)<span class="num">{{ PrintFormat::money($entry['charge']) }}</span>@endif</td>
                <td class="price amount">@if ($entry['payment'] !== null)<span class="num">{{ PrintFormat::money($entry['payment']) }}</span>@endif</td>
                <td class="price"><span class="num">{{ PrintFormat::money($entry['balance']) }}</span></td>
            </tr>
        @empty
            <tr>
                <td colspan="5">{{ __('print.statement_empty') }}</td>
            </tr>
        @endforelse
    </tbody>
</table>

@include('print.partials.footer-note')
