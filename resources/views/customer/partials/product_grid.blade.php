<div class="grid grid-cols-1 min-[420px]:grid-cols-2 sm:grid-cols-2 lg:grid-cols-4 gap-4 sm:gap-6">
    @forelse($products as $product)
        @php
            $isExpired  = $product->expiration_date &&
                          \Carbon\Carbon::parse($product->expiration_date)->startOfDay()->lt(now()->startOfDay());
            $availStock = $product->available_stock;
            $outOfStock = $isExpired || $availStock <= 0;
            $isLowStock = $product->isLowStock() && !$outOfStock;
            $inCart     = isset($cartQuantities) ? ($cartQuantities[$product->id] ?? 0) : 0;
            $maxInCart  = ($inCart >= $availStock) && !$outOfStock;
        @endphp
        <div id="product-{{ $product->id }}" data-record-id="product-{{ $product->id }}" data-record-name="{{ strtolower($product->product_name) }}" data-product-url="{{ route('customer.product', $product->id) }}" class="bg-white rounded-2xl border border-slate-200/80 shadow-2xs overflow-hidden flex flex-col group hover:shadow-md hover:border-slate-300/80 transition-all duration-200 record-highlight-target cursor-pointer">
            <!-- Image Wrapper -->
            <a href="{{ route('customer.product', $product->id) }}" class="aspect-square bg-slate-50 relative flex items-center justify-center overflow-hidden border-b border-slate-100 block cursor-pointer">
                @if($product->image)
                    <img src="{{ asset('storage/' . $product->image) }}" alt="{{ $product->product_name }}" class="h-full w-full object-cover group-hover:scale-105 transition-transform duration-300">
                @else
                    <div class="flex flex-col items-center justify-center">
                        <div class="w-12 h-12 rounded-full bg-white shadow-xs flex items-center justify-center text-sky-500">
                            @if(str_contains(strtolower($product->product_name), 'ice cream'))
                                <i class="bi bi-egg-fried text-2xl"></i>
                            @else
                                <i class="bi bi-droplet-fill text-xl"></i>
                            @endif
                        </div>
                    </div>
                @endif

                <!-- Stock indicator badges -->
                @if($outOfStock)
                    <div class="absolute inset-0 bg-slate-900/55 backdrop-blur-xs flex items-center justify-center pointer-events-none">
                        <span class="bg-rose-600 text-white text-[10px] px-3 py-1 rounded-full font-bold uppercase tracking-wider">
                            {{ $isExpired ? 'Out of Stock' : 'Sold Out' }}
                        </span>
                    </div>
                @elseif($isLowStock)
                    <span class="absolute top-3 left-3 bg-amber-100/95 text-amber-800 text-[10px] font-bold px-2.5 py-0.5 rounded-full pointer-events-none">Only {{ $availStock }} left</span>
                @endif
            </a>

            <!-- Product Information -->
            @php
                $allowedCardMilks = !$outOfStock ? $product->available_milk_types : [];
                $allowedCardSizes = !$outOfStock ? $product->available_sizes : [];
                $defaultCardMilk = in_array($product->milk_type, $allowedCardMilks) ? $product->milk_type : ($allowedCardMilks[0] ?? $product->milk_type);
                $defaultCardSize = in_array($product->size, $allowedCardSizes) ? $product->size : ($allowedCardSizes[0] ?? $product->size);
                $cardMilkOptions = ['Carabao' => 'Carabao', 'Cow' => "Cow's Milk"];
                $cardSizeOptions = ['Small', 'Medium', 'Large'];
                $ratingCount = (int) ($product->ratings_count ?? $product->ratings()->count());
                $ratingAvg = (float) ($product->ratings_avg_rating ?? ($ratingCount > 0 ? $product->ratings()->avg('rating') : 0));
                $showFlavorSubtitle = $product->flavor && !str_contains(strtolower($product->product_name), strtolower($product->flavor));
            @endphp
            <div class="p-4 flex-1 flex flex-col justify-between space-y-3">
                <div class="space-y-2.5">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 tracking-tight group-hover:text-sky-600 transition-colors truncate">
                            <a href="{{ route('customer.product', $product->id) }}">{{ $product->product_name }}</a>
                        </h3>
                        <div class="flex items-center justify-between gap-2 mt-0.5">
                            @if($showFlavorSubtitle)
                                <p class="text-[11px] text-slate-500 font-medium truncate">{{ $product->flavor }}</p>
                            @endif
                            @if($ratingCount > 0)
                                <a href="{{ route('customer.product', $product->id) }}#reviews-section" class="inline-flex items-center gap-1 text-[11px] shrink-0">
                                    <i class="bi bi-star-fill text-amber-400 text-[10px]"></i>
                                    <span class="font-bold text-slate-700">{{ number_format($ratingAvg, 1) }}</span>
                                    <span class="text-[10px] text-slate-400">({{ $ratingCount }})</span>
                                </a>
                            @endif
                        </div>
                    </div>

                    <!-- Milk Type & Size Customization Options -->
                    <div class="space-y-1.5">
                        <!-- Milk Type Pills -->
                        <div class="flex items-center gap-1 flex-wrap" data-card-milk-group="{{ $product->id }}">
                            <span class="text-[10px] font-semibold text-slate-400 w-8 shrink-0">Milk</span>
                            @foreach($cardMilkOptions as $mKey => $mLabel)
                                @php
                                    $milkAvail = in_array($mKey, $allowedCardMilks);
                                    $isCurrMilk = ($defaultCardMilk === $mKey) && $milkAvail;
                                @endphp
                                @if($milkAvail)
                                    <button type="button"
                                        data-card-option="milk"
                                        data-product-id="{{ $product->id }}"
                                        data-value="{{ $mKey }}"
                                        class="card-milk-pill px-2 py-0.5 rounded-md text-[10px] transition-all cursor-pointer {{ $isCurrMilk ? 'font-bold bg-sky-600 text-white border border-sky-600 shadow-2xs' : 'font-semibold bg-white text-slate-700 border border-slate-200 hover:border-sky-400 hover:text-sky-600' }}">
                                        {{ $mLabel }}
                                    </button>
                                @endif
                            @endforeach
                        </div>

                        <!-- Size Pills -->
                        <div class="flex items-center gap-1 flex-wrap" data-card-size-group="{{ $product->id }}">
                            <span class="text-[10px] font-semibold text-slate-400 w-8 shrink-0">Size</span>
                            @foreach($cardSizeOptions as $sOpt)
                                @php
                                    $sizeAvail = in_array($sOpt, $allowedCardSizes);
                                    $isCurrSize = ($defaultCardSize === $sOpt) && $sizeAvail;
                                @endphp
                                @if($sizeAvail)
                                    <button type="button"
                                        data-card-option="size"
                                        data-product-id="{{ $product->id }}"
                                        data-value="{{ $sOpt }}"
                                        data-price="{{ $product->getPriceForSize($sOpt) }}"
                                        class="card-size-pill px-2 py-0.5 rounded-md text-[10px] transition-all cursor-pointer {{ $isCurrSize ? 'font-bold bg-sky-600 text-white border border-sky-600 shadow-2xs' : 'font-semibold bg-white text-slate-700 border border-slate-200 hover:border-sky-400 hover:text-sky-600' }}">
                                        {{ $sOpt }}
                                    </button>
                                @endif
                            @endforeach
                        </div>
                    </div>

                    @if($product->expiration_date)
                        <p class="text-[10px] text-slate-400 font-medium">
                            Exp: {{ \Carbon\Carbon::parse($product->expiration_date)->format('M d, Y') }}
                        </p>
                    @endif
                </div>

                <!-- Price, Quantity & Dual Ordering Actions (Add to Cart / Place Order) -->
                <div class="pt-3 border-t border-slate-100 space-y-2.5">
                    @if(!$outOfStock)
                        @auth
                            @if(auth()->user()->isRestricted())
                                <div class="flex items-center justify-between">
                                    <div>
                                        <span class="card-product-price text-base font-black text-slate-900">₱{{ number_format($product->getPriceForSize($defaultCardSize), 2) }}</span>
                                        <span class="block text-[10px] text-slate-500 font-semibold">Available Stock: {{ $availStock }} pcs</span>
                                    </div>
                                    <span class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 text-slate-400 text-[11px] font-semibold" title="Ordering restricted until {{ auth()->user()->restricted_until->format('M d, Y h:i A') }}">
                                        <i class="bi bi-lock-fill text-[10px]"></i> Restricted
                                    </span>
                                </div>
                            @else
                                @php
                                    $availQty = max(1, $availStock);
                                @endphp
                                <form action="{{ route('customer.cart.add', $product->id) }}" method="POST" class="space-y-2.5 add-to-cart-form" data-product-id="{{ $product->id }}" data-product-name="{{ $product->product_name }}" data-stock="{{ $availStock }}" data-in-cart="{{ $inCart }}">
                                    @csrf
                                    <input type="hidden" name="milk_type" class="card-selected-milk" value="{{ $defaultCardMilk }}">
                                    <input type="hidden" name="size" class="card-selected-size" value="{{ $defaultCardSize }}">

                                    <div class="flex items-center justify-between gap-2">
                                        <div>
                                            <span class="card-product-price text-base font-black text-slate-900">₱{{ number_format($product->getPriceForSize($defaultCardSize), 2) }}</span>
                                            <span class="block text-[10px] text-slate-500 font-semibold">Available Stock: {{ $availStock }} pcs</span>
                                        </div>
                                        <div class="catalog-qty-stepper flex items-center border border-slate-200 rounded-lg bg-slate-50 overflow-hidden h-8">
                                            <button type="button" class="catalog-qty-minus px-2 h-full text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition-colors cursor-pointer text-xs" title="Decrease quantity">
                                                <i class="bi bi-dash pointer-events-none"></i>
                                            </button>
                                            <input type="number" name="quantity" value="1" min="1" max="{{ $availQty }}"
                                                class="catalog-qty-input w-7 text-center text-xs font-bold text-slate-800 bg-transparent border-0 p-0 focus:ring-0 focus:outline-none [appearance:textfield] [&::-webkit-outer-spin-button]:appearance-none [&::-webkit-inner-spin-button]:appearance-none"
                                                aria-label="Quantity">
                                            <button type="button" class="catalog-qty-plus px-2 h-full text-slate-500 hover:text-slate-900 hover:bg-slate-100 transition-colors cursor-pointer text-xs" title="Increase quantity">
                                                <i class="bi bi-plus pointer-events-none"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <div class="grid grid-cols-2 gap-1.5">
                                        <button type="submit" class="add-to-cart-btn py-2 px-2.5 rounded-xl bg-sky-50 hover:bg-sky-100 text-sky-700 border border-sky-200 text-[11px] font-bold flex items-center justify-center gap-1 transition-colors cursor-pointer">
                                            <i class="bi bi-cart-plus text-xs"></i>
                                            <span>Add to Cart</span>
                                        </button>
                                        <button type="submit"
                                                formaction="{{ route('customer.checkout.buyNow', $product->id) }}"
                                                data-buy-now="true"
                                                class="buy-now-btn py-2 px-2.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-[11px] font-bold flex items-center justify-center gap-1 transition-colors shadow-2xs cursor-pointer">
                                            <span>Place Order</span>
                                        </button>
                                    </div>
                                </form>
                            @endif
                        @else
                            <div class="flex items-center justify-between gap-2">
                                <div>
                                    <span class="card-product-price text-base font-black text-slate-900">₱{{ number_format($product->getPriceForSize($defaultCardSize), 2) }}</span>
                                    <span class="block text-[10px] text-slate-500 font-semibold">Available Stock: {{ $availStock }} pcs</span>
                                </div>
                                <a href="{{ route('login') }}" class="py-1.5 px-3 rounded-xl bg-sky-600 hover:bg-sky-700 text-white text-[11px] font-bold transition-colors">
                                    Sign in to Order
                                </a>
                            </div>
                        @endauth
                    @else
                        <div class="flex items-center justify-between gap-2">
                            <div>
                                <span class="card-product-price text-base font-bold text-slate-400">₱{{ number_format($product->getPriceForSize($defaultCardSize), 2) }}</span>
                                <span class="block text-[10px] text-rose-500 font-semibold">Available Stock: 0 pcs</span>
                            </div>
                            @auth
                                @if(auth()->user()->role === 'customer')
                                    <a href="{{ route('customer.reservations.create', ['product_id' => $product->id]) }}"
                                       class="py-1.5 px-3 rounded-xl bg-indigo-50 hover:bg-indigo-100 text-indigo-700 border border-indigo-200 text-[11px] font-bold transition">
                                        Reserve
                                    </a>
                                @else
                                    <span class="text-[11px] font-semibold text-rose-500">Out of Stock</span>
                                @endif
                            @else
                                <span class="text-[11px] font-semibold text-rose-500">Out of Stock</span>
                            @endauth
                        </div>
                    @endif
                </div>
            </div>
        </div>
    @empty
        <div class="col-span-full py-16 text-center bg-white rounded-3xl border border-slate-100 p-8 shadow-sm">
            <i class="bi bi-basket text-4xl text-slate-300 mb-2 block"></i>
            <p class="text-sm font-semibold text-slate-800">No Products Found</p>
            <p class="text-xs text-slate-500">Try adjusting your search queries or filters.</p>
        </div>
    @endforelse
</div>

<!-- Pagination -->
@if($products->hasPages())
    <div class="flex justify-center mt-8">
        {{ $products->links() }}
    </div>
@endif
