{{-- One photo of a supplier order line on its own page, large, in colour. No cap: the supplier must see them all. --}}
<section class="supplier-photo-page">
    <p class="supplier-photo-caption"><b>(<span class="num">{{ $number }}</span>) <bdi>{{ $line->description }}</bdi></b> <span>{{ __('print.photo_of', ['n' => $position, 'total' => $count]) }}</span></p>
    <img class="supplier-photo" src="{{ $photo->getUrl() }}" alt="">
</section>
