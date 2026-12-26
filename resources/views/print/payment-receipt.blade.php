@use('App\Enums\PaymentKind')
@use('App\Support\AmountInWords')
@use('App\Support\Money')
@use('App\Support\Phone')
@use('App\Support\PrintFormat')
@php
    $preform = $payment->preform;
    $customer = $preform->customer;
    $isRefund = $payment->kind === PaymentKind::Refund;
@endphp

@includeWhen($payment->isVoided(), 'print.partials.watermark', ['text' => __('print.receipt_voided')])

<div class="receipt">
    @include('print.partials.letterhead')

    <header class="receipt-head">
        <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
        <div>
            <h1>{{ $isRefund ? __('print.refund_receipt_title') : __('print.receipt_title') }}</h1>
            <p class="field"><b>{{ __('print.receipt_number') }}:</b><span class="value num">{{ $payment->receipt_number }}</span></p>
            <p class="field"><b>{{ __('print.date') }}:</b><span class="value num">{{ PrintFormat::date($payment->paid_on) }}</span></p>
        </div>
    </header>

    @if ($payment->isVoided())
        <p class="mark">
            {{ __('print.receipt_voided') }}
            @if ($payment->void_reason)
                <span class="mark-note">· <bdi>{{ $payment->void_reason }}</bdi></span>
            @endif
        </p>
    @endif

    <p class="field"><b>{{ $isRefund ? __('print.refunded_to') : __('print.received_from') }}:</b><span class="value"><bdi>{{ $customer->name }}</bdi></span></p>
    <div class="field-row">
        <p class="field"><b>{{ __('print.phone') }}:</b><span class="value num">{{ Phone::present($customer->phone)['display'] ?? '' }}</span></p>
        <p class="field"><b>{{ __('print.order_number') }}:</b><span class="value num">{{ $preform->number }}</span></p>
    </div>

    <table class="receipt-amount">
        <tr>
            <th>{{ __('print.receipt_amount') }}</th>
            <td><b class="num">{{ PrintFormat::money($payment->amount) }}</b></td>
        </tr>
        <tr>
            <th>{{ __('print.amount_in_words') }}</th>
            <td>{{ AmountInWords::dollars($payment->amount) }}</td>
        </tr>
        <tr>
            <th>{{ __('print.remaining_on_preform') }}</th>
            <td><b class="num">{{ PrintFormat::money(Money::fromCents($payment->remainingAfterCents())) }}</b></td>
        </tr>
        @if ($preform->next_payment_on)
            <tr>
                <th>{{ __('print.next_payment_date') }}</th>
                <td><span class="num">{{ PrintFormat::date($preform->next_payment_on) }}</span></td>
            </tr>
        @endif
        <tr>
            <th>{{ __('print.payment_method') }}</th>
            <td>{{ $payment->method ? __('preforms.methods.'.$payment->method->value) : '' }}</td>
        </tr>
        <tr>
            <th>{{ __('print.receipt_for') }}</th>
            <td>{{ __('preforms.payment_kinds.'.$payment->kind->value) }} · {{ __('preforms.singular') }} <span class="num">#{{ $preform->number }}</span></td>
        </tr>
        @if ($payment->note)
            <tr>
                <th>{{ __('print.notes') }}</th>
                <td class="pre-line"><bdi>{{ $payment->note }}</bdi></td>
            </tr>
        @endif
    </table>

    <table class="receipt-signatures">
        <tr>
            <th>{{ $isRefund ? __('print.paid_by') : __('print.received_by') }}</th>
            <th>{{ __('print.customer_signature') }}</th>
        </tr>
        <tr>
            <td><bdi>{{ $payment->receiver?->name }}</bdi></td>
            <td></td>
        </tr>
    </table>

    @include('print.partials.footer-note')
</div>
