@use('App\Support\PrintFormat')
@use('App\Support\WeeklyPlanBuilder')
{{-- Weekly plan, money (admin and accounting): to collect this week, customers late to pay, owed to suppliers. --}}
@include('print.weekly-plan.head', ['section' => 'money'])

<table class="totals plan-figures">
    <colgroup>
        <col style="width: 70%">
        <col style="width: 30%">
    </colgroup>
    <tr>
        <th>{{ __('print.weekly_plan.to_collect_week') }}</th>
        <td class="price"><span class="num">{{ PrintFormat::money($content['to_collect']) }}</span></td>
    </tr>
    @isset($content['owed_to_suppliers'])
        <tr>
            <th>{{ __('print.weekly_plan.owed_to_suppliers') }}</th>
            <td class="price"><span class="num">{{ PrintFormat::money($content['owed_to_suppliers']) }}</span></td>
        </tr>
    @endisset
</table>

<h2 class="plan-subtitle">{{ __('print.weekly_plan.stale_customers', ['days' => WeeklyPlanBuilder::STALE_PAYMENT_DAYS]) }}</h2>

<table class="log route plan">
    <colgroup>
        <col style="width: 6%">
        <col style="width: 38%">
        <col style="width: 20%">
        <col style="width: 18%">
        <col style="width: 18%">
    </colgroup>
    <thead>
        <tr>
            <th>#</th>
            <th>{{ __('print.customer_name') }}</th>
            <th>{{ __('print.weekly_plan.phone') }}</th>
            <th>{{ __('print.weekly_plan.last_payment') }}</th>
            <th>{{ __('print.weekly_plan.balance') }}</th>
        </tr>
    </thead>
    <tbody>
        @forelse ($content['stale_customers'] as $customer)
            <tr>
                <td class="num-cell"><span class="num">{{ $loop->iteration }}</span></td>
                <td><b><bdi>{{ $customer['name'] }}</bdi></b></td>
                <td class="num-cell"><span class="num">{{ $customer['phone'] }}</span></td>
                <td class="num-cell">
                    @if ($customer['last_payment_on'])
                        <span class="num">{{ PrintFormat::isoDate($customer['last_payment_on']) }}</span>
                    @else
                        {{ __('print.weekly_plan.never_paid') }}
                    @endif
                </td>
                <td class="price"><span class="num">{{ PrintFormat::money($customer['balance']) }}</span></td>
            </tr>
        @empty
            <tr><td colspan="5">{{ __('print.weekly_plan.empty') }}</td></tr>
        @endforelse
    </tbody>
</table>
