@use('App\Support\PrintFormat')
@use('Carbon\CarbonImmutable')
{{-- The top of every weekly plan sheet: brand, section, week and when the snapshot was taken. --}}
<header class="list-head plan-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>
        {{ __('print.weekly_plan.title') }}: {{ __('weekly_plan.sections.'.$section) }}
        <span class="sheet-date">
            <span class="num">{{ PrintFormat::isoDate($plan['week_start']) }}</span>
            {{ __('print.weekly_plan.to') }}
            <span class="num">{{ PrintFormat::isoDate($plan['week_end']) }}</span>
        </span>
    </h1>
    <span class="plan-generated">
        {{ __('print.weekly_plan.generated_on') }}
        <span class="num">{{ CarbonImmutable::parse($plan['generated_at'])->timezone(config('app.timezone'))->format('d/m/Y H:i') }}</span>
    </span>
</header>
