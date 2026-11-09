@use('App\Support\PrintFormat')
@php($set = PrintFormat::photos($media))

@if ($set['urls'] !== [])
    <div class="photos photos-{{ count($set['urls']) }}">
        @foreach ($set['urls'] as $url)
            <img class="photo" src="{{ $url }}" alt="">
        @endforeach
        @if ($set['more'] > 0)
            <span class="photos-more">{{ __('print.more_photos', ['count' => $set['more']]) }}</span>
        @endif
    </div>
@endif
