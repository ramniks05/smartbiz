@use('App\Modules\Ordering\Enums\Fulfilment')
@use('App\Modules\Shared\Support\Money')

@extends('storefront.layout')

@section('title', 'Order #'.$order->order_number)

@section('content')
    <main class="page">
        <div class="center">
            <div class="big-emoji">✅</div>
            <h1 style="margin:0">Order #{{ $order->order_number }} bhej diya!</h1>
            <p class="muted">{{ $vendor->business_name }} jaldi confirm karega. Updates aapko WhatsApp par milenge.</p>
        </div>

        <h2>Order summary</h2>
        <div class="card">
            @foreach ($order->items as $item)
                <div class="row">
                    <span>{{ $item->quantity }} × {{ $item->name }}</span>
                    <span>{{ Money::format($item->line_total_paise) }}</span>
                </div>
            @endforeach
            @if ($order->delivery_fee_paise > 0)
                <div class="row muted">
                    <span>Delivery</span>
                    <span>{{ Money::format($order->delivery_fee_paise) }}</span>
                </div>
            @endif
            <div class="row total">
                <span>Total</span>
                <span>{{ Money::format($order->total_paise) }}</span>
            </div>
        </div>

        <h2>Details</h2>
        <div class="card">
            <div class="row"><span class="muted">Naam</span><span>{{ $order->customer_name }}</span></div>
            <div class="row"><span class="muted">{{ $order->fulfilment === Fulfilment::Delivery ? 'Delivery' : 'Pickup' }}</span><span>{{ $order->delivery_address ?? 'Dukaan se' }}</span></div>
            <div class="row"><span class="muted">Payment</span><span>Cash on Delivery</span></div>
        </div>

        <p class="center muted" style="margin-top:24px">Ab aap yeh page band karke WhatsApp par wapas ja sakte hain.</p>
    </main>
@endsection
