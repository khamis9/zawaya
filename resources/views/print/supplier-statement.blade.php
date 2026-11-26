@use('App\Support\Phone')
@use('App\Support\PrintFormat')
@use('App\Support\SupplierLedger')
@php($summary = $account['summary'])

@include('print.partials.letterhead')

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.supplier_statement_title') }}</h1>
    <span>{{ __('print.printed_on') }} <span class="num">{{ PrintFormat::date($date) }}</span></span>
</header>

<div class="statement-head">
    <div class="field-row">
        <p class="field"><b>{{ __('print.supplier') }}:</b><span class="value"><bdi>{{ $supplier->name }}</bdi></span></p>
        @if (filled($supplier->contact_person))
            <p class="field"><b>{{ __('print.contact_person') }}:</b><span class="value"><bdi>{{ $supplier->contact_person }}</bdi></span></p>
        @endif
        <p class="field"><b>{{ __('print.phone') }}:</b><span class="value num">{{ Phone::present($supplier->phone)['display'] ?? '' }}</span></p>
    </div>
</div>

<table class="statement-summary">
    <tr>
        <th>{{ __('print.statement_ordered') }}</th>
        <th>{{ __('print.statement_paid') }}</th>
        <th>{{ __('print.owed_to_supplier') }}</th>
    </tr>
    <tr>
        <td class="price"><span class="num">{{ PrintFormat::money($summary['ordered']) }}</span></td>
        <td class="price"><span class="num">{{ PrintFormat::money($summary['paid']) }}</span></td>
        <td class="price"><b class="num">{{ PrintFormat::money($summary['balance']) }}</b></td>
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
            <th>{{ __('supplier_orders.ledger.charge') }}</th>
            <th>{{ __('supplier_orders.ledger.payment_column') }}</th>
            <th>{{ __('supplier_orders.ledger.balance') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($account['entries'] as $entry)
            <tr @class(['voided' => $entry['voided']])>
                <td class="num-cell"><span class="num">{{ PrintFormat::date(\Carbon\Carbon::parse($entry['date'])) }}</span></td>
                <td>
                    <span class="description">{{ SupplierLedger::describe($entry) }}</span>
                    @if ($entry['voided'])
                        <div class="line-sub">{{ __('supplier_orders.voided') }}@if ($entry['void_reason']): <bdi>{{ $entry['void_reason'] }}</bdi>@endif</div>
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
