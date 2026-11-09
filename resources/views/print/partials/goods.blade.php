{{-- A preform's lines in a few words: LineSummary::all() --}}
@foreach ($lines as $line)
    <div class="goods">
        <b><bdi>{{ $line['name'] }}</bdi></b>
        @if ($line['kind'] === 'set')
            · {{ __('showroom_display.full_set') }}
        @endif
        @if ($line['kind'] !== 'pieces' && $line['quantity'] > 1)
            <span class="num">× {{ $line['quantity'] }}</span>
        @endif
        @if ($line['kind'] === 'pieces')
            ·
            @foreach ($line['pieces'] as $piece)
                <bdi>{{ $piece['name'] }}</bdi> <span class="num">× {{ $piece['quantity'] }}</span>@if (! $loop->last)،@endif
            @endforeach
        @endif
        @if ($line['color'])
            · <bdi>{{ $line['color'] }}</bdi>
        @endif
    </div>
@endforeach
