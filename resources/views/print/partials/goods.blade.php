{{-- A preform's lines in a few words: LineSummary::all(). The showroom orders log also passes
     `destinations` (LineDestinations, indexed like the lines): where each line went. --}}
@use('App\Support\LineDestinations')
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
        @php($where = ($destinations ?? [])[$loop->index] ?? [])
        @if ($where !== [])
            <div class="line-sub">
                @foreach ($where as $destination)
                    <bdi>{{ LineDestinations::describe($destination) }}</bdi>@if (! $loop->last) · @endif
                @endforeach
            </div>
        @endif
    </div>
@endforeach
