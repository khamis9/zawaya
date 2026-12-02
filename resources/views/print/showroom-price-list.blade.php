@use('App\Enums\SaleUnit')
@use('App\Support\PrintFormat')

<header class="list-head">
    <img class="brand" src="{{ asset('brand/zawaya-logo-black.svg') }}" alt="{{ config('app.name') }}">
    <h1>{{ __('print.price_list_title') }}</h1>
    <span class="num">{{ PrintFormat::date($date) }}</span>
</header>

@forelse ($groups as $category => $items)
    <table class="price-list">
        <colgroup>
            <col style="width: 16%">
            <col style="width: 27%">
            <col style="width: 27%">
            <col style="width: 14%">
            <col style="width: 16%">
        </colgroup>
        <thead>
            <tr>
                <th colspan="5" class="category">{{ app(\App\Support\CatalogLists::class)->categoryName($category) }}</th>
            </tr>
            <tr>
                <th>{{ __('print.photo') }}</th>
                <th>{{ __('print.model_name') }}</th>
                <th>{{ __('print.displayed') }}</th>
                <th>{{ __('print.color') }}</th>
                <th>{{ __('print.price') }}</th>
            </tr>
        </thead>
        <tbody>
            @foreach ($items as $item)
                @php($photo = $item->photo() ?? $item->furnitureModel->photo())
                <tr>
                    <td class="thumb">
                        @if ($photo)
                            <img class="photo" src="{{ $photo->hasGeneratedConversion('thumb') ? $photo->getUrl('thumb') : $photo->getUrl() }}" alt="">
                        @endif
                    </td>
                    <td><bdi>{{ $item->furnitureModel->name }}</bdi></td>
                    <td>
                        @if ($item->sale_unit === SaleUnit::Set || $item->pieces->isEmpty())
                            {{ __('showroom_display.full_set') }}
                        @else
                            @foreach ($item->pieces as $piece)
                                <div><span class="num">{{ $piece->quantity }}</span> × <bdi>{{ $piece->piece_name }}</bdi></div>
                            @endforeach
                        @endif
                    </td>
                    <td><bdi>{{ $item->color }}</bdi></td>
                    <td class="price"><span class="num">{{ PrintFormat::money($item->price) }}</span></td>
                </tr>
            @endforeach
        </tbody>
    </table>
@empty
    <p>{{ __('print.empty_list') }}</p>
@endforelse
