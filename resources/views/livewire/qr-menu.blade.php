@php
    use App\Services\Money\MoneyFormatter as M;
@endphp
<div class="wrap" @if ($placed !== []) wire:poll.15s @endif>
    <header>
        <h1>{{ $shop }}<small>{{ $branch }}@if ($table) · {{ __('qr.table', ['name' => $table]) }}@endif</small></h1>
        <div class="lang">
            <button type="button" wire:click="setLocale('km')" @class(['on' => $locale === 'km'])>ខ្មែរ</button>
            <button type="button" wire:click="setLocale('en')" @class(['on' => $locale === 'en'])>EN</button>
        </div>
    </header>

    @if ($categories !== [])
        <nav class="tabs">
            @foreach ($categories as $category)
                <a href="#c{{ $category['id'] }}">{{ $category['name'] }}</a>
            @endforeach
        </nav>
    @endif

    @if ($error)
        <div class="msg bad" role="alert">{{ $error }}</div>
    @elseif ($flash)
        <div class="msg ok" role="status">{{ $flash }}</div>
    @endif

    @foreach ($placed as $order)
        <div class="orders">
            <div class="row" style="border:0;padding-top:0">
                <strong>{{ __('qr.your_order', ['number' => $order['number']]) }}</strong>
                <span class="badge {{ $order['status'] }}">{{ __('qr.status.'.$order['status']) }}</span>
            </div>
            <div class="muted">{{ implode(', ', $order['items']) }}</div>
            <div class="muted">{{ M::usd($order['total_usd_cents']) }} · {{ M::khr($order['total_khr']) }}</div>
        </div>
    @endforeach

    @forelse ($categories as $category)
        <section id="c{{ $category['id'] }}">
            <h2>{{ $category['name'] }}</h2>
            @foreach ($category['products'] as $product)
                <button type="button" class="item" wire:click="pick({{ $product['id'] }})">
                    @if ($product['image_url'])
                        <img src="{{ $product['image_url'] }}" alt="" loading="lazy">
                    @endif
                    <span class="t">
                        <strong>{{ $product['name'] }}</strong>
                        @if ($product['description'])
                            <span class="d">{{ $product['description'] }}</span>
                        @endif
                    </span>
                    <span class="price">{{ M::usd($product['price_usd_cents']) }}<small>{{ M::khr($product['price_khr']) }}</small></span>
                </button>
            @endforeach
        </section>
    @empty
        <p class="msg">{{ __('qr.empty') }}</p>
    @endforelse

    @if ($lines !== [])
        <div class="bar">
            <div class="in">
                <button type="button" class="btn" wire:click="$set('showCart', true)">
                    {{ __('qr.view_cart', ['count' => array_sum(array_column($cart, 'qty'))]) }} · {{ M::usd($totals->totalCents) }}
                </button>
            </div>
        </div>
    @endif

    @if ($picked)
        <div class="sheet-bg" wire:click.self="closePick">
            <div class="sheet" role="dialog" aria-modal="true">
                <h3>{{ $picked['name'] }}</h3>
                @if ($picked['description'])
                    <p class="muted">{{ $picked['description'] }}</p>
                @endif

                @if ($picked['variants'] !== [])
                    <div class="grp">{{ __('qr.size') }}</div>
                    <button type="button" @class(['opt', 'on' => $pickVariant === null]) wire:click="$set('pickVariant', null)">
                        <span>{{ __('qr.standard') }}</span><span>{{ M::usd($picked['price_usd_cents']) }}</span>
                    </button>
                    @foreach ($picked['variants'] as $variant)
                        <button type="button" @class(['opt', 'on' => $pickVariant === $variant['id']]) wire:click="$set('pickVariant', {{ $variant['id'] }})">
                            <span>{{ $variant['name'] }}</span><span>{{ M::usd($variant['price_usd_cents']) }}</span>
                        </button>
                    @endforeach
                @endif

                @foreach ($picked['groups'] as $group)
                    <div class="grp">{{ $group['name'] }}
                        <small>
                            @if ($group['min'] > 0) {{ __('qr.required') }} @endif
                            @if ($group['max'] > 1) {{ __('qr.choose_up_to', ['max' => $group['max']]) }} @endif
                        </small>
                    </div>
                    @foreach ($group['modifiers'] as $modifier)
                        <button type="button" @class(['opt', 'on' => in_array($modifier['id'], $pickModifiers, true)])
                            wire:click="toggleModifier({{ $modifier['id'] }}, {{ $group['id'] }}, {{ $group['max'] }})">
                            <span>{{ $modifier['name'] }}</span>
                            <span>@if ($modifier['price_usd_cents'] > 0) +{{ M::usd($modifier['price_usd_cents']) }} @endif</span>
                        </button>
                    @endforeach
                @endforeach

                <div class="grp">{{ __('qr.note') }}</div>
                <input type="text" maxlength="120" wire:model="pickNotes" placeholder="{{ __('qr.note_hint') }}">

                <div class="row" style="border:0;margin-top:12px">
                    <div class="qty">
                        <button type="button" wire:click="$set('pickQty', {{ max(1, $pickQty - 1) }})" aria-label="−">−</button>
                        <strong>{{ $pickQty }}</strong>
                        <button type="button" wire:click="$set('pickQty', {{ min(\App\Actions\QrMenu\PlaceQrOrder::MAX_QTY, $pickQty + 1) }})" aria-label="+">+</button>
                    </div>
                    <button type="button" class="btn" style="width:auto;flex:1" wire:click="addToCart" wire:loading.attr="disabled">{{ __('qr.add') }}</button>
                </div>
            </div>
        </div>
    @endif

    @if ($showCart && $lines !== [])
        <div class="sheet-bg" wire:click.self="$set('showCart', false)">
            <div class="sheet" role="dialog" aria-modal="true">
                <h3>{{ __('qr.cart') }}</h3>
                @foreach ($lines as $row)
                    @php $l = $row['line']; @endphp
                    <div class="row">
                        <div>
                            <strong>{{ $l->name[$locale] ?? reset($l->name) }}</strong>
                            @if ($l->variantName) <span class="muted">· {{ $l->variantName[$locale] ?? reset($l->variantName) }}</span> @endif
                            @if ($l->modifiers !== [])
                                <div class="muted">{{ implode(', ', array_map(fn ($m) => $m['name'][$locale] ?? reset($m['name']), $l->modifiers)) }}</div>
                            @endif
                            @if ($l->input->notes) <div class="muted">“{{ $l->input->notes }}”</div> @endif
                            <div class="qty" style="margin-top:6px">
                                <button type="button" wire:click="changeQty('{{ $row['key'] }}', -1)" aria-label="−">−</button>
                                <strong>{{ $l->input->qty }}</strong>
                                <button type="button" wire:click="changeQty('{{ $row['key'] }}', 1)" aria-label="+">+</button>
                            </div>
                        </div>
                        <div class="price">{{ M::usd($row['total_usd_cents']) }}</div>
                    </div>
                @endforeach

                @if ($totals->serviceCents > 0)
                    <div class="row"><span>{{ __('qr.service') }}</span><span>{{ M::usd($totals->serviceCents) }}</span></div>
                @endif
                @if ($totals->taxCents > 0)
                    <div class="row"><span>{{ __('qr.vat') }}</span><span>{{ M::usd($totals->taxCents) }}</span></div>
                @endif
                <div class="row total"><span>{{ __('qr.total') }}</span><span class="price">{{ M::usd($totals->totalCents) }}<small>{{ M::khr($totals->totalKhr) }}</small></span></div>

                <div class="grp">{{ __('qr.order_note') }}</div>
                <textarea rows="2" maxlength="255" wire:model="notes" placeholder="{{ __('qr.order_note_hint') }}"></textarea>

                @if ($error)
                    <div class="msg bad" style="margin:12px 0" role="alert">{{ $error }}</div>
                @endif

                <p class="muted">{{ __('qr.pay_at_counter') }}</p>
                <button type="button" class="btn" wire:click="placeOrder" wire:loading.attr="disabled">{{ __('qr.place') }}</button>
                <button type="button" class="btn ghost" style="margin-top:8px" wire:click="$set('showCart', false)">{{ __('qr.keep_browsing') }}</button>
            </div>
        </div>
    @endif
</div>
