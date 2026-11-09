@use('App\Enums\ProductionOrderStatus')
@use('App\Support\PrintFormat')

@if ($order->status() === ProductionOrderStatus::Draft)
    <div class="mark">
        {{ __('print.draft_order') }}
        <span class="mark-note">· {{ __('print.draft_note') }}</span>
    </div>
@endif
@if ($order->cancelled_at)
    <div class="mark">
        {{ __('print.cancelled_order') }}
        @if ($order->cancel_reason)
            <span class="mark-note">· <bdi>{{ $order->cancel_reason }}</bdi></span>
        @endif
    </div>
@endif
@if ($order->updated_after_sending_at)
    <div class="mark">
        {{ __('production_orders.updated_after_sending') }}
        <span class="mark-note">· <span class="num">{{ PrintFormat::date($order->updated_after_sending_at) }}</span></span>
    </div>
@endif
