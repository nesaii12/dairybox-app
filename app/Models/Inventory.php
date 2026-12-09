<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Schema;

class Inventory extends Model
{
    use HasFactory;

    protected $fillable = [
        'product_id',
        'batch_number',
        'stock_in',
        'stock_out',
        'remaining_stock',
        'stock_in_date',
        'manufacturing_date',
        'expiration_date',
        'remarks',
    ];

    protected function casts(): array
    {
        return [
            'stock_in_date' => 'date',
            'manufacturing_date' => 'date',
            'expiration_date' => 'date',
        ];
    }

    /**
     * Check whether the inventories table has the batch_number column.
     */
    public static function hasBatchNumberColumn(): bool
    {
        try {
            return Schema::hasColumn('inventories', 'batch_number');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Check whether the inventories table has the stock_in_date column.
     */
    public static function hasStockInDateColumn(): bool
    {
        try {
            return Schema::hasColumn('inventories', 'stock_in_date');
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Human-readable batch identifier (uses explicit batch_number or legacy fallback).
     */
    public function displayBatchNumber(): string
    {
        $explicit = trim((string) ($this->batch_number ?? ''));
        if ($explicit !== '') {
            return $explicit;
        }

        return 'BATCH-' . str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Effective date this batch was stocked in (prefers stock_in_date, falls back to created_at).
     */
    public function effectiveStockInDate(): ?Carbon
    {
        if ($this->stock_in_date) {
            return $this->stock_in_date instanceof Carbon
                ? $this->stock_in_date
                : Carbon::parse($this->stock_in_date);
        }

        return $this->created_at;
    }

    /**
     * Sort key string for chronological (FIFO) batch ordering.
     */
    public function fifoSortKey(): string
    {
        $datePart = $this->effectiveStockInDate()?->format('Y-m-d') ?? '9999-12-31';
        $createdPart = $this->created_at?->format('Y-m-d H:i:s') ?? '9999-12-31 23:59:59';

        return $datePart . '|' . $createdPart . '|' . str_pad((string) $this->id, 10, '0', STR_PAD_LEFT);
    }

    /**
     * Generate the next sequential batch number for a given stock-in date (e.g. BATCH-20261202-001).
     */
    public static function generateNextBatchNumber(?string $stockInDate = null): string
    {
        $date = $stockInDate ? Carbon::parse($stockInDate) : Carbon::now('Asia/Manila');
        $prefix = 'BATCH-' . $date->format('Ymd') . '-';

        $nextSeq = 1;

        if (self::hasBatchNumberColumn()) {
            $existing = static::where('batch_number', 'like', $prefix . '%')
                ->pluck('batch_number');

            foreach ($existing as $code) {
                $suffix = substr((string) $code, strlen($prefix));
                if (ctype_digit($suffix)) {
                    $num = (int) $suffix;
                    if ($num >= $nextSeq) {
                        $nextSeq = $num + 1;
                    }
                }
            }

            $candidate = $prefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
            while (static::where('batch_number', $candidate)->exists()) {
                $nextSeq++;
                $candidate = $prefix . str_pad((string) $nextSeq, 3, '0', STR_PAD_LEFT);
            }

            return $candidate;
        }

        $countForDay = static::where('stock_in', '>', 0)
            ->whereDate('created_at', $date->toDateString())
            ->count();

        return $prefix . str_pad((string) ($countForDay + 1), 3, '0', STR_PAD_LEFT);
    }

    /**
     * Get the product this inventory batch belongs to.
     */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    /**
     * Scope to get batches with remaining stock, ordered FIFO (oldest stock-in first).
     */
    public function scopeAvailableFifo($query)
    {
        $query->where('remaining_stock', '>', 0);

        if (self::hasStockInDateColumn()) {
            $query->orderByRaw('COALESCE(stock_in_date, DATE(created_at)) ASC');
        }

        return $query->orderBy('created_at', 'asc')->orderBy('id', 'asc');
    }
}
