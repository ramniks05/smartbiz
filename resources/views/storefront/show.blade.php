@use('App\Modules\Ordering\Enums\Fulfilment')
@use('App\Modules\Ordering\Services\ShopOrderSettings')
@use('App\Modules\Shared\Support\Money')

@extends('storefront.layout')

@php
    $selectedFulfilment = old('fulfilment', $fulfilmentOptions[0]->value);
    $copy = $copy ?? [
        'catalog' => 'Menu',
        'catalog_lower' => 'menu',
        'placeholder' => '🍽️',
        'notes_example' => 'Jaise: kam teekha',
        'theme' => 'kitchen',
    ];
@endphp

@section('title', $vendor->business_name)
@section('body_class', $copy['theme'])

@section('content')
    <header class="shop">
        <h1>{{ $vendor->business_name }}</h1>
        <p>Shop code {{ $vendor->shop_code }}{{ $vendor->city ? ' · '.$vendor->city : '' }}</p>
        @if (! empty($vendor->settings['tagline']))
            <p>{{ $vendor->settings['tagline'] }}</p>
        @endif
        @if ($vendor->address)
            <p>{{ $vendor->address }}</p>
        @endif
        @if (! empty($instagramUrl) || ! empty($facebookUrl))
            <div class="socials">
                @if (! empty($instagramUrl))
                    <a href="{{ $instagramUrl }}" target="_blank" rel="noopener noreferrer">Instagram</a>
                @endif
                @if (! empty($facebookUrl))
                    <a href="{{ $facebookUrl }}" target="_blank" rel="noopener noreferrer">Facebook</a>
                @endif
            </div>
        @endif
    </header>

    <form method="POST" action="{{ $placeOrderUrl }}" class="page" id="order-form">
        @csrf

        @if ($errors->any())
            <div class="errors">
                <ul>
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (! $vendor->is_accepting_orders)
            <div class="errors">{{ $vendor->business_name }} abhi naye orders nahi le raha hai.</div>
        @endif

        @if ($repeatQuantities !== [] && ! $errors->any())
            <div class="repeat">
                <div class="repeat-text">
                    <strong>🔁 Pichhla order</strong>
                    <small>{{ $products->whereIn('id', array_keys($repeatQuantities))->map(fn ($product) => $repeatQuantities[$product->id].' x '.$product->name)->implode(', ') }}</small>
                </div>
                <button type="button" class="btn-light" id="repeat-order" data-quantities='@json($repeatQuantities)'>Wahi phir se</button>
            </div>
        @endif

        @if ($products->isEmpty())
            <h2>{{ $copy['catalog'] }}</h2>
            <div class="card"><p class="muted center">{{ $copy['catalog'] }} abhi taiyaar ho raha hai.</p></div>
        @endif

        @php
            $unsectionedLabel = $products->contains(fn ($product) => $product->category !== null) ? 'Aur items' : $copy['catalog'];
            $sections = $products->groupBy(fn ($product) => $product->category?->name ?? $unsectionedLabel);
        @endphp

        @if ($sections->count() > 1)
            <nav class="cats" aria-label="{{ $copy['catalog'] }} sections">
                @foreach ($sections as $section => $sectionProducts)
                    <a href="#section-{{ $loop->index }}">{{ $section }}</a>
                @endforeach
            </nav>
        @endif

        @foreach ($sections as $section => $sectionProducts)
        <h2 id="section-{{ $loop->index }}">{{ $section }}</h2>
        <div class="card">
            @foreach ($sectionProducts as $product)
                @php
                    $variants = $product->variants;
                    $imageUrl = $product->imageUrl();
                    $productUrl = route('menu.product', [$vendor->shop_code, $product->id]);
                    $shareText = isset($productShare) ? $productShare->text($vendor, $product) : $product->name;
                    $detailBits = array_filter([
                        $product->properties['fabric'] ?? null,
                        $product->properties['color'] ?? null,
                    ]);
                    $isService = $product->isService();
                    $canOpenProduct = ($copy['theme'] ?? '') === 'boutique' && ! $isService;
                    $placeholder = $isService ? '✂️' : $copy['placeholder'];
                @endphp

                @if ($variants->isEmpty())
                    @php
                        $isSelected = (bool) old("items.{$product->id}.selected");
                        $quantity = (int) old("items.{$product->id}.quantity", 1) ?: 1;
                    @endphp
                    <div class="item {{ $isSelected ? 'selected' : '' }}" data-price="{{ $product->price_paise }}">
                        <input type="checkbox" name="items[{{ $product->id }}][selected]" value="1" id="item-{{ $product->id }}" @checked($isSelected) aria-label="Select {{ $product->name }}">
                        <div class="item-main">
                            <div class="item-name">
                                @if (isset($product->properties['food_preference']))
                                    <span class="diet {{ $product->properties['food_preference'] }}" title="{{ str_replace('_', ' ', $product->properties['food_preference']) }}"></span>
                                @endif
                                {{ $product->name }}
                            </div>
                            @if ($isService)
                                <div class="item-desc">Service · chahiye to ADD karein, nahi to skip karein</div>
                            @endif
                            @if ($product->description)
                                <div class="item-desc">{{ $product->description }}</div>
                            @endif
                            @if ($detailBits !== [])
                                <div class="item-desc">{{ implode(' · ', $detailBits) }}</div>
                            @endif
                            <div class="item-price">{{ Money::format($product->price_paise) }}</div>
                            @if ($canOpenProduct)
                                <div class="item-actions">
                                    <a href="{{ $productUrl }}">Open</a>
                                    <button type="button" class="share-product" data-share-title="{{ $product->name }}" data-share-text="{{ $shareText }}" data-share-url="{{ $productUrl }}">Share</button>
                                </div>
                            @endif
                        </div>
                        <div class="item-side">
                            @if ($imageUrl)
                                @if ($canOpenProduct)
                                    <a class="item-photo-link" href="{{ $productUrl }}"><img class="item-photo" src="{{ $imageUrl }}" alt="{{ $product->name }}" width="108" height="96" loading="lazy"></a>
                                @else
                                    <img class="item-photo" src="{{ $imageUrl }}" alt="{{ $product->name }}" width="108" height="96" loading="lazy">
                                @endif
                            @else
                                <div class="item-photo placeholder" aria-hidden="true">{{ $placeholder }}</div>
                            @endif
                            <button type="button" class="add-btn" data-add="{{ $product->id }}">ADD</button>
                            <div class="stepper">
                                <button type="button" data-step="-1" aria-label="Kam karein">−</button>
                                <input type="number" inputmode="numeric" name="items[{{ $product->id }}][quantity]" value="{{ $quantity }}" min="1" max="{{ ShopOrderSettings::MAX_QUANTITY_PER_ITEM }}" aria-label="Quantity">
                                <button type="button" data-step="1" aria-label="Badhayein">+</button>
                            </div>
                        </div>
                    </div>
                @else
                    <div class="item-group">
                        <div class="item-group-head">
                            @if ($imageUrl)
                                @if ($canOpenProduct)
                                    <a class="item-photo-link" href="{{ $productUrl }}"><img class="item-photo" src="{{ $imageUrl }}" alt="{{ $product->name }}" width="108" height="96" loading="lazy"></a>
                                @else
                                    <img class="item-photo" src="{{ $imageUrl }}" alt="{{ $product->name }}" width="108" height="96" loading="lazy">
                                @endif
                            @else
                                <div class="item-photo placeholder" aria-hidden="true">{{ $copy['placeholder'] }}</div>
                            @endif
                            <div class="item-main">
                                <div class="item-name">{{ $product->name }}</div>
                                @if ($product->description)
                                    <div class="item-desc">{{ $product->description }}</div>
                                @endif
                                @if ($detailBits !== [])
                                    <div class="item-desc">{{ implode(' · ', $detailBits) }}</div>
                                @endif
                                @if ($canOpenProduct)
                                    <div class="item-actions">
                                        <a href="{{ $productUrl }}">Open</a>
                                        <button type="button" class="share-product" data-share-title="{{ $product->name }}" data-share-text="{{ $shareText }}" data-share-url="{{ $productUrl }}">Share</button>
                                    </div>
                                @endif
                            </div>
                        </div>
                        @foreach ($variants as $variant)
                            @php
                                $lineKey = 'v'.$variant->id;
                                $isSelected = (bool) old("items.{$lineKey}.selected");
                                $quantity = (int) old("items.{$lineKey}.quantity", 1) ?: 1;
                            @endphp
                            <div class="item size-item {{ $isSelected ? 'selected' : '' }}" data-price="{{ $variant->price_paise }}">
                                <input type="hidden" name="items[{{ $lineKey }}][product_id]" value="{{ $product->id }}">
                                <input type="hidden" name="items[{{ $lineKey }}][variant_id]" value="{{ $variant->id }}">
                                <input type="checkbox" name="items[{{ $lineKey }}][selected]" value="1" id="item-{{ $lineKey }}" @checked($isSelected) aria-label="Select {{ $product->name }} {{ $variant->name }}">
                                <div class="item-main">
                                    <div class="item-name">Size {{ $variant->name }}</div>
                                    <div class="item-price">{{ Money::format($variant->price_paise) }}</div>
                                </div>
                                <div class="item-side compact">
                                    <button type="button" class="add-btn" data-add="{{ $lineKey }}">ADD</button>
                                    <div class="stepper">
                                        <button type="button" data-step="-1" aria-label="Kam karein">−</button>
                                        <input type="number" inputmode="numeric" name="items[{{ $lineKey }}][quantity]" value="{{ $quantity }}" min="1" max="{{ ShopOrderSettings::MAX_QUANTITY_PER_ITEM }}" aria-label="Quantity">
                                        <button type="button" data-step="1" aria-label="Badhayein">+</button>
                                    </div>
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            @endforeach
        </div>
        @endforeach

        <h2>Aapki details</h2>
        <div class="card">
            <label class="field" for="customer_name">Naam</label>
            <input type="text" id="customer_name" name="customer_name" value="{{ old('customer_name', $customer?->name) }}" required maxlength="100" autocomplete="name">

            @if ($askForPhone)
                <label class="field" for="phone_number">WhatsApp number</label>
                <input type="tel" id="phone_number" name="phone_number" value="{{ old('phone_number') }}" required maxlength="20" inputmode="tel" autocomplete="tel" placeholder="98XXXXXXXX">
            @endif

            <label class="field">Order kaise lenge?</label>
            <div class="choices">
                @foreach ($fulfilmentOptions as $option)
                    <label class="choice">
                        <input type="radio" name="fulfilment" value="{{ $option->value }}" @checked($selectedFulfilment === $option->value)>
                        {{ $option === Fulfilment::Delivery ? 'Delivery' : 'Pickup' }}
                    </label>
                @endforeach
            </div>
            @if ($deliveryFeePaise > 0 && in_array(Fulfilment::Delivery, $fulfilmentOptions, true))
                <div class="hint">Delivery charge {{ Money::format($deliveryFeePaise) }}</div>
            @endif
            @if ($pickupInstructions)
                <div class="hint">Pickup: {{ $pickupInstructions }}</div>
            @endif

            <div id="address-block" @if ($selectedFulfilment !== Fulfilment::Delivery->value) hidden @endif>
                <label class="field" for="delivery_address">Delivery address</label>
                <textarea id="delivery_address" name="delivery_address" maxlength="500" autocomplete="street-address">{{ old('delivery_address', $customer?->last_delivery_address) }}</textarea>
            </div>

            <label class="field" for="notes">Note (optional)</label>
            <input type="text" id="notes" name="notes" value="{{ old('notes') }}" maxlength="500" placeholder="{{ $copy['notes_example'] }}">

            <div class="hint">Payment: Cash on Delivery / pickup par</div>
            @if ($minimumOrderPaise > 0)
                <div class="hint">Minimum order {{ Money::format($minimumOrderPaise) }}</div>
            @endif
        </div>

        <div class="bar">
            <div class="bar-inner">
                <div class="bar-total">
                    <small id="item-count">Koi item select nahi</small>
                    <strong id="total">₹0</strong>
                </div>
                <button type="submit" class="btn" id="submit" disabled>Order karein</button>
            </div>
        </div>
    </form>

    <script>
        (function () {
            var form = document.getElementById('order-form');
            var deliveryFee = {{ $deliveryFeePaise }};
            var minimum = {{ $minimumOrderPaise }};
            var acceptingOrders = {{ $vendor->is_accepting_orders ? 'true' : 'false' }};

            function rupees(paise) {
                return '₹' + (paise % 100 === 0 ? (paise / 100).toLocaleString('en-IN') : (paise / 100).toFixed(2));
            }

            function fulfilment() {
                var checked = form.querySelector('input[name=fulfilment]:checked');
                return checked ? checked.value : 'pickup';
            }

            function refresh() {
                var subtotal = 0, count = 0;
                form.querySelectorAll('.item').forEach(function (item) {
                    var box = item.querySelector('input[type=checkbox]');
                    var qty = item.querySelector('.stepper input');
                    item.classList.toggle('selected', box.checked);
                    if (box.checked) {
                        var quantity = Math.max(1, parseInt(qty.value, 10) || 1);
                        subtotal += quantity * parseInt(item.dataset.price, 10);
                        count += quantity;
                    }
                });
                var isDelivery = fulfilment() === 'delivery';
                document.getElementById('address-block').hidden = !isDelivery;
                var total = subtotal + (isDelivery && subtotal > 0 ? deliveryFee : 0);
                document.getElementById('total').textContent = rupees(total);
                document.getElementById('item-count').textContent = count === 0 ? 'Koi item select nahi' : count + ' item' + (count > 1 ? 's' : '');
                document.getElementById('submit').disabled = !acceptingOrders || count === 0 || subtotal < minimum;
            }

            form.addEventListener('change', refresh);
            form.addEventListener('input', refresh);
            form.querySelectorAll('.add-btn').forEach(function (button) {
                button.addEventListener('click', function () {
                    var box = document.getElementById('item-' + button.dataset.add);
                    box.checked = true;
                    refresh();
                });
            });
            form.querySelectorAll('.stepper button').forEach(function (button) {
                button.addEventListener('click', function () {
                    var input = button.parentElement.querySelector('input');
                    var box = button.closest('.item').querySelector('input[type=checkbox]');
                    var next = (parseInt(input.value, 10) || 1) + parseInt(button.dataset.step, 10);
                    if (next < 1) {
                        box.checked = false;
                        input.value = 1;
                    } else {
                        input.value = Math.min(parseInt(input.max, 10), next);
                    }
                    refresh();
                });
            });
            var repeatButton = document.getElementById('repeat-order');
            if (repeatButton) {
                repeatButton.addEventListener('click', function () {
                    var quantities = JSON.parse(repeatButton.dataset.quantities);
                    Object.keys(quantities).forEach(function (productId) {
                        var box = document.getElementById('item-' + productId);
                        if (box) {
                            box.checked = true;
                            box.closest('.item').querySelector('.stepper input').value = quantities[productId];
                        }
                    });
                    repeatButton.textContent = '✓ Select ho gaya';
                    refresh();
                });
            }
            form.addEventListener('submit', function () {
                document.getElementById('submit').disabled = true;
                document.getElementById('submit').textContent = 'Bhej rahe hain...';
            });
            document.querySelectorAll('.share-product').forEach(function (button) {
                button.addEventListener('click', function () {
                    var payload = { title: button.dataset.shareTitle, text: button.dataset.shareText, url: button.dataset.shareUrl };
                    if (navigator.share) {
                        navigator.share(payload).catch(function () {});
                        return;
                    }
                    if (navigator.clipboard) {
                        navigator.clipboard.writeText(payload.text).then(function () {
                            button.textContent = 'Copied';
                        });
                    }
                });
            });
            refresh();
        })();
    </script>
@endsection
