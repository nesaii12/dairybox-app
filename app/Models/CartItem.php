<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CartItem extends Model
{
    protected $fillable = [
        'cart_id',
        'product_id',
        'quantity',
        'subtotal',
    ];

    protected function casts(): array
    {
        return [
            'subtotal' => 'decimal:2',
        ];
    }

    /**
     * Get the dynamic unit price for this cart item based on customized size.
     */
    public function getUnitPriceAttribute(): float
    {
        if ($this->quantity > 0 && (float) $this->subtotal > 0) {
            if ($this->quantity >= Order::BULK_DISCOUNT_MIN_QTY && $this->product) {
                $custom = Product::getCartItemCustomization($this->id, $this->product);
                $catalogPrice = (float) $this->product->getPriceForSize($custom['size'] ?? 'Medium');
                $catalogBulk = Order::calculateLinePricing($catalogPrice, (int) $this->quantity)['subtotal'];
                if (abs((float) $this->subtotal - $catalogBulk) <= 0.02) {
                    return $catalogPrice;
                }

                $basePrice = (float) $this->product->price;
                $baseBulk = Order::calculateLinePricing($basePrice, (int) $this->quantity)['subtotal'];
                if (abs((float) $this->subtotal - $baseBulk) <= 0.02) {
                    return $basePrice;
                }
            }

            return round((float) $this->subtotal / $this->quantity, 2);
        }

        if ($this->product) {
            $custom = Product::getCartItemCustomization($this->id, $this->product);
            return (float) $this->product->getPriceForSize($custom['size'] ?? 'Medium');
        }

        return 0.00;
    }

    /**
     * Breakdown of raw subtotal, 5% bulk discount (when qty >= 12), and final line subtotal.
     *
     * @return array{unit_price: float, quantity: int, raw_subtotal: float, discount_rate: float, discount_amount: float, subtotal: float, has_bulk_discount: bool}
     */
    public function getPricingAttribute(): array
    {
        return Order::calculateLinePricing($this->unit_price, (int) $this->quantity);
    }

    /**
     * Get the cart this item belongs to.
     */
    public function cart(): BelongsTo
    {
        return $this->belongsTo(Cart::class);
    }

    /**
     * Get the product for this cart item.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
