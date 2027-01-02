@use('App\Modules\Shared\Support\Money')

@extends('storefront.layout')

@section('title', $product->name.' · '.$vendor->business_name)
@section('body_class', $copy['theme'])

@section('content')
    @php
        $imageUrl = $product->imageUrl();
        $detailBits = array_filter([
            $product->properties['fabric'] ?? null,
            $product->properties['color'] ?? null,
            $product->properties['occasion'] ?? null,
        ]);
        $price = $product->variants->min('price_paise') ?? $product->price_paise;
    @endphp

    <header class="shop">
        <h1>{{ $vendor->business_name }}</h1>
        <p>Shop code {{ $vendor->shop_code }}{{ $vendor->city ? ' · '.$vendor->city : '' }}</p>
        @if (! empty($vendor->settings['tagline']))
            <p>{{ $vendor->settings['tagline'] }}</p>
        @endif
        @if ($vendor->address)
            <p>{{ $vendor->address }}</p>
        @endif
        @if ($instagramUrl || $facebookUrl)
            <div class="socials">
                @if ($instagramUrl)
                    <a href="{{ $instagramUrl }}" target="_blank" rel="noopener noreferrer">Instagram</a>
                @endif
                @if ($facebookUrl)
                    <a href="{{ $facebookUrl }}" target="_blank" rel="noopener noreferrer">Facebook</a>
                @endif
            </div>
        @endif
    </header>

    <div class="page product-body">
        <a class="back" href="{{ $catalogueUrl }}">← {{ $copy['catalog'] }}</a>

        <div class="product-hero">
            @if ($imageUrl)
                <img id="product-photo" src="{{ $imageUrl }}" alt="{{ $product->name }}">
            @else
                <div class="placeholder" aria-hidden="true">{{ $copy['placeholder'] }}</div>
            @endif
        </div>

        <div class="card" style="margin-top: 12px; padding: 16px;">
            <div class="item-name">{{ $product->name }}</div>
            @if ($product->category)
                <div class="item-desc">{{ $product->category->name }}</div>
            @endif
            @if ($product->description)
                <div class="item-desc">{{ $product->description }}</div>
            @endif
            @if ($detailBits !== [])
                <div class="item-desc">{{ implode(' · ', $detailBits) }}</div>
            @endif
            @if ($product->properties['care_notes'] ?? null)
                <div class="item-desc">{{ $product->properties['care_notes'] }}</div>
            @endif
            <div class="item-price">{{ Money::format((int) $price) }}</div>

            @if ($product->isService())
                <div class="item-desc" style="margin-top: 10px;">Yeh service catalogue par ADD karke order ke saath le sakte hain.</div>
            @endif

            @if ($product->variants->isNotEmpty())
                <div class="item-desc" style="margin-top: 10px;">
                    Sizes:
                    {{ $product->variants->map(fn ($variant) => $variant->name.' · '.Money::format($variant->price_paise))->implode(', ') }}
                </div>
            @endif

            <div class="item-actions">
                <a href="{{ $catalogueUrl }}">Order</a>
                <button type="button" class="btn share-btn" id="share-product" data-share-title="{{ $product->name }}" data-share-text="{{ $shareText }}" data-share-url="{{ $shareUrl }}">Share</button>
            </div>
        </div>
    </div>

    @if ($imageUrl)
        <div class="lightbox" id="lightbox" role="dialog" aria-label="{{ $product->name }} full size">
            <img src="{{ $imageUrl }}" alt="{{ $product->name }}">
        </div>
    @endif

    <script>
        (function () {
            var photo = document.getElementById('product-photo');
            var lightbox = document.getElementById('lightbox');
            if (photo && lightbox) {
                photo.addEventListener('click', function () { lightbox.classList.add('open'); });
                lightbox.addEventListener('click', function () { lightbox.classList.remove('open'); });
            }
            var share = document.getElementById('share-product');
            share.addEventListener('click', function () {
                var payload = { title: share.dataset.shareTitle, text: share.dataset.shareText, url: share.dataset.shareUrl };
                if (navigator.share) {
                    navigator.share(payload).catch(function () {});
                    return;
                }
                if (navigator.clipboard) {
                    navigator.clipboard.writeText(payload.text).then(function () {
                        share.textContent = 'Copied';
                    });
                }
            });
        })();
    </script>
@endsection
