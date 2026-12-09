<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderRescheduleRequest extends Model
{
    use HasFactory;

    public const STATUS_PENDING = 'pending';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';

    protected $fillable = [
        'order_id',
        'customer_id',
        'current_schedule_date',
        'current_schedule_time',
        'requested_schedule_date',
        'requested_schedule_time',
        'reason',
        'status',
        'admin_note',
        'reviewed_by',
        'reviewed_at',
    ];

    protected function casts(): array
    {
        return [
            'current_schedule_date' => 'date',
            'requested_schedule_date' => 'date',
            'reviewed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function customer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'customer_id');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isPending(): bool
    {
        return $this->status === self::STATUS_PENDING;
    }

    public function isApproved(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }

    public function isRejected(): bool
    {
        return $this->status === self::STATUS_REJECTED;
    }

    public function formattedRequestedSchedule(): string
    {
        $date = $this->requested_schedule_date ? $this->requested_schedule_date->format('M d, Y') : '—';
        if ($this->requested_schedule_time) {
            try {
                $time = Carbon::parse($this->requested_schedule_time)->format('h:i A');
                return "{$date} · {$time}";
            } catch (\Throwable $e) {
                return "{$date} · {$this->requested_schedule_time}";
            }
        }

        return $date;
    }

    public function formattedCurrentSchedule(): string
    {
        $date = $this->current_schedule_date ? $this->current_schedule_date->format('M d, Y') : '—';
        if ($this->current_schedule_time) {
            try {
                $time = Carbon::parse($this->current_schedule_time)->format('h:i A');
                return "{$date} · {$time}";
            } catch (\Throwable $e) {
                return "{$date} · {$this->current_schedule_time}";
            }
        }

        return $date;
    }

    public function statusLabel(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED => 'Reschedule Approved',
            self::STATUS_REJECTED => 'Reschedule Rejected',
            default => 'Reschedule Pending',
        };
    }

    public function statusBadgeClasses(): string
    {
        return match ($this->status) {
            self::STATUS_APPROVED => 'bg-emerald-50 text-emerald-700 border-emerald-200',
            self::STATUS_REJECTED => 'bg-rose-50 text-rose-700 border-rose-200',
            default => 'bg-amber-50 text-amber-800 border-amber-200',
        };
    }
}
