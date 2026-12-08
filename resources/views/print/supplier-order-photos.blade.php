{{-- Every photo of a supplier order line, large, in colour. No cap: the supplier must see them all. --}}
<div class="supplier-photos">
    @foreach ($media as $photo)
        <img class="supplier-photo" src="{{ $photo->hasGeneratedConversion('medium') ? $photo->getUrl('medium') : $photo->getUrl() }}" alt="">
    @endforeach
</div>
