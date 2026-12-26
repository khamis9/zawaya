@use('App\Support\AmountInWords')
@use('App\Support\Phone')
@use('App\Support\PrintFormat')
@php
    $receipt = $payment->account_receipt;
    $customer = $payment->customer;
    $allVoided = count($voidedIds) === count($receipt['lines']);
@endphp

@includeWhen($allVoided, 'print.partials.watermark', ['text' => __('print.receipt_voided')])

<div class="receipt receipt-account">
    @include('print.partials.letterhead')

    <header class="receipt-head">
        <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
        <div>
            <h1>{{ __('print.receipt_title') }}</h1>
            <p class="field"><b>{{ __('print.receipt_number') }}:</b><span class="value num">{{ $receipt['number'] }}</span></p>
            <p class="field"><b>{{ __('print.date') }}:</b><span class="value num">{{ PrintFormat::date($payment->paid_on) }}</span></p>
        </div>
    </header>

    @if ($allVoided)
        <p class="mark">
            {{ __('print.receipt_voided') }}
            @if ($payment->void_reason)
                <span class="mark-note">· <bdi>{{ $payment->void_reason }}</bdi></span>
            @endif
        </p>
    @endif

    <p class="field"><b>{{ __('print.received_from') }}:</b><span class="value"><bdi>{{ $customer->name }}</bdi></span></p>
    <p class="field"><b>{{ __('print.phone') }}:</b><span class="value num">{{ Phone::present($customer->phone)['display'] ?? '' }}</span></p>

    <table class="receipt-amount">
        <tr>
            <th>{{ __('print.receipt_amount') }}</th>
            <td><b class="num">{{ PrintFormat::money($receipt['amount']) }}</b></td>
        </tr>
        <tr>
            <th>{{ __('print.amount_in_words') }}</th>
            <td>{{ AmountInWords::dollars($receipt['amount']) }}</td>
        </tr>
        <tr>
            <th>{{ __('print.payment_method') }}</th>
            <td>{{ $payment->method ? __('preforms.methods.'.$payment->method->value) : '' }}</td>
        </tr>
        <tr>
            <th>{{ __('print.receipt_for') }}</th>
            <td>{{ __('print.on_account') }}</td>
        </tr>
        @if ($payment->note)
            <tr>
                <th>{{ __('print.notes') }}</th>
                <td class="pre-line"><bdi>{{ $payment->note }}</bdi></td>
            </tr>
        @endif
    </table>

    <table class="receipt-split">
        <thead>
            <tr>
                <th>{{ __('print.order_number') }}</th>
                <th>{{ __('print.applied') }}</th>
                <th>{{ __('print.remaining_after') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($receipt['lines'] as $line)
                @php($voided = in_array($line['payment_id'], $voidedIds, true))
                <tr @class(['voided' => $voided])>
                    <td>
                        <span class="num">#{{ $line['number'] }}</span>
                        @if ($voided)
                            <span>({{ __('print.receipt_voided') }})</span>
                        @endif
                    </td>
                    <td><span class="num">{{ PrintFormat::money($line['applied']) }}</span></td>
                    <td><span class="num">{{ PrintFormat::money($line['remaining_after']) }}</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <table class="receipt-amount">
        <tr>
            <th>{{ __('print.total_remaining_after') }}</th>
            <td><b class="num">{{ PrintFormat::money($receipt['remaining_total']) }}</b></td>
        </tr>
        @if ($receipt['next_payment_on'])
            <tr>
                <th>{{ __('print.next_payment_date') }}</th>
                <td><span class="num">{{ PrintFormat::date($receipt['next_payment_on']) }}</span></td>
            </tr>
        @endif
    </table>

    <table class="receipt-signatures">
        <tr>
            <th>{{ __('print.received_by') }}</th>
            <th>{{ __('print.customer_signature') }}</th>
        </tr>
        <tr>
            <td><bdi>{{ $payment->receiver?->name }}</bdi></td>
            <td></td>
        </tr>
    </table>

    @include('print.partials.footer-note')
</div>
