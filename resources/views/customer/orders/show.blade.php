@extends('layouts.customer')

@section('title', 'Track Order ' . $order->order_number)

@section('content')
<div class="mb-6">
    <a href="{{ route('customer.orders.index') }}" class="inline-flex items-center text-xs font-semibold text-slate-500 hover:text-slate-900 transition-colors font-semibold">
        <i class="bi bi-arrow-left mr-1"></i> Back to Orders List
    </a>
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mt-2">
        <div>
            <h2 class="text-2xl font-black text-slate-900 font-serif">Track Order #{{ $order->order_number }}</h2>
            <p class="text-xs text-slate-500">Placed on {{ $order->created_at->format('M d, Y h:i A') }}</p>
        </div>
        
        <div class="flex items-center gap-2 flex-wrap">
            <x-chat-button
                type="order"
                :id="$order->id"
                :label="'Order #' . $order->order_number"
                :unread="$order->unreadChatCountFor('customer')"
                size="md">
                Chat with Rider / Admin
            </x-chat-button>
            @if($order->canBeRescheduled() && !$order->hasPendingRescheduleRequest())
                <button type="button" onclick="openRescheduleOrderModal()" class="inline-flex items-center justify-center space-x-1.5 py-2 px-4 rounded-xl text-xs font-bold text-indigo-700 bg-indigo-50 hover:bg-indigo-100 border border-indigo-200 transition-all cursor-pointer">
                    <i class="bi bi-calendar-event"></i>
                    <span>Reschedule Order</span>
                </button>
            @endif
            @if($order->order_status === 'Pending')
                <button type="button" onclick="openCustomerCancellationModal()" class="inline-flex items-center justify-center space-x-1.5 py-2 px-4 rounded-xl text-xs font-bold text-rose-600 bg-rose-50 hover:bg-rose-100 border border-rose-100 transition-all cursor-pointer">
                    <i class="bi bi-trash"></i>
                    <span>Cancel Order</span>
                </button>
            @endif
        </div>
    </div>
</div>

@if($order->order_status === 'Confirmed')
    <div role="status" class="mb-6 rounded-2xl border border-emerald-200 bg-emerald-50 p-4 flex items-center gap-3 text-emerald-900 shadow-2xs">
        <div class="w-9 h-9 rounded-xl bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
            <i class="bi bi-check-circle-fill text-lg"></i>
        </div>
        <div class="text-xs">
            <p class="font-extrabold text-sm text-emerald-900">Order Already Confirmed</p>
            <p class="text-emerald-800 mt-0.5">All requested products had sufficient available stock, so your order is confirmed.</p>
        </div>
    </div>
@endif

@if($order->latestRescheduleRequest)
    @php
        $latestResched = $order->latestRescheduleRequest;
    @endphp
    <div class="mb-6 rounded-2xl border p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 {{ $latestResched->isApproved() ? 'bg-emerald-50 border-emerald-200 text-emerald-950' : ($latestResched->isRejected() ? 'bg-rose-50 border-rose-200 text-rose-950' : 'bg-amber-50 border-amber-200 text-amber-950') }}">
        <div class="space-y-1 text-xs">
            <div class="flex items-center gap-2 flex-wrap">
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold border {{ $latestResched->statusBadgeClasses() }}">
                    {{ $latestResched->statusLabel() }}
                </span>
                @if($latestResched->isApproved())
                    <span class="font-bold">Updated Schedule: {{ $latestResched->formattedRequestedSchedule() }}</span>
                @elseif($latestResched->isPending())
                    <span class="font-bold">Requested: {{ $latestResched->formattedRequestedSchedule() }}</span>
                @else
                    <span class="font-bold">Original schedule kept</span>
                @endif
            </div>
            @if($latestResched->isPending())
                <p class="text-amber-800">Waiting for admin approval. Your schedule will update automatically once approved.</p>
            @elseif($latestResched->isApproved())
                <p class="text-emerald-800">Your delivery schedule has been updated and your rider has been notified.</p>
            @else
                <p class="text-rose-800">Your reschedule request was not approved.@if($latestResched->admin_note) Reason: {{ $latestResched->admin_note }}@endif</p>
            @endif
            @if($latestResched->isApproved() && $latestResched->admin_note)
                <p class="text-emerald-800">Note: {{ $latestResched->admin_note }}</p>
            @endif
        </div>
    </div>
@endif

<!-- Progress Stepper (Visual Progress Indicator) -->
<div id="order-{{ $order->id }}" data-record-id="order-{{ $order->id }}" data-record-number="{{ $order->order_number }}" class="bg-white rounded-2xl border border-slate-200/80 p-6 shadow-sm mb-8 record-highlight-target">
    <h3 class="text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-6">Delivery Progress</h3>
    
    @php
        $statuses = ['Confirmed', 'Preparing'];
        if ($order->order_type === 'Delivery') {
            $statuses[] = 'Out for Delivery';
            $statuses[] = 'Arrived at Destination';
        } else {
            $statuses[] = 'Ready for Pickup';
        }
        $statuses[] = 'Delivered';

        $isDelivered = in_array($order->order_status, ['Delivered', 'Delivered - Pending Remittance', 'Paid & Remitted']);
        $effectiveStatus = $isDelivered
            ? 'Delivered'
            : ($order->order_status === 'Pending' ? 'Confirmed' : $order->order_status);
        $currentIdx = array_search($effectiveStatus, $statuses);
        $isCancelled = in_array($order->order_status, ['Cancelled', 'Cancelled by Customer']) || $order->isCancelled();
    @endphp

    @if($isCancelled)
        <div class="p-4 bg-rose-50 border border-rose-200/80 rounded-2xl flex items-start space-x-3.5">
            <div class="w-8 h-8 rounded-xl bg-rose-100 text-rose-600 flex items-center justify-center flex-shrink-0 mt-0.5">
                <i class="bi bi-x-circle-fill text-base"></i>
            </div>
            <div class="flex-1">
                <span class="block text-xs font-bold text-rose-800">This order was cancelled</span>
                <p class="text-[11px] text-rose-700 mt-0.5">Stock has been returned to warehouse inventory.</p>
                @if($order->cancellation_reason)
                    <div class="mt-2 pt-2 border-t border-rose-200/60 flex items-start space-x-1.5 text-xs text-rose-900">
                        <span class="font-bold">Reason:</span>
                        <span class="italic font-medium">"{{ $order->cancellation_reason }}"</span>
                    </div>
                @endif
            </div>
        </div>
    @else
        <div class="flex flex-col md:flex-row items-start md:items-center justify-between gap-4 md:gap-0 relative">
            @foreach($statuses as $index => $status)
                @php
                    $isPassed = ($currentIdx !== false && $currentIdx >= $index);
                    $isCurrent = ($effectiveStatus === $status);
                @endphp
                <div class="flex items-center md:flex-col md:text-center flex-1 relative z-10 w-full">
                    <!-- Step Indicator Bubble (Squircle shape) -->
                    <div class="w-8 h-8 rounded-xl flex items-center justify-center text-xs font-bold transition-all border-2 {{ $isCurrent ? 'bg-sky-500 text-white border-sky-500 scale-110 shadow-md shadow-sky-100/50' : ($isPassed ? 'bg-emerald-500 text-white border-emerald-500' : 'bg-slate-50 text-slate-400 border-slate-200') }}">
                        @if($isPassed && !$isCurrent)
                            <i class="bi bi-check-lg text-sm"></i>
                        @else
                            {{ $index + 1 }}
                        @endif
                    </div>
                    
                    <!-- Label -->
                    <div class="ml-4 md:ml-0 md:mt-2.5">
                        <span class="block text-xs font-bold {{ $isCurrent ? 'text-sky-600' : ($isPassed ? 'text-slate-800' : 'text-slate-400') }}">{{ $status }}</span>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>

<div class="grid grid-cols-1 lg:grid-cols-3 gap-8">
    <!-- Items & Billing Details (Left columns) -->
    <div class="lg:col-span-2 space-y-6">
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm">
            <h3 class="text-sm font-bold text-slate-900 pb-3 border-b border-slate-100 mb-4">Items Summary</h3>
            
            <div class="divide-y divide-slate-100">
                @foreach($order->orderItems as $item)
                <div class="py-4 flex items-center justify-between gap-4">
                    <div class="flex items-center space-x-3">
                        <div class="h-10 w-10 rounded-lg overflow-hidden bg-slate-50 border border-slate-100 flex items-center justify-center flex-shrink-0">
                            @if($item->product->image)
                                <img src="{{ asset('storage/' . $item->product->image) }}" alt="{{ $item->product->product_name }}" class="h-full w-full object-cover">
                            @else
                                <i class="bi bi-image text-slate-300"></i>
                            @endif
                        </div>
                        <div>
                            <span class="block text-sm font-bold text-slate-900">{{ $item->product->product_name }}</span>
                            <span class="block text-[10px] text-slate-500 mt-0.5">
                                Qty: <span class="font-bold text-slate-700">{{ $item->quantity }}</span> &bull; Size: <span class="font-bold text-slate-700">{{ $item->product->size }}</span> &bull; ₱{{ number_format($item->price, 2) }}
                                @if($item->product->manufacturing_date)
                                    &bull; <span class="text-slate-600 font-medium">Mfg: {{ \Carbon\Carbon::parse($item->product->manufacturing_date)->format('M d, Y') }}</span>
                                @endif
                                @if($item->product->expiration_date)
                                    &bull; <span class="text-slate-600 font-medium">Exp: {{ \Carbon\Carbon::parse($item->product->expiration_date)->format('M d, Y') }}</span>
                                @endif
                            </span>
                        </div>
                    </div>
                    <span class="text-sm font-black text-slate-900 text-right">
                        ₱{{ number_format($item->subtotal, 2) }}
                        @if(round((float) $item->price * (int) $item->quantity, 2) > round((float) $item->subtotal, 2))
                            <span class="block text-[10px] font-bold text-emerald-700">5% Bulk Discount</span>
                        @endif
                    </span>
                </div>
                @endforeach
            </div>

            <!-- Totals block -->
            <div class="border-t border-slate-100 pt-4 mt-4 space-y-2.5 text-slate-600 text-xs">
                <div class="flex items-center justify-between">
                    <span>Items Subtotal</span>
                    <span class="font-semibold text-slate-900">₱{{ number_format($order->subtotal, 2) }}</span>
                </div>
                <div class="flex items-center justify-between">
                    <span>Delivery Fee</span>
                    @if($order->order_type === 'Delivery' && (float) $order->delivery_fee == 0)
                        <span class="font-bold text-emerald-600">Free Delivery</span>
                    @else
                        <span class="font-semibold text-slate-900">₱{{ number_format($order->delivery_fee, 2) }}</span>
                    @endif
                </div>
                <div class="flex items-center justify-between border-t border-slate-100 pt-3 text-sm">
                    <span class="font-bold text-slate-900">Total Charged</span>
                    <span class="font-black text-sky-600 text-base">₱{{ number_format($order->total_amount, 2) }}</span>
                </div>
            </div>
        </div>

        <!-- Rating & Review Trigger (for completed/fulfilled orders) -->
        @if(in_array($order->order_status, ['Delivered', 'Ready for Pickup', 'Delivered - Pending Remittance', 'Paid & Remitted']))
            @php
                $satisfactionLabels = [
                    5 => ['label' => 'Very Satisfied', 'class' => 'bg-emerald-50 text-emerald-700 border-emerald-200'],
                    4 => ['label' => 'Satisfied', 'class' => 'bg-sky-50 text-sky-700 border-sky-200'],
                    3 => ['label' => 'Neutral', 'class' => 'bg-amber-50 text-amber-700 border-amber-200'],
                    2 => ['label' => 'Dissatisfied', 'class' => 'bg-orange-50 text-orange-700 border-orange-200'],
                    1 => ['label' => 'Very Dissatisfied', 'class' => 'bg-rose-50 text-rose-700 border-rose-200'],
                ];
            @endphp
            <div id="review-products" class="bg-sky-50/50 border border-sky-100 p-5 rounded-2xl">
                <h3 class="text-sm font-bold text-sky-950 flex items-center space-x-2">
                    <i class="bi bi-star-fill text-amber-400"></i>
                    <span>Rate & Give Feedback on Purchased Products</span>
                </h3>
                <p class="text-[11px] text-slate-500 mt-1">Rate your satisfaction (1 to 5 stars) and share feedback on the products from this order.</p>
                
                <div class="space-y-4 mt-4">
                    @foreach($order->orderItems as $item)
                        @php
                            $existingRating = \App\Models\Rating::where('customer_id', auth()->id())
                                ->where('product_id', $item->product_id)
                                ->first();
                            $currentScore = $existingRating->rating ?? 5;
                            $satBadge = $satisfactionLabels[$currentScore] ?? $satisfactionLabels[5];
                        @endphp

                        <div class="bg-white border border-slate-200/80 rounded-2xl p-4 shadow-2xs">
                            <div class="flex items-center justify-between gap-3 mb-3">
                                <div class="flex items-center space-x-3">
                                    <div class="h-10 w-10 rounded-lg overflow-hidden bg-slate-50 border border-slate-100 flex items-center justify-center flex-shrink-0">
                                        @if($item->product->image)
                                            <img src="{{ asset('storage/' . $item->product->image) }}" alt="{{ $item->product->product_name }}" class="h-full w-full object-cover">
                                        @else
                                            <i class="bi bi-image text-slate-300"></i>
                                        @endif
                                    </div>
                                    <div>
                                        <a href="{{ route('customer.product', $item->product_id) }}#reviews-section" class="text-xs font-bold text-slate-900 hover:text-sky-600 transition-colors">
                                            {{ $item->product->product_name }}
                                        </a>
                                        <span class="block text-[10px] text-slate-400">
                                            {{ $item->product->milk_type }} Milk &bull; Size: {{ $item->product->size }}
                                        </span>
                                    </div>
                                </div>

                                @if($existingRating)
                                    <div class="flex items-center gap-2">
                                        <span class="font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-2.5 py-0.5 rounded-full text-[10px] flex items-center">
                                            <i class="bi bi-check-circle-fill mr-1 text-emerald-600"></i> Reviewed
                                        </span>
                                        <button type="button" onclick="toggleEditOrderReview({{ $item->id }})" class="text-[11px] font-bold text-sky-600 hover:text-sky-800 cursor-pointer">
                                            Edit
                                        </button>
                                    </div>
                                @else
                                    <span class="text-[10px] text-amber-700 bg-amber-50 border border-amber-200 px-2.5 py-0.5 rounded-full font-bold">
                                        Awaiting Feedback
                                    </span>
                                @endif
                            </div>

                            @if($existingRating)
                                <div id="review-summary-{{ $item->id }}" class="bg-slate-50/80 border border-slate-100 rounded-xl p-3 space-y-1.5">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-1.5">
                                            <div class="flex text-amber-400 text-xs">
                                                @for($i = 1; $i <= 5; $i++)
                                                    <i class="bi {{ $i <= $existingRating->rating ? 'bi-star-fill' : 'bi-star text-slate-300' }}"></i>
                                                @endfor
                                            </div>
                                            <span class="text-[10px] font-bold px-2 py-0.5 rounded-full border {{ $satBadge['class'] }}">
                                                {{ $satBadge['label'] }}
                                            </span>
                                        </div>
                                        <span class="text-[10px] text-slate-400">{{ $existingRating->updated_at->format('M d, Y') }}</span>
                                    </div>
                                    @if($existingRating->review)
                                        <p class="text-xs text-slate-600 italic">"{{ $existingRating->review }}"</p>
                                    @else
                                        <p class="text-[11px] text-slate-400 italic">No written comment provided.</p>
                                    @endif
                                </div>
                            @endif

                            <form id="review-form-{{ $item->id }}" action="{{ route('customer.ratings.store', $item->product_id) }}" method="POST" class="space-y-3 {{ $existingRating ? 'hidden mt-3 pt-3 border-t border-slate-100' : '' }}">
                                @csrf
                                <!-- Star & Satisfaction Selector -->
                                <div class="flex items-center justify-between flex-wrap gap-2">
                                    <div class="flex items-center space-x-1.5 text-lg star-group" data-item-id="{{ $item->id }}">
                                        @for($s = 1; $s <= 5; $s++)
                                            <label class="cursor-pointer transition-transform hover:scale-110">
                                                <input type="radio" name="rating" value="{{ $s }}" {{ (int) $currentScore === $s ? 'checked' : '' }} required class="sr-only">
                                                <i class="bi {{ $s <= $currentScore ? 'bi-star-fill text-amber-400' : 'bi-star text-slate-300' }}" onclick="highlightStars(this, {{ $s }}, {{ $item->id }})"></i>
                                            </label>
                                        @endfor
                                    </div>
                                    <span id="satisfaction-label-{{ $item->id }}" class="text-[10px] font-bold px-2.5 py-0.5 rounded-full border bg-amber-50 text-amber-800 border-amber-200">
                                        {{ $satBadge['label'] }}
                                    </span>
                                </div>

                                <!-- Quick Satisfaction Feedback Chips -->
                                <div class="flex flex-wrap gap-1.5">
                                    @foreach(['Fresh & creamy', 'Great flavor', 'High quality dairy', 'Good packaging', 'Worth the price'] as $tag)
                                        <button type="button" onclick="appendOrderFeedbackTag({{ $item->id }}, '{{ $tag }}')" class="px-2 py-0.5 rounded-lg bg-slate-50 hover:bg-sky-50 text-slate-600 hover:text-sky-700 border border-slate-200/80 text-[10px] font-semibold transition cursor-pointer">
                                            + {{ $tag }}
                                        </button>
                                    @endforeach
                                </div>

                                <textarea name="review" id="order-review-input-{{ $item->id }}" rows="2" maxlength="500" placeholder="Share your satisfaction feedback on taste, freshness, and quality..."
                                    class="block w-full px-3 py-2 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 focus:outline-none focus:ring-2 focus:ring-sky-500/10 text-xs transition-all placeholder-slate-400 focus:bg-white resize-none">{{ $existingRating->review ?? '' }}</textarea>

                                <div class="flex items-center gap-2">
                                    <button type="submit" class="py-2 px-4 bg-sky-600 hover:bg-sky-500 text-white rounded-xl text-xs font-bold transition-all shadow-sm shadow-sky-100 cursor-pointer flex items-center gap-1.5">
                                        <i class="bi bi-send-check-fill"></i>
                                        <span>{{ $existingRating ? 'Update Feedback' : 'Submit Rating & Feedback' }}</span>
                                    </button>
                                    @if($existingRating)
                                        <button type="button" onclick="toggleEditOrderReview({{ $item->id }})" class="py-2 px-3 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl text-xs font-semibold transition cursor-pointer">
                                            Cancel
                                        </button>
                                    @endif
                                </div>
                            </form>
                        </div>
                    @endforeach
                </div>
            </div>
        @endif
    </div>

        <!-- Right Sidebar: Payment Receipt, Fulfillment & Rider -->
        <div class="lg:col-span-1 space-y-6">
        <!-- Payment Details / Online Payment Receipt Card -->
        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm">
            <h3 class="text-sm font-bold text-slate-900 pb-3 border-b border-slate-100 mb-4 flex items-center justify-between gap-2">
                <span>{{ $order->isOnlinePayment() ? 'Payment Receipt' : 'Payment Information' }}</span>
                <span class="inline-flex items-center text-[10px] font-bold border px-2 py-0.5 rounded-full {{ $order->paymentStatusBadgeClasses() }}">
                    {{ $order->paymentStatusLabel() }}
                </span>
            </h3>

            @if($order->isOnlinePayment())
                <div class="space-y-3 text-xs text-slate-600">
                    <div class="space-y-2 rounded-xl bg-slate-50/80 border border-slate-100 p-3">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-400 font-medium">Order Number</span>
                            <span class="font-mono font-bold text-slate-900">#{{ $order->order_number }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-400 font-medium">Customer Name</span>
                            <span class="font-bold text-slate-900 text-right">{{ $order->customer?->name ?? auth()->user()->name }}</span>
                        </div>
                        <div class="pt-1 border-t border-slate-200/70">
                            <span class="block text-slate-400 font-medium mb-1">Products Ordered</span>
                            <ul class="space-y-1">
                                @foreach($order->orderItems as $receiptItem)
                                    <li class="flex items-center justify-between gap-2 text-slate-800">
                                        <span class="font-semibold truncate">{{ $receiptItem->product?->product_name ?? 'Product' }}</span>
                                        <span class="font-bold text-slate-600 shrink-0">&times; {{ $receiptItem->quantity }}</span>
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                        <div class="flex items-center justify-between gap-2 pt-1.5 border-t border-slate-200/70">
                            <span class="text-slate-400 font-medium">Total Amount</span>
                            <span class="font-black text-sky-600 text-sm">₱{{ number_format((float) $order->total_amount, 2) }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-400 font-medium">Payment Method</span>
                            <span class="font-bold text-slate-900 text-right">{{ $order->paymentMethodLabel() }}</span>
                        </div>
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-slate-400 font-medium">Payment Date</span>
                            <span class="font-semibold text-slate-800 text-right">
                                {{ $order->paymentDate()?->format('M d, Y g:i A') ?? '—' }}
                            </span>
                        </div>
                    </div>

                    @if($order->hasPaymentReceipt())
                        <div class="space-y-1.5">
                            <span class="block text-xs font-bold text-slate-700">Payment Proof</span>
                            <a href="{{ $order->paymentReceiptUrl() }}" target="_blank" rel="noopener" class="block rounded-xl overflow-hidden border border-slate-200 bg-slate-50 hover:opacity-95 transition">
                                <img src="{{ $order->paymentReceiptUrl() }}" alt="Payment Proof for Order {{ $order->order_number }}" class="w-full max-h-48 object-contain bg-slate-50">
                            </a>
                            <a href="{{ $order->paymentReceiptUrl() }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1 text-[11px] font-semibold text-sky-600 hover:text-sky-700">
                                <i class="bi bi-box-arrow-up-right"></i>
                                <span>View full image</span>
                            </a>
                        </div>
                    @endif

                    @if($order->isXenditPayment() && !$order->isPaid() && !$order->isCancelled())
                        <div class="pt-1">
                            <a href="{{ route('customer.orders.payment.retry', $order->id) }}" class="w-full flex items-center justify-center space-x-1.5 py-2.5 px-4 rounded-xl text-xs font-bold text-white bg-sky-500 hover:bg-sky-600 transition">
                                <i class="bi bi-credit-card"></i>
                                <span>Pay with Xendit Now</span>
                            </a>
                        </div>
                    @elseif($order->isPaid())
                        <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-[11px] text-emerald-900 font-medium flex items-center gap-2">
                            <i class="bi bi-check-circle-fill text-emerald-600"></i>
                            <span>Payment verified and marked as Paid.</span>
                        </div>
                    @elseif($order->isPaymentRejected() && !$order->isCancelled())
                        <div class="space-y-3 pt-1">
                            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-[11px] text-rose-900 leading-relaxed space-y-1">
                                <span class="font-bold block">Payment Receipt Rejected</span>
                                @if($order->paymentRejectionReason())
                                    <p class="text-rose-800">Reason: "{{ $order->paymentRejectionReason() }}"</p>
                                @endif
                                <p class="text-rose-700">Upload 1 new payment receipt image below to replace the rejected proof.</p>
                            </div>

                            <form action="{{ route('customer.orders.payment.reupload', $order->id) }}" method="POST" enctype="multipart/form-data" class="space-y-2.5">
                                @csrf
                                <div>
                                    <label for="reupload_payment_receipt" class="block text-xs font-bold text-slate-800 mb-1">
                                        Payment Proof (1 Image Only) <span class="text-rose-500">*</span>
                                    </label>
                                    <input type="file" name="payment_receipt" id="reupload_payment_receipt" accept="image/jpeg,image/png,image/webp" required
                                        class="block w-full text-xs text-slate-700 file:mr-3 file:py-2 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-bold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100 border border-slate-200 rounded-xl bg-slate-50 p-1.5 cursor-pointer">
                                    @error('payment_receipt')
                                        <p class="text-[11px] font-semibold text-rose-600 mt-1">{{ $message }}</p>
                                    @enderror
                                </div>
                                <button type="submit" class="w-full py-2.5 px-4 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 transition cursor-pointer">
                                    Upload New Receipt
                                </button>
                            </form>
                        </div>
                    @elseif(!$order->isCancelled())
                        <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-[11px] text-amber-900 leading-relaxed">
                            <span class="font-bold block mb-0.5">GCash QR Payment Verification</span>
                            Your payment proof is awaiting admin review. Once approved, your payment status will update to Paid.
                        </div>
                    @endif
                </div>
            @else
                <div class="space-y-3 text-xs text-slate-600">
                    <div>
                        <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Payment Method</span>
                        <span class="font-bold text-slate-900">{{ $order->paymentMethodLabel() }}</span>
                    </div>
                    @if($order->paid_at)
                        <div>
                            <span class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Payment Date</span>
                            <span class="font-medium text-slate-700">{{ $order->paid_at->format('M d, Y g:i A') }}</span>
                        </div>
                    @endif
                </div>
            @endif
        </div>

        <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm">
            <h3 class="text-sm font-bold text-slate-900 pb-3 border-b border-slate-100 mb-4">Fulfillment Details</h3>
            
            <div class="space-y-4 text-slate-600 text-xs">
                <div>
                    <span class="block text-[9px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Type</span>
                    <span class="text-sm font-bold text-slate-900">{{ $order->order_type }}</span>
                </div>

                @if($order->order_type === 'Delivery')
                    <div>
                        <span class="block text-[9px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Address</span>
                        <span class="text-xs font-semibold text-slate-800">{{ $order->delivery_address }}</span>
                    </div>
                @endif

                <div>
                    <span class="block text-[9px] font-bold text-slate-400 uppercase tracking-wider mb-0.5">Scheduled Date & Time</span>
                    <span class="text-xs font-semibold text-slate-800 leading-relaxed">
                        {{ \Carbon\Carbon::parse($order->schedule_date)->format('l, M d, Y') }}
                        @if($order->schedule_time)
                            &bull; {{ \Carbon\Carbon::parse($order->schedule_time)->format('h:i A') }}
                        @endif
                    </span>
                </div>
            </div>
        </div>

        @if($order->rider)
            <div class="bg-white rounded-2xl border border-slate-200/80 p-5 shadow-sm">
                <h3 class="text-sm font-bold text-slate-900 pb-3 border-b border-slate-100 mb-4">Assigned Delivery Rider</h3>
                
                <div class="flex items-center space-x-3">
                    <div class="w-10 h-10 rounded-xl bg-gradient-to-tr from-emerald-500 to-teal-400 text-white flex items-center justify-center font-bold shadow-xs shadow-emerald-100/50 flex-shrink-0">
                        <i class="bi bi-bicycle text-lg"></i>
                    </div>
                    <div>
                        <span class="block text-sm font-bold text-slate-900">{{ $order->rider->name }}</span>
                        <span class="block text-[10px] text-slate-400 mt-0.5"><i class="bi bi-telephone text-slate-300 mr-1"></i> <a href="tel:{{ $order->rider->phone }}" class="hover:underline select-all font-mono font-semibold">{{ $order->rider->phone }}</a></span>
                    </div>
                </div>
            </div>
        @endif
    </div>
</div>

<!-- Customer Cancellation Reason Modal -->
<div id="customerCancellationModal" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-slate-900/60 backdrop-blur-xs hidden transition-all">
    <div class="bg-white w-full max-w-md rounded-3xl p-6 shadow-2xl border border-slate-100 flex flex-col space-y-4">
        <!-- Header -->
        <div class="flex items-start justify-between pb-3 border-b border-slate-100">
            <div>
                <h3 class="text-base font-black text-slate-900 font-serif">Cancel Order #{{ $order->order_number }}</h3>
                <p class="text-xs text-slate-500 mt-0.5">Please let us know why you need to cancel this order</p>
            </div>
            <button type="button" onclick="closeCustomerCancellationModal()" class="text-slate-400 hover:text-slate-600 p-1 rounded-lg">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <form action="{{ route('customer.orders.cancel', $order->id) }}" method="POST" class="space-y-4">
            @csrf
            <div>
                <label class="block text-[10px] font-bold text-slate-400 uppercase tracking-wider mb-2">Select Reason (Quick Apply)</label>
                <div class="flex flex-wrap gap-1.5">
                    <button type="button" onclick="setCustomerReason('Changed my mind')" class="text-xs px-3 py-1.5 rounded-xl bg-slate-50 hover:bg-rose-50 hover:text-rose-700 text-slate-700 border border-slate-200/80 font-medium transition cursor-pointer">
                        Changed my mind
                    </button>
                    <button type="button" onclick="setCustomerReason('Ordered wrong item or quantity')" class="text-xs px-3 py-1.5 rounded-xl bg-slate-50 hover:bg-rose-50 hover:text-rose-700 text-slate-700 border border-slate-200/80 font-medium transition cursor-pointer">
                        Ordered wrong item / qty
                    </button>
                    <button type="button" onclick="setCustomerReason('Delivery schedule is too late')" class="text-xs px-3 py-1.5 rounded-xl bg-slate-50 hover:bg-rose-50 hover:text-rose-700 text-slate-700 border border-slate-200/80 font-medium transition cursor-pointer">
                        Schedule too late
                    </button>
                    <button type="button" onclick="setCustomerReason('Need to change delivery address')" class="text-xs px-3 py-1.5 rounded-xl bg-slate-50 hover:bg-rose-50 hover:text-rose-700 text-slate-700 border border-slate-200/80 font-medium transition cursor-pointer">
                        Change delivery address
                    </button>
                    <button type="button" onclick="setCustomerReason('Found alternative product')" class="text-xs px-3 py-1.5 rounded-xl bg-slate-50 hover:bg-rose-50 hover:text-rose-700 text-slate-700 border border-slate-200/80 font-medium transition cursor-pointer">
                        Found alternative
                    </button>
                </div>
            </div>

            <div>
                <label for="customer_cancellation_reason" class="block text-xs font-semibold text-slate-700 mb-1">
                    Cancellation Reason <span class="text-rose-500">*</span>
                </label>
                <textarea name="cancellation_reason" id="customer_cancellation_reason" rows="3" required
                    class="block w-full px-3.5 py-2.5 bg-slate-50 border border-slate-200 rounded-xl text-slate-900 text-xs focus:outline-none focus:ring-2 focus:ring-rose-500/10 focus:border-rose-400 transition-all focus:bg-white resize-none font-medium placeholder-slate-400"
                    placeholder="Describe why you want to cancel this order..."></textarea>
            </div>

            <div class="p-3 bg-amber-50 border border-amber-100 rounded-xl text-[11px] text-amber-800 flex items-start space-x-2">
                <i class="bi bi-info-circle-fill text-amber-500 mt-0.5"></i>
                <span>Your reserved items will be returned to stock inventory immediately.</span>
            </div>

            <div class="pt-2 flex flex-col sm:flex-row gap-2">
                <button type="submit"
                    class="flex-1 flex items-center justify-center space-x-1.5 py-2.5 px-4 rounded-xl text-xs font-bold text-white bg-rose-600 hover:bg-rose-500 shadow-md shadow-rose-100 active:scale-98 transition-all cursor-pointer">
                    <i class="bi bi-x-circle"></i>
                    <span>Confirm Order Cancellation</span>
                </button>
                <button type="button" onclick="closeCustomerCancellationModal()"
                    class="py-2.5 px-4 text-xs font-semibold text-slate-600 hover:text-slate-900 hover:bg-slate-50 rounded-xl transition cursor-pointer">
                    Keep Order
                </button>
            </div>
        </form>
    </div>
</div>
@endsection

@section('scripts')
<script>
    function setCustomerReason(reason) {
        const textarea = document.getElementById('customer_cancellation_reason');
        textarea.value = reason;
        textarea.focus();
    }

    function openCustomerCancellationModal() {
        const modal = document.getElementById('customerCancellationModal');
        const textarea = document.getElementById('customer_cancellation_reason');
        modal.classList.remove('hidden');
        if (!textarea.value.trim()) {
            textarea.value = 'Changed my mind';
        }
    }

    function closeCustomerCancellationModal() {
        document.getElementById('customerCancellationModal').classList.add('hidden');
    }

    const orderSatisfactionMap = {
        1: 'Very Dissatisfied',
        2: 'Dissatisfied',
        3: 'Neutral',
        4: 'Satisfied',
        5: 'Very Satisfied'
    };

    function highlightStars(starElement, count, itemId) {
        const wrapper = starElement.closest('.star-group') || starElement.closest('.flex');
        const stars = wrapper.querySelectorAll('i');
        const radios = wrapper.querySelectorAll('input[type="radio"]');

        radios.forEach((radio, idx) => {
            radio.checked = (idx + 1) === count;
        });

        stars.forEach((star, index) => {
            if (index < count) {
                star.classList.remove('bi-star', 'text-slate-300');
                star.classList.add('bi-star-fill', 'text-amber-400');
            } else {
                star.classList.remove('bi-star-fill', 'text-amber-400');
                star.classList.add('bi-star', 'text-slate-300');
            }
        });

        if (itemId) {
            const labelEl = document.getElementById('satisfaction-label-' + itemId);
            if (labelEl && orderSatisfactionMap[count]) {
                labelEl.textContent = orderSatisfactionMap[count];
            }
        }
    }

    function appendOrderFeedbackTag(itemId, tagText) {
        const input = document.getElementById('order-review-input-' + itemId);
        if (!input) return;
        const current = input.value.trim();
        if (!current) {
            input.value = tagText + '. ';
        } else if (!current.toLowerCase().includes(tagText.toLowerCase())) {
            input.value = current.replace(/\.*\s*$/, '. ') + tagText + '. ';
        }
        input.focus();
    }

    function toggleEditOrderReview(itemId) {
        const form = document.getElementById('review-form-' + itemId);
        if (form) {
            form.classList.toggle('hidden');
        }
    }

    function openRescheduleOrderModal() {
        const modal = document.getElementById('rescheduleOrderModal');
        if (modal) {
            modal.classList.remove('hidden');
            modal.classList.add('flex');
            syncRescheduleSlots(false);
        }
    }

    function closeRescheduleOrderModal() {
        const modal = document.getElementById('rescheduleOrderModal');
        if (modal) {
            modal.classList.add('hidden');
            modal.classList.remove('flex');
        }
    }

    function syncRescheduleSlots(showError = true) {
        const dateInput = document.getElementById('requested_schedule_date');
        const timeSelect = document.getElementById('requested_schedule_time');
        const errBox = document.getElementById('rescheduleClientError');
        const errText = document.getElementById('rescheduleClientErrorText');
        const submitBtn = document.getElementById('rescheduleSubmitBtn');

        if (!dateInput || !timeSelect) return true;

        const minDate = dateInput.dataset.minDate || '';
        const todayDate = dateInput.dataset.todayDate || '';
        const nowMinutes = parseInt(dateInput.dataset.nowMinutes || '0', 10);
        const selectedDate = (dateInput.value || '').trim();

        const setErr = (msg) => {
            if (errText) errText.textContent = msg;
            if (errBox) {
                errBox.classList.toggle('hidden', !msg);
                errBox.classList.toggle('flex', Boolean(msg));
            }
            if (submitBtn) submitBtn.disabled = Boolean(msg);
        };

        if (!selectedDate) {
            setErr(showError ? 'Please select an available delivery date.' : '');
            return false;
        }

        if (selectedDate < todayDate) {
            Array.from(timeSelect.options).forEach(opt => { opt.disabled = true; });
            setErr('You cannot schedule an order for a past date. Please choose another available date and time.');
            return false;
        }

        if (selectedDate < minDate) {
            Array.from(timeSelect.options).forEach(opt => { opt.disabled = true; });
            setErr('No delivery slots remain for today (store hours: 8:00 AM – 5:00 PM). Please choose tomorrow or a future date.');
            return false;
        }

        let firstAvailable = null;
        const isToday = selectedDate === todayDate;

        Array.from(timeSelect.options).forEach(opt => {
            const slotMinutes = parseInt(opt.dataset.minutes || '0', 10);
            const baseLabel = opt.dataset.label || opt.textContent;
            const isPastToday = isToday && slotMinutes <= nowMinutes;
            opt.disabled = isPastToday;
            opt.textContent = isPastToday ? `${baseLabel} (Unavailable)` : baseLabel;
            if (!isPastToday && !firstAvailable) {
                firstAvailable = opt.value;
            }
        });

        if (!firstAvailable) {
            setErr('No available delivery times remain for the selected date. Please choose another date.');
            return false;
        }

        const currentOpt = timeSelect.options[timeSelect.selectedIndex];
        if (!currentOpt || currentOpt.disabled) {
            timeSelect.value = firstAvailable;
        }

        setErr('');
        return true;
    }

    document.addEventListener('DOMContentLoaded', function () {
        const hasRescheduleErrors = @json($errors->has('requested_schedule_date') || $errors->has('requested_schedule_time'));
        if (window.location.hash === '#reschedule' || hasRescheduleErrors) {
            openRescheduleOrderModal();
        }
        document.getElementById('rescheduleOrderModal')?.addEventListener('click', function (e) {
            if (e.target === this) closeRescheduleOrderModal();
        });
        document.getElementById('requested_schedule_date')?.addEventListener('change', () => syncRescheduleSlots(true));
        document.getElementById('rescheduleOrderForm')?.addEventListener('submit', function (e) {
            if (!syncRescheduleSlots(true)) {
                e.preventDefault();
            }
        });
    });
</script>

@if($order->canBeRescheduled() && !$order->hasPendingRescheduleRequest())
@php
    $nowManila = \Carbon\Carbon::now('Asia/Manila');
    $todayManilaStr = $nowManila->toDateString();
    $nowManilaMinutes = ($nowManila->hour * 60) + $nowManila->minute;
    $todaySlotsEnded = $nowManilaMinutes >= (17 * 60);
    $minRescheduleDate = $todaySlotsEnded
        ? $nowManila->copy()->addDay()->toDateString()
        : $todayManilaStr;

    $orderDateStr = $order->schedule_date ? $order->schedule_date->toDateString() : $minRescheduleDate;
    $defaultRescheduleDate = old('requested_schedule_date', $orderDateStr >= $minRescheduleDate ? $orderDateStr : $minRescheduleDate);

    $storeTimeSlots = [
        ['value' => '08:00', 'label' => '08:00 AM', 'minutes' => 480],
        ['value' => '09:00', 'label' => '09:00 AM', 'minutes' => 540],
        ['value' => '10:00', 'label' => '10:00 AM', 'minutes' => 600],
        ['value' => '11:00', 'label' => '11:00 AM', 'minutes' => 660],
        ['value' => '12:00', 'label' => '12:00 PM', 'minutes' => 720],
        ['value' => '13:00', 'label' => '01:00 PM', 'minutes' => 780],
        ['value' => '14:00', 'label' => '02:00 PM', 'minutes' => 840],
        ['value' => '15:00', 'label' => '03:00 PM', 'minutes' => 900],
        ['value' => '16:00', 'label' => '04:00 PM', 'minutes' => 960],
        ['value' => '17:00', 'label' => '05:00 PM', 'minutes' => 1020],
    ];
    $defaultRescheduleTime = old('requested_schedule_time', '09:00');
@endphp
<!-- Reschedule Order Modal -->
<div id="rescheduleOrderModal" class="fixed inset-0 z-50 hidden items-center justify-center p-4 bg-slate-950/60 backdrop-blur-xs">
    <div class="bg-white w-full max-w-md rounded-2xl border border-slate-200 shadow-2xl overflow-hidden">
        <div class="px-5 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-extrabold text-slate-900">Reschedule Order</h3>
                <p class="text-xs text-slate-500 mt-0.5">
                    Order #{{ $order->order_number }} &middot; Store hours: 8:00 AM – 5:00 PM
                </p>
            </div>
            <button type="button" onclick="closeRescheduleOrderModal()" class="text-slate-400 hover:text-slate-700 p-1 rounded-lg cursor-pointer">
                <i class="bi bi-x-lg text-xs"></i>
            </button>
        </div>

        <form id="rescheduleOrderForm" action="{{ route('customer.orders.reschedule', $order->id) }}" method="POST" class="p-5 space-y-4">
            @csrf

            @if($todaySlotsEnded)
                <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900">
                    Store hours for today (8:00 AM – 5:00 PM) have ended. Earliest available date is <strong>{{ \Carbon\Carbon::parse($minRescheduleDate)->format('M d, Y') }}</strong>.
                </div>
            @endif

            @if($errors->has('requested_schedule_date') || $errors->has('requested_schedule_time'))
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700 font-semibold flex items-start gap-2" role="alert">
                    <i class="bi bi-exclamation-circle-fill mt-0.5 shrink-0"></i>
                    <span>{{ $errors->first('requested_schedule_date') ?: $errors->first('requested_schedule_time') }}</span>
                </div>
            @endif

            <div id="rescheduleClientError" class="hidden p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-700 font-semibold items-start gap-2" role="alert">
                <i class="bi bi-exclamation-circle-fill mt-0.5 shrink-0"></i>
                <span id="rescheduleClientErrorText"></span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="requested_schedule_date" class="block text-xs font-bold text-slate-700 mb-1">New Date</label>
                    <input type="date" id="requested_schedule_date" name="requested_schedule_date" required
                        min="{{ $minRescheduleDate }}"
                        data-min-date="{{ $minRescheduleDate }}"
                        data-today-date="{{ $todayManilaStr }}"
                        data-now-minutes="{{ $nowManilaMinutes }}"
                        value="{{ $defaultRescheduleDate }}"
                        class="w-full px-3 py-2 text-xs font-semibold text-slate-900 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-indigo-500">
                </div>
                <div>
                    <label for="requested_schedule_time" class="block text-xs font-bold text-slate-700 mb-1">New Time (8 AM – 5 PM)</label>
                    <select id="requested_schedule_time" name="requested_schedule_time" required
                        class="w-full px-3 py-2 text-xs font-semibold text-slate-900 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-indigo-500 cursor-pointer">
                        @foreach($storeTimeSlots as $slot)
                            <option value="{{ $slot['value'] }}"
                                    data-minutes="{{ $slot['minutes'] }}"
                                    data-label="{{ $slot['label'] }}"
                                    {{ $defaultRescheduleTime === $slot['value'] ? 'selected' : '' }}>
                                {{ $slot['label'] }}
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label for="reschedule_reason" class="block text-xs font-bold text-slate-700 mb-1">Reason (Optional)</label>
                <textarea id="reschedule_reason" name="reason" rows="2" maxlength="500"
                    placeholder="e.g., Will be home in the afternoon instead"
                    class="w-full px-3 py-2 text-xs text-slate-900 bg-slate-50 border border-slate-200 rounded-xl focus:outline-none focus:border-indigo-500 resize-none">{{ old('reason') }}</textarea>
            </div>

            <div class="flex items-center justify-end gap-2 pt-2 border-t border-slate-100">
                <button type="button" onclick="closeRescheduleOrderModal()" class="px-4 py-2 rounded-xl text-xs font-bold text-slate-600 bg-slate-100 hover:bg-slate-200 transition cursor-pointer">
                    Cancel
                </button>
                <button type="submit" id="rescheduleSubmitBtn" class="px-4 py-2 rounded-xl text-xs font-bold text-white bg-indigo-600 hover:bg-indigo-700 disabled:opacity-50 disabled:cursor-not-allowed transition cursor-pointer">
                    Submit Request
                </button>
            </div>
        </form>
    </div>
</div>
@endif
@endsection
