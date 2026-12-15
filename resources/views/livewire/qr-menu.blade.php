{{-- QR-Journey 1–3, QR-Edge 1–2, QR-Languages, QR-Branding --}}
@php
    use App\Actions\QrMenu\PlaceQrOrder;
    use App\Services\Money\MoneyFormatter as M;
    use Filament\Support\Icons\Heroicon as H;

    $tr = fn (?array $names): string => $names === null ? '' : (string) ($names[$locale] ?? $names['en'] ?? reset($names));
    $langNames = ['km' => ['ខ្មែរ', 'Khmer'], 'en' => ['English', null], 'zh' => ['中文', 'Chinese']];
    $langShort = ['km' => 'ខ្មែរ', 'en' => 'EN', 'zh' => '中文'];
    $itemCount = array_sum(array_column($cart, 'qty'));
    // Orders still worth showing on the menu: not yet paid and served.
    $active = collect($placed)->reject(fn ($o) => $o['paid'] && in_array($o['status'], ['served', 'paid'], true));
    $poll = $screen === 'order' || ($screen === 'menu' && $active->contains(fn ($o) => $o['status'] !== 'cancelled'));
    $where = $isTable ? __('qr.dine_in', ['place' => $place]) : __('qr.take_away', ['place' => $place]);
    $initial = mb_substr($shopKm ?: $shop, 0, 1);
    $statusBadge = ['received' => ['info', H::Clock], 'sent' => ['info', H::Fire], 'preparing' => ['info', H::Fire], 'ready' => ['ok', H::CheckCircle], 'served' => ['ok', H::CheckCircle], 'paid' => ['ok', H::CheckCircle], 'cancelled' => ['bad', H::XCircle]];
@endphp
<div class="qr" lang="{{ $locale }}" @if ($accent) style="--qr-accent: {{ $accent }}; --qr-accent-soft: color-mix(in srgb, {{ $accent }} 10%, white)" @endif @if ($poll) wire:poll.10s @endif>
    {{-- QR-Edge-1 network lost --}}
    <div class="qr-offline" wire:offline>
        <div class="qr-banner dark" style="margin:0;border-radius:0">
            <x-filament::icon :icon="H::SignalSlash" />
            <div><strong>{{ __('qr.offline.title') }}</strong>{{ __('qr.offline.body') }}</div>
        </div>
    </div>

    @if ($screen === 'landing' && $open)
        {{-- QR-Journey-1 · 1 Scan → landing --}}
        <div class="qr-landing">
            <div class="qr-logo lg">@if ($logo)<img src="{{ $logo }}" alt="">@else{{ $initial }}@endif</div>
            <h1>{{ $shop }}</h1>
            <p class="sub">{{ $shopKm ? $shopKm.' · ' : '' }}{{ $branch }}</p>
            <div class="badges">
                @if ($hours['until'])
                    <span class="qr-badge ok"><x-filament::icon :icon="H::CheckCircle" />{{ __('qr.open_until', ['time' => $hours['until']]) }}</span>
                @endif
                <span class="qr-badge neutral"><x-filament::icon :icon="$isTable ? H::Square3Stack3d : H::ShoppingBag" />{{ $place }}</span>
            </div>

            @if (count($locales) > 1)
                <div class="label">{{ __('qr.choose_language') }}</div>
                @foreach ($locales as $code)
                    <button type="button" @class(['qr-choice', 'on' => $locale === $code]) wire:click="$set('locale', '{{ $code }}')" lang="{{ $code }}">
                        <span>{{ $langNames[$code][0] }}</span>
                        @if ($locale === $code)
                            <x-filament::icon :icon="H::Check" />
                        @elseif ($langNames[$code][1])
                            <small>{{ $langNames[$code][1] }}</small>
                        @endif
                    </button>
                @endforeach
            @endif

            <div class="foot">
                <button type="button" class="qr-btn" wire:click="start">{{ __('qr.see_menu') }}</button>
                <p class="small muted">{{ __('qr.no_app') }}</p>
            </div>
        </div>
    @elseif ($screen === 'landing')
        {{-- QR-Edge-2 shop closed --}}
        <div class="qr-closed">
            <div class="qr-logo lg">@if ($logo)<img src="{{ $logo }}" alt="">@else{{ $initial }}@endif</div>
            <h1>{{ __('qr.closed.title', ['shop' => $shop]) }}</h1>
            <span class="qr-badge warn"><x-filament::icon :icon="H::Moon" />{{ __('qr.closed.now') }}</span>
            <p class="muted">
                @if ($hours['off'])
                    {{ __('qr.closed.off') }}
                @elseif ($hours['opens'])
                    {{ __('qr.closed.opens', ['time' => $hours['opens']]) }}
                @else
                    {{ __('qr.closed.later') }}
                @endif
            </p>
            @if ($hours['week'] !== [] && ! $hours['off'])
                <div class="hours">
                    @foreach ($hours['week'] as $row)
                        <div @class(['today' => $row['today']])><span>{{ $row['days'] }}</span><span class="num">{{ $row['hours'] }}</span></div>
                    @endforeach
                </div>
            @endif
            <button type="button" class="qr-btn ghost" wire:click="start">{{ __('qr.closed.browse') }}</button>
        </div>
    @else
        <header class="qr-head">
            @if ($screen === 'cart')
                <button type="button" class="qr-back" wire:click="show('menu')"><x-filament::icon :icon="H::ChevronLeft" />{{ __('qr.menu') }}</button>
                <div class="who"></div>
            @else
                <div class="qr-logo">@if ($logo)<img src="{{ $logo }}" alt="">@else{{ $initial }}@endif</div>
                <div class="who"><strong>{{ $shop }}</strong><span>{{ $where }}</span></div>
            @endif
            @if (count($locales) > 1)
                <button type="button" class="qr-lang" wire:click="$set('langSheet', true)" aria-label="{{ __('qr.choose_language') }}">
                    <x-filament::icon :icon="H::GlobeAlt" />{{ $langShort[$locale] }}
                </button>
            @endif
        </header>

        @if ($screen === 'menu')
            @if (! $open)
                <div class="qr-banner warn" role="status">
                    <x-filament::icon :icon="H::Moon" />
                    <div><strong>{{ __('qr.closed.now') }}</strong>{{ $hours['off'] ? __('qr.closed.off') : ($hours['opens'] ? __('qr.closed.opens', ['time' => $hours['opens']]) : __('qr.closed.later')) }}</div>
                </div>
            @endif

            @foreach ($active->take(3) as $order)
                <button type="button" class="qr-mine" wire:click="showOrder('{{ $order['id'] }}')">
                    <span class="qr-badge {{ $statusBadge[$order['status']][0] }}"><x-filament::icon :icon="$statusBadge[$order['status']][1]" />{{ __('qr.status.'.$order['status']) }}</span>
                    <span>{{ __('qr.your_order', ['number' => $order['display']]) }}</span>
                    <span class="act">{{ __('qr.view') }}</span>
                </button>
            @endforeach

            @if ($error)
                <div class="qr-banner bad" role="alert"><x-filament::icon :icon="H::ExclamationTriangle" /><div>{{ $error }}</div></div>
            @endif

            @if ($hasMenu)
                <div class="qr-search">
                    <x-filament::icon :icon="H::MagnifyingGlass" />
                    <input type="search" wire:model.live.debounce.300ms="search" placeholder="{{ __('qr.search') }}" aria-label="{{ __('qr.search') }}">
                </div>
            @endif

            @if ($search === '' && count($categories) > 1)
                <nav class="qr-chips" x-data="{ on: {{ $categories[0]['id'] }} }"
                    x-init="const o = new IntersectionObserver(es => es.forEach(e => { if (e.isIntersecting) on = +e.target.dataset.cat }), { rootMargin: '-140px 0px -65% 0px' }); document.querySelectorAll('[data-cat]').forEach(s => o.observe(s))">
                    @foreach ($categories as $category)
                        <a href="#c{{ $category['id'] }}" :class="{ on: on === {{ $category['id'] }} }" @class(['on' => $loop->first])>{{ $category['name'] }}</a>
                    @endforeach
                </nav>
            @endif

            @forelse ($categories as $category)
                <section class="qr-cat" id="c{{ $category['id'] }}" data-cat="{{ $category['id'] }}">
                    <h2>{{ $category['name'] }}</h2>
                    @foreach ($category['products'] as $product)
                        <button type="button" class="qr-item" wire:click="pick({{ $product['id'] }})" @disabled($product['sold_out'])>
                            @if ($product['image_url'])
                                <img src="{{ $product['image_url'] }}" alt="" loading="lazy">
                            @endif
                            <span class="t">
                                <strong>{{ $product['name'] }}</strong>
                                @if ($product['alt_name'])<span class="alt" lang="{{ $locale === 'km' ? 'en' : 'km' }}">{{ $product['alt_name'] }}</span>@endif
                                @if ($product['description'])<span class="d">{{ $product['description'] }}</span>@endif
                                <span class="p">
                                    <span class="num">{{ M::usd($product['price_usd_cents']) }}</span>
                                    <span class="khr num">{{ M::khr($product['price_khr']) }}</span>
                                    @if ($product['sold_out'])
                                        <span class="qr-badge bad"><x-filament::icon :icon="H::NoSymbol" />{{ __('qr.sold_out') }}</span>
                                    @elseif ($product['popular'])
                                        <span class="qr-badge info"><x-filament::icon :icon="H::Bolt" />{{ __('qr.popular') }}</span>
                                    @endif
                                </span>
                            </span>
                            @if (! $product['sold_out'] && $open)
                                @if (isset($inCart[$product['id']]))
                                    <span class="qr-count" aria-label="{{ __('qr.in_cart', ['n' => $inCart[$product['id']]]) }}">{{ $inCart[$product['id']] }}</span>
                                @else
                                    <span class="qr-plus" aria-hidden="true"><x-filament::icon :icon="H::Plus" /></span>
                                @endif
                            @endif
                        </button>
                    @endforeach
                </section>
            @empty
                <p class="qr-empty">{{ $search !== '' ? __('qr.no_match', ['search' => $search]) : __('qr.empty') }}</p>
            @endforelse

            @if ($lines !== [] && $open)
                <div class="qr-bar"><div class="in">
                    <button type="button" class="qr-btn" wire:click="show('cart')">
                        <span class="badge">{{ $itemCount }}</span>
                        <span>{{ __('qr.view_cart') }}</span>
                        <span class="end num">{{ M::usd($totals->totalCents) }}<small>{{ M::khr($totals->totalKhr) }}</small></span>
                    </button>
                </div></div>
            @endif
        @elseif ($screen === 'cart')
            {{-- QR-Journey-2 · 4 Cart & checkout; QR-Edge-1 sold out during checkout --}}
            <div class="qr-page">
                <h2>{{ __('qr.cart') }}</h2>

                @if ($soldOut)
                    <div class="qr-card" style="border-color:var(--color-danger-line)">
                        <div class="qr-banner bad" style="margin:0">
                            <x-filament::icon :icon="H::ExclamationTriangle" />
                            <div><strong>{{ __('qr.sold_out_now', ['name' => $soldOut]) }}</strong>{{ __('qr.sold_out_removed') }}</div>
                        </div>
                        @if ($suggestions !== [])
                            <div class="small" style="margin-top:12px;font-weight:600">{{ __('qr.try_instead') }}</div>
                            <div class="qr-try">
                                @foreach ($suggestions as $product)
                                    <button type="button" wire:click="pick({{ $product['id'] }})"><span>{{ $product['name'] }}</span><strong class="num">+{{ M::usd($product['price_usd_cents']) }}</strong></button>
                                @endforeach
                            </div>
                        @endif
                    </div>
                @endif

                @if ($error)
                    <div class="qr-banner bad" style="margin:12px 0 0" role="alert"><x-filament::icon :icon="H::ExclamationTriangle" /><div>{{ $error }}</div></div>
                @endif

                @if ($lines === [])
                    <p class="qr-empty">{{ __('qr.cart_empty') }}</p>
                @else
                    @foreach ($lines as $row)
                        @php
                            $l = $row['line'];
                            $options = array_filter([$l->variantName ? $tr($l->variantName) : null, ...array_map(fn ($m) => $tr($m['name']), $l->modifiers)]);
                        @endphp
                        <div class="qr-line">
                            <div class="t">
                                <strong>{{ $tr($l->name) }}</strong>
                                @if ($options !== [])<div class="small muted">{{ implode(' · ', $options) }}</div>@endif
                                @if ($l->input->notes)<div class="small muted">“{{ $l->input->notes }}”</div>@endif
                                <button type="button" class="small" style="color:var(--qr-accent);font-weight:600;min-height:32px" wire:click="edit('{{ $row['key'] }}')">{{ __('qr.edit') }}</button>
                            </div>
                            <div class="r">
                                <span class="num">{{ M::usd($row['total_usd_cents']) }}</span>
                                <div class="qr-step sm">
                                    <button type="button" wire:click="changeQty('{{ $row['key'] }}', -1)" aria-label="{{ __('qr.less') }}"><x-filament::icon :icon="$l->input->qty === 1 ? H::Trash : H::Minus" /></button>
                                    <strong class="num">{{ $l->input->qty }}</strong>
                                    <button type="button" wire:click="changeQty('{{ $row['key'] }}', 1)" aria-label="{{ __('qr.more') }}" @disabled($l->input->qty >= PlaceQrOrder::MAX_QTY)><x-filament::icon :icon="H::Plus" /></button>
                                </div>
                            </div>
                        </div>
                    @endforeach

                    <div style="margin-top:16px">
                        <label class="small" for="qr-note" style="font-weight:600">{{ __('qr.order_note') }}</label>
                        <textarea id="qr-note" class="qr-input" rows="2" maxlength="255" wire:model="notes" placeholder="{{ __('qr.order_note_hint') }}" style="margin-top:6px"></textarea>
                    </div>

                    <div class="qr-card">
                        <div class="qr-sum"><span>{{ trans_choice('qr.n_items', $itemCount, ['n' => $itemCount]) }}</span><span class="num">{{ M::usd($totals->subtotalCents) }}</span></div>
                        @if ($totals->serviceCents > 0)
                            <div class="qr-sum"><span>{{ __('qr.service') }}</span><span class="num">{{ M::usd($totals->serviceCents) }}</span></div>
                        @endif
                        @if ($totals->taxCents > 0 && ! $taxInclusive)
                            <div class="qr-sum"><span>{{ __('qr.vat') }}</span><span class="num">{{ M::usd($totals->taxCents) }}</span></div>
                        @endif
                        <div class="qr-sum total"><span>{{ __('qr.total') }}</span><span class="num">{{ M::usd($totals->totalCents) }} <span class="khr">{{ M::khr($totals->totalKhr) }}</span></span></div>
                    </div>

                    <div class="qr-banner info" style="margin:12px 0 0"><x-filament::icon :icon="H::InformationCircle" /><div>{{ $isTable ? __('qr.pay_table') : __('qr.pay_counter') }}</div></div>

                    <div class="qr-bar"><div class="in">
                        @if (! $open)
                            <div class="small muted" style="text-align:center">{{ __('qr.closed.cannot_order') }}</div>
                        @endif
                        <button type="button" class="qr-btn" wire:click="placeOrder" wire:loading.attr="disabled" @disabled(! $open)>
                            <span>{{ __('qr.place') }}</span>
                            <span class="end num">{{ M::usd($totals->totalCents) }}</span>
                        </button>
                    </div></div>
                @endif
            </div>
        @elseif ($current)
            {{-- QR-Journey-2 · 6, QR-Journey-3 · 7–9, QR-Edge-2 rejected --}}
            @php $o = $current; @endphp
            <div class="qr-page">
                @if ($o['status'] === 'cancelled')
                    <div class="qr-hero">
                        <div class="qr-icon bad"><x-filament::icon :icon="H::XCircle" /></div>
                        <h2>{{ __('qr.order.rejected') }}</h2>
                        <p>{{ __('qr.your_order', ['number' => $o['display']]) }} · {{ $o['at'] }}</p>
                    </div>
                    @if ($o['reason'])
                        <div class="small" style="font-weight:600">{{ __('qr.order.reason_from', ['shop' => $shop]) }}</div>
                        <blockquote class="qr-quote">“{{ $o['reason'] }}”</blockquote>
                    @endif
                    <p class="small muted">{{ $o['paid'] ? __('qr.order.refund') : __('qr.order.not_charged') }}</p>
                    <div style="display:grid;gap:8px;margin-top:20px">
                        <button type="button" class="qr-btn" wire:click="show('menu')">{{ __('qr.order.back_to_menu') }}</button>
                    </div>
                @else
                    @if ($o['status'] === 'ready' && ! $isTable)
                        <div class="qr-ready" role="status">
                            <strong>{{ __('qr.order.ready_collect') }}</strong>
                            <div class="big num">{{ $o['number'] }}</div>
                            <span class="small">{{ __('qr.order.pickup_number') }} · <span lang="km">លេខរបស់អ្នក</span></span>
                        </div>
                    @elseif ($o['status'] === 'served')
                        <div class="qr-served" role="status">
                            <x-filament::icon :icon="H::CheckCircle" />
                            <div><strong>{{ $isTable ? __('qr.order.served_to', ['place' => $place]) : __('qr.status.served') }}</strong><span class="small">{{ __('qr.your_order', ['number' => $o['display']]) }} · {{ $o['at'] }}</span></div>
                        </div>
                    @elseif ($o['paid'])
                        <div class="qr-served" role="status">
                            <x-filament::icon :icon="H::CheckCircle" />
                            <div><strong>{{ __('qr.order.paid_sent') }}</strong><span class="small">{{ M::usd($o['total_usd_cents']) }}{{ $o['method'] ? ' · '.$o['method'] : '' }} · {{ $o['at'] }}</span></div>
                        </div>
                    @else
                        <div class="qr-hero">
                            <span class="qr-badge {{ $statusBadge[$o['status']][0] }}"><x-filament::icon :icon="$statusBadge[$o['status']][1]" />{{ __('qr.status.'.$o['status']) }}</span>
                            <h2 style="margin-top:12px">{{ $isTable ? __('qr.order.sent_table') : __('qr.order.sent_counter') }}</h2>
                            <p>{{ $isTable ? __('qr.order.sent_table_help', ['place' => $place]) : __('qr.order.show_screen') }}</p>
                            <p class="caption">{{ __('qr.your_order', ['number' => $o['display']]) }} · {{ $o['at'] }}</p>
                        </div>
                        <div class="qr-card qr-number">
                            <div><div class="small muted">{{ __('qr.order.your_number') }}</div><div class="big num">{{ $o['number'] }}</div></div>
                            <div style="text-align:right"><div class="small muted">{{ __('qr.order.to_pay') }}</div><strong class="num" style="font-size:var(--text-h2)">{{ M::usd($o['total_usd_cents']) }}</strong> <span class="khr num">{{ M::khr($o['total_khr']) }}</span></div>
                        </div>
                        <div class="qr-banner warn" style="margin:12px 0 0"><x-filament::icon :icon="H::Clock" /><div>{{ $isTable ? __('qr.pay_table') : __('qr.pay_counter') }}</div></div>
                    @endif

                    <div class="qr-steps">
                        @foreach ($o['steps'] as $step)
                            <div @class(['done' => $step['done'], 'todo' => ! $step['done']])>
                                <div class="dot">@if ($step['done'])<x-filament::icon :icon="H::Check" />@endif</div>
                                <strong>{{ $step['label'] }}</strong>
                                <span class="num">{{ $step['time'] ?? '' }}</span>
                            </div>
                        @endforeach
                    </div>

                    <div class="qr-card">
                        <div class="small" style="font-weight:600;margin-bottom:4px">{{ $isTable ? __('qr.order.on_bill') : __('qr.your_order', ['number' => $o['display']]) }}</div>
                        @foreach ($o['items'] as $item)
                            <div class="qr-sum small"><span>{{ $item['qty'] }} × {{ $item['name'] }}</span><span class="num">{{ M::usd($item['total_usd_cents']) }}</span></div>
                        @endforeach
                        @if ($o['service_usd_cents'] > 0)
                            <div class="qr-sum small"><span>{{ __('qr.service_pct', ['pct' => rtrim(rtrim(number_format($o['service_bp'] / 100, 2), '0'), '.')]) }}</span><span class="num">{{ M::usd($o['service_usd_cents']) }}</span></div>
                        @endif
                        @if ($o['tax_usd_cents'] > 0)
                            <div class="qr-sum small"><span>{{ __('qr.vat') }}</span><span class="num">{{ M::usd($o['tax_usd_cents']) }}</span></div>
                        @endif
                        <div class="qr-sum total">
                            <span>{{ $o['paid'] ? __('qr.order.paid_by', ['method' => $o['method'] ?? '—']) : ($isTable ? __('qr.order.total_so_far') : __('qr.order.to_pay')) }}</span>
                            <span class="num">{{ M::usd($o['total_usd_cents']) }} <span class="khr">{{ M::khr($o['total_khr']) }}</span></span>
                        </div>
                    </div>

                    @if ($o['receipt'])
                        <a class="qr-btn ghost" style="margin-top:12px" href="{{ $o['receipt'] }}" target="_blank" rel="noopener"><x-filament::icon :icon="H::DocumentText" />{{ __('qr.receipt.get') }}</a>
                    @endif

                    @if ($isTable && $open)
                        <div style="display:grid;grid-template-columns:1fr 1fr;gap:8px;margin-top:12px">
                            <button type="button" class="qr-btn ghost" wire:click="callStaff" wire:loading.attr="disabled" wire:target="callStaff"><x-filament::icon :icon="H::BellAlert" />{{ __('qr.call.staff') }}</button>
                            @unless ($o['paid'])
                                <button type="button" class="qr-btn ghost" wire:click="requestBill" wire:loading.attr="disabled" wire:target="requestBill"><x-filament::icon :icon="H::Banknotes" />{{ __('qr.call.bill') }}</button>
                            @endunless
                        </div>
                        @if ($called)
                            <div class="qr-banner info" role="status" style="margin:8px 0 0"><x-filament::icon :icon="H::CheckCircle" /><div>{{ $called }}</div></div>
                        @endif
                    @endif

                    <button type="button" class="qr-link" style="margin-top:12px" wire:click="show('menu')"><x-filament::icon :icon="H::Plus" />{{ __('qr.order.order_more') }}</button>
                    <p class="caption muted" style="text-align:center">{{ __('qr.order.keep_open') }}</p>
                @endif
            </div>
        @endif
    @endif

    @if ($langSheet)
        <div class="qr-scrim" wire:click.self="$set('langSheet', false)">
            <div class="qr-sheet" role="dialog" aria-modal="true" aria-label="{{ __('qr.choose_language') }}">
                <div class="grab"></div>
                <header><h3>{{ __('qr.choose_language') }}</h3>
                    <button type="button" class="x" wire:click="$set('langSheet', false)" aria-label="{{ __('qr.close') }}"><x-filament::icon :icon="H::XMark" /></button>
                </header>
                <div class="body" style="padding-top:12px">
                    @foreach ($locales as $code)
                        <button type="button" @class(['qr-choice', 'on' => $locale === $code]) wire:click="setLocale('{{ $code }}')" lang="{{ $code }}">
                            <span>{{ $langNames[$code][0] }}</span>
                            @if ($locale === $code)<x-filament::icon :icon="H::Check" />@elseif ($langNames[$code][1])<small>{{ $langNames[$code][1] }}</small>@endif
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
    @endif

    @if ($picked)
        {{-- QR-Journey-1 · 3 Item options --}}
        @php
            $withPrices = fn (array $mods): bool => collect($mods)->contains(fn ($m) => $m['price_usd_cents'] > 0);
        @endphp
        <div class="qr-scrim" wire:click.self="closePick">
            <div class="qr-sheet" role="dialog" aria-modal="true" aria-label="{{ $picked['name'] }}">
                <div class="grab"></div>
                <header>
                    <div>
                        <h3>{{ $picked['name'] }}</h3>
                        @if ($picked['alt_name'])<div class="small muted">{{ $picked['alt_name'] }}</div>@endif
                    </div>
                    <button type="button" class="x" wire:click="closePick" aria-label="{{ __('qr.close') }}"><x-filament::icon :icon="H::XMark" /></button>
                </header>
                <div class="body">
                    @if ($picked['description'])
                        <p class="small muted" style="margin:12px 0 0">{{ $picked['description'] }}</p>
                    @endif

                    @if ($picked['variants'] !== [])
                        <div class="qr-group">
                            <div class="gh"><strong>{{ __('qr.size') }}</strong><span class="qr-badge warn">{{ __('qr.required') }}</span><span class="rule">{{ __('qr.pick_n', ['n' => 1]) }}</span></div>
                            <div class="qr-opts two">
                                @foreach ($picked['variants'] as $variant)
                                    @php $extra = $variant['price_usd_cents'] - $picked['variants'][0]['price_usd_cents']; @endphp
                                    <button type="button" @class(['qr-opt', 'on' => $pickVariant === $variant['id']]) wire:click="$set('pickVariant', {{ $variant['id'] }})">
                                        <span>@if ($pickVariant === $variant['id'])<x-filament::icon :icon="H::Check" />@endif {{ $variant['name'] }}</span>
                                        <span class="num">{{ $loop->first ? M::usd($variant['price_usd_cents']) : ($extra >= 0 ? '+' : '−').M::usd(abs($extra)) }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endif

                    @foreach ($picked['groups'] as $group)
                        @php $chosen = count(array_intersect($pickModifiers, array_column($group['modifiers'], 'id'))); @endphp
                        <div class="qr-group">
                            <div class="gh">
                                <strong>{{ $group['name'] }}</strong>
                                @if ($group['min'] > 0)
                                    <span class="qr-badge warn">{{ __('qr.required') }}</span>
                                @else
                                    <span class="qr-badge neutral">{{ __('qr.optional') }}</span>
                                @endif
                                <span class="rule">
                                    @if ($group['max'] === 1) {{ __('qr.pick_n', ['n' => 1]) }}
                                    @elseif ($group['max'] > 1 && $group['min'] === $group['max']) {{ __('qr.pick_n', ['n' => $group['max']]) }}
                                    @elseif ($group['max'] > 1) {{ __('qr.up_to', ['n' => $group['max']]) }}
                                    @endif
                                </span>
                            </div>
                            <div @class(['qr-opts', 'two' => $withPrices($group['modifiers'])])>
                                @foreach ($group['modifiers'] as $modifier)
                                    @php $on = in_array($modifier['id'], $pickModifiers, true); @endphp
                                    <button type="button" @class(['qr-opt', 'on' => $on]) wire:click="toggleModifier({{ $modifier['id'] }}, {{ $group['id'] }})"
                                        @disabled(! $on && $group['max'] > 1 && $chosen >= $group['max'])>
                                        <span>@if ($on)<x-filament::icon :icon="H::Check" />@endif {{ $modifier['name'] }}</span>
                                        @if ($modifier['price_usd_cents'] > 0)<span class="num">+{{ M::usd($modifier['price_usd_cents']) }}</span>@endif
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach

                    <div class="qr-group">
                        <input type="text" class="qr-input" maxlength="120" wire:model="pickNotes" placeholder="{{ __('qr.note_hint') }}" aria-label="{{ __('qr.note') }}">
                    </div>

                    @if ($error)
                        <div class="qr-banner bad" style="margin:12px 0 0" role="alert"><x-filament::icon :icon="H::ExclamationTriangle" /><div>{{ $error }}</div></div>
                    @endif
                </div>
                <footer>
                    <div class="qr-step">
                        <button type="button" wire:click="stepPick(-1)" aria-label="{{ __('qr.less') }}" @disabled($pickQty <= 1)><x-filament::icon :icon="H::Minus" /></button>
                        <strong class="num">{{ $pickQty }}</strong>
                        <button type="button" wire:click="stepPick(1)" aria-label="{{ __('qr.more') }}" @disabled($pickQty >= PlaceQrOrder::MAX_QTY)><x-filament::icon :icon="H::Plus" /></button>
                    </div>
                    <button type="button" class="qr-btn" wire:click="addToCart" wire:loading.attr="disabled" @disabled(! $pickReady || ! $open)>
                        <span>{{ $editing ? __('qr.update') : __('qr.add') }}</span>
                        <span class="end num">{{ M::usd($pickTotal) }}<small>{{ M::khr($khr($pickTotal)) }}</small></span>
                    </button>
                </footer>
            </div>
        </div>
    @endif
</div>
