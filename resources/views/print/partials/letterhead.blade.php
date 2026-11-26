{{-- The shop's name, address and phones (Administration › Settings), in the print language. --}}
@if (filled($business['name']) || filled($business['address']) || $business['phones'] !== [])
    <div class="letterhead">
        @if (filled($business['name']))
            <p class="letterhead-name"><bdi>{{ $business['name'] }}</bdi></p>
        @endif
        @if (filled($business['address']) || $business['phones'] !== [])
            <p class="letterhead-contact">
                @if (filled($business['address']))
                    <bdi>{{ $business['address'] }}</bdi>
                @endif
                @foreach ($business['phones'] as $phone)
                    <span class="num">{{ $phone }}</span>
                @endforeach
            </p>
        @endif
    </div>
@endif
