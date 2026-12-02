@use('App\Support\Money')
@use('Illuminate\Support\Carbon')
@use('App\Support\Phone')
@use('App\Support\PrintFormat')
@php($today = today()->toDateString())

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.customer_accounts_title') }}</h1>
    <span class="num">{{ PrintFormat::date($date) }}</span>
</header>

<table class="statement-summary">
    <tr>
        <th>{{ __('print.accounts_outstanding') }}</th>
        <th>{{ __('print.accounts_collected_month') }}</th>
        <th>{{ __('print.accounts_collected_today') }}</th>
    </tr>
    <tr>
        <td class="price"><b class="num">{{ PrintFormat::money($summary['outstanding']) }}</b></td>
        <td class="price"><span class="num">{{ PrintFormat::money($summary['collected_month']) }}</span></td>
        <td class="price"><span class="num">{{ PrintFormat::money($summary['collected_today']) }}</span></td>
    </tr>
</table>

<table class="log accounts-log">
    <colgroup>
        <col style="width: 22%">
        <col style="width: 12%">
        <col style="width: 12%">
        <col style="width: 11%">
        <col style="width: 11%">
        <col style="width: 11%">
        <col style="width: 11%">
        <col style="width: 10%">
    </colgroup>
    <thead>
        <tr>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.phone') }}</th>
            <th>{{ __('print.area') }}</th>
            <th>{{ __('print.statement_ordered') }}</th>
            <th>{{ __('print.statement_paid') }}</th>
            <th>{{ __('print.remaining') }}</th>
            <th>{{ __('print.last_payment') }}</th>
            <th>{{ __('print.next_payment') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($accounts as $account)
            @php($next = $account->next_payment_on === null ? null : substr((string) $account->next_payment_on, 0, 10))
            <tr>
                <td><bdi>{{ $account->name }}</bdi></td>
                <td><span class="num">{{ Phone::present($account->phone)['display'] ?? '' }}</span></td>
                <td>@if ($account->area)<bdi>{{ $account->area->name }}</bdi>@endif</td>
                <td class="price"><span class="num">{{ PrintFormat::money(Money::fromCents(Money::toCents((string) $account->ordered_total))) }}</span></td>
                <td class="price"><span class="num">{{ PrintFormat::money(Money::fromCents(Money::toCents((string) $account->paid_total))) }}</span></td>
                <td class="price"><b class="num">{{ PrintFormat::money(Money::fromCents(Money::toCents((string) $account->remaining_total))) }}</b></td>
                <td>@if ($account->last_payment_on)<span class="num">{{ PrintFormat::date(Carbon::parse($account->last_payment_on)) }}</span>@endif</td>
                <td>
                    @if ($next)
                        <span class="num">{{ PrintFormat::date(Carbon::parse($next)) }}</span>
                        @if ($next < $today)
                            <div class="line-sub">{{ __('print.overdue') }}</div>
                        @endif
                    @endif
                </td>
            </tr>
        @empty
            <tr>
                <td colspan="8">{{ __('print.empty_log') }}</td>
            </tr>
        @endforelse
    </tbody>
</table>

<p class="line-sub">{{ __('print.accounts_count', ['count' => $accounts->count()]) }}</p>
