@use('App\Support\AmountInWords')
@use('App\Support\PrintFormat')

@includeWhen($voucher['voided'], 'print.partials.watermark', ['text' => __('print.receipt_voided')])

<div class="receipt">
    @include('print.partials.letterhead')

    <header class="receipt-head">
        <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
        <div>
            <h1>{{ $voucher['title'] }}</h1>
            <p class="field"><b>{{ $voucher['is_receipt'] ? __('print.receipt_number') : __('print.voucher_number') }}:</b><span class="value num">{{ $voucher['number'] }}</span></p>
            <p class="field"><b>{{ __('print.date') }}:</b><span class="value num">{{ PrintFormat::date($voucher['date']) }}</span></p>
        </div>
    </header>

    @if ($voucher['voided'])
        <p class="mark">
            {{ __('print.receipt_voided') }}
            @if ($voucher['void_reason'])
                <span class="mark-note">· <bdi>{{ $voucher['void_reason'] }}</bdi></span>
            @endif
        </p>
    @endif

    <p class="field"><b>{{ $voucher['is_receipt'] ? __('print.received_from') : __('print.voucher_paid_to') }}:</b><span class="value"><bdi>{{ $voucher['party'] }}</bdi></span></p>

    <table class="receipt-amount">
        <tr>
            <th>{{ __('print.receipt_amount') }}</th>
            <td><b class="num">{{ PrintFormat::money($voucher['amount']) }}</b></td>
        </tr>
        <tr>
            <th>{{ __('print.amount_in_words') }}</th>
            <td>{{ AmountInWords::dollars($voucher['amount']) }}</td>
        </tr>
        <tr>
            <th>{{ __('print.payment_method') }}</th>
            <td><bdi>{{ $voucher['method'] }}</bdi></td>
        </tr>
        <tr>
            <th>{{ __('print.receipt_for') }}</th>
            <td><bdi>{{ $voucher['for'] }}</bdi></td>
        </tr>
        @if ($voucher['note'])
            <tr>
                <th>{{ __('print.notes') }}</th>
                <td class="pre-line"><bdi>{{ $voucher['note'] }}</bdi></td>
            </tr>
        @endif
    </table>

    <table class="receipt-signatures">
        <tr>
            <th>{{ $voucher['is_receipt'] ? __('print.voucher_payer') : __('print.voucher_recipient') }}</th>
            <th>{{ __('print.voucher_accountant') }}</th>
        </tr>
        <tr>
            <td></td>
            <td><bdi>{{ $voucher['accountant'] }}</bdi></td>
        </tr>
    </table>

    @include('print.partials.footer-note')
</div>
