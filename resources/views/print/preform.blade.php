@use('App\Enums\PaymentKind')
@use('App\Enums\PreformStatus')
@use('App\Enums\SaleUnit')
@use('App\Support\Money')
@use('App\Support\Phone')
@use('App\Support\PrintFormat')
@php
    $firstPayment = $preform->payments->first(fn ($payment): bool => $payment->kind === PaymentKind::FirstPayment && ! $payment->isVoided());
    $hasDiscount = $withMoney && Money::toCents($preform->discount_amount) > 0;
@endphp

@includeWhen($preform->status === PreformStatus::Cancelled, 'print.partials.watermark', ['text' => __('print.cancelled_preform')])

<div data-fills-page>
    @include('print.partials.letterhead')

    <header class="preform-head">
        <div>
            <div class="preform-top">
                <div>
                    <p class="field"><b>{{ __('print.order_number') }}:</b><span class="value num">{{ $preform->number }}</span></p>
                    <p class="field"><b>{{ __('print.order_date') }}:</b><span class="value num">{{ PrintFormat::date($preform->order_date) }}</span></p>
                    <p class="field"><b>{{ __('print.delivery_date') }}:</b><span class="value num">{{ PrintFormat::date($preform->delivery_date) }}</span></p>
                </div>
                <h1 class="preform-title">{{ __('print.preform_title') }}</h1>
            </div>
        </div>
        <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
        <div>
            <div class="field-row">
                <p class="field"><b>{{ __('print.customer_name') }}:</b><span class="value"><bdi>{{ $preform->customer->name }}</bdi></span></p>
                <p class="field"><b>{{ __('print.phone') }}:</b><span class="value num">{{ Phone::present($preform->customer->phone)['display'] ?? '' }}</span></p>
            </div>
            <p class="field"><b>{{ __('print.address') }}:</b><span class="value"><bdi>{{ PrintFormat::address($preform->customer) }}</bdi></span></p>
        </div>
    </header>

    <table class="lines">
        <colgroup>
            <col style="width: 30%">
            <col style="width: {{ $withMoney ? 52 : 70 }}%">
            @if ($withMoney)
                <col style="width: 18%">
            @endif
        </colgroup>
        <thead>
            @if ($preform->status === PreformStatus::Cancelled)
                <tr>
                    <th colspan="{{ $withMoney ? 3 : 2 }}" class="mark">
                        {{ __('print.cancelled_preform') }}
                        @if ($preform->cancel_reason)
                            <span class="mark-note">· <bdi>{{ $preform->cancel_reason }}</bdi></span>
                        @endif
                    </th>
                </tr>
            @endif
            <tr>
                <th>{{ __('print.model_name') }}</th>
                <th>{{ __('print.details') }}</th>
                @if ($withMoney)
                    <th>{{ __('print.price') }}</th>
                @endif
            </tr>
        </thead>
        <tbody>
            @foreach ($preform->lines as $line)
                <tr>
                    <td>
                        <div class="line-model"><bdi>{{ $line->item_name }}</bdi></div>
                        <div class="line-sub">
                            @if ($line->sale_unit === SaleUnit::Pieces)
                                @foreach ($line->pieces as $piece)
                                    <div><span class="num">{{ $piece->quantity }}</span> × <bdi>{{ $piece->piece_name }}</bdi></div>
                                @endforeach
                            @elseif ($line->sale_unit === SaleUnit::Set)
                                {{ __('showroom_display.full_set') }}
                                @if ($line->quantity > 1)
                                    <span class="num">× {{ $line->quantity }}</span>
                                @endif
                            @elseif ($line->quantity > 1)
                                <span class="num">× {{ $line->quantity }}</span>
                            @endif
                            @if ($line->color)
                                <div>{{ __('print.color') }}: <bdi>{{ $line->color }}</bdi></div>
                            @endif
                        </div>
                    </td>
                    <td>
                        <div class="pre-line"><bdi>{{ $line->notes }}</bdi></div>
                        @if (filled($line->remarks))
                            <div class="pre-line"><b>{{ __('print.notes') }}:</b> <bdi>{{ $line->remarks }}</bdi></div>
                        @endif
                    </td>
                    @if ($withMoney)
                        <td class="price"><span class="num">{{ PrintFormat::money($line->line_total) }}</span></td>
                    @endif
                </tr>
            @endforeach
            @if ($preform->notes)
                <tr>
                    <td colspan="{{ $withMoney ? 3 : 2 }}" class="pre-line"><b>{{ __('print.notes') }}:</b> <bdi>{{ $preform->notes }}</bdi></td>
                </tr>
            @endif
            <tr class="filler" data-filler>
                <td></td>
                <td></td>
                @if ($withMoney)
                    <td></td>
                @endif
            </tr>
        </tbody>
    </table>

    <div class="totals-block">
        <table class="totals">
            <colgroup>
                <col style="width: 30%">
                <col style="width: 34%">
                <col style="width: 18%">
                <col style="width: 18%">
            </colgroup>
            @if ($hasDiscount)
                <tr>
                    <th>{{ __('print.subtotal') }}</th>
                    <td colspan="2"></td>
                    <td class="price"><span class="num">{{ PrintFormat::money($preform->subtotal) }}</span></td>
                </tr>
                <tr>
                    <th>
                        {{ __('print.discount') }}
                        @if ($preform->discount_type?->value === 'percent')
                            <span class="num">({{ rtrim(rtrim((string) $preform->discount_value, '0'), '.') }}%)</span>
                        @endif
                    </th>
                    <td colspan="2"></td>
                    <td class="price"><span class="num">-{{ PrintFormat::money($preform->discount_amount) }}</span></td>
                </tr>
            @endif
            @if ($withMoney)
                <tr>
                    <th>{{ __('print.total') }}</th>
                    <td colspan="2"></td>
                    <td class="price"><span class="num">{{ PrintFormat::money($preform->total) }}</span></td>
                </tr>
                <tr>
                    <th>{{ __('print.first_payment') }}</th>
                    <td colspan="2"></td>
                    <td class="price"><span class="num">{{ PrintFormat::money($firstPayment?->amount) }}</span></td>
                </tr>
                <tr>
                    <th>{{ __('print.remaining') }}</th>
                    <td colspan="2"></td>
                    <td class="price"><span class="num">{{ PrintFormat::money($preform->remainingAmount()) }}</span></td>
                </tr>
            @endif
            <tr>
                <th>{{ __('print.payment_method') }}</th>
                <td colspan="3">{{ $firstPayment ? __('preforms.methods.'.$firstPayment->method->value) : '' }}</td>
            </tr>
            <tr class="signature">
                <th>{{ __('print.customer_signature') }}</th>
                <td></td>
                <th>{{ __('print.seller') }}</th>
                <td><bdi>{{ $preform->seller->name }}</bdi></td>
            </tr>
        </table>
        {{-- Inside the totals block, so the note never stands alone on a second page. --}}
        @include('print.partials.footer-note')
    </div>
</div>
