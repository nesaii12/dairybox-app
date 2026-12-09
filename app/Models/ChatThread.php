<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class ChatThread extends Model
{
    use HasFactory;

    public const STATUS_OPEN = 'open';
    public const STATUS_CLOSED = 'closed';
    public const DIRECT_PREFIX = 'direct:';

    protected $fillable = [
        'chatable_type',
        'chatable_id',
        'status',
    ];

    public function chatable(): MorphTo
    {
        return $this->morphTo();
    }

    public function messages(): HasMany
    {
        return $this->hasMany(ChatMessage::class, 'chat_thread_id');
    }

    /**
     * Check whether this thread is a direct 1-to-1 conversation between two users.
     */
    public function isDirect(): bool
    {
        return str_starts_with((string) $this->chatable_type, self::DIRECT_PREFIX);
    }

    /**
     * Deterministic morph key for a direct pair of users.
     */
    public static function directTypeFor(int $userAId, int $userBId): string
    {
        $min = min($userAId, $userBId);
        $max = max($userAId, $userBId);

        return self::DIRECT_PREFIX . $min . ':' . $max;
    }

    /**
     * Parse both participant user IDs from a direct thread's chatable_type.
     *
     * @return array<int, int>
     */
    public function directParticipantIds(): array
    {
        if (!$this->isDirect()) {
            return [];
        }

        $parts = explode(':', (string) $this->chatable_type);
        if (count($parts) !== 3 || !is_numeric($parts[1]) || !is_numeric($parts[2])) {
            return [];
        }

        return [(int) $parts[1], (int) $parts[2]];
    }

    /**
     * Return the other user's ID in a direct thread relative to the given viewer.
     */
    public function otherParticipantId(int $viewerUserId): ?int
    {
        foreach ($this->directParticipantIds() as $id) {
            if ($id !== $viewerUserId) {
                return $id;
            }
        }

        return null;
    }

    /**
     * Allowed anytime direct chat pairs:
     * Admin <-> Rider, Rider <-> Customer, Customer <-> Admin.
     */
    public static function isAllowedDirectPair(User $userA, User $userB): bool
    {
        if ((int) $userA->id === (int) $userB->id) {
            return false;
        }

        $roles = [$userA->role, $userB->role];
        sort($roles);

        return in_array($roles, [
            ['admin', 'customer'],
            ['admin', 'rider'],
            ['customer', 'rider'],
        ], true);
    }

    /**
     * Find or create a direct 1-to-1 chat thread between two allowed users.
     */
    public static function findOrCreateDirect(User $userA, User $userB): self
    {
        $min = min((int) $userA->id, (int) $userB->id);
        $directType = self::directTypeFor((int) $userA->id, (int) $userB->id);

        return static::firstOrCreate(
            [
                'chatable_type' => $directType,
                'chatable_id' => $min,
            ],
            [
                'status' => self::STATUS_OPEN,
            ]
        );
    }

    /**
     * Determine whether the given user is authorized to view/post in this thread.
     */
    public function canAccess(User $user): bool
    {
        if ($this->isDirect()) {
            return in_array((int) $user->id, $this->directParticipantIds(), true);
        }

        return static::canUserAccessChatable($user, $this->chatable);
    }

    /**
     * Determine all recipient user IDs that should be notified when $sender posts in this thread.
     *
     * @return array<int, int>
     */
    public function recipientIdsForSender(User $sender): array
    {
        if ($this->isDirect()) {
            $otherId = $this->otherParticipantId((int) $sender->id);
            return $otherId ? [$otherId] : [];
        }

        $chatable = $this->chatable;
        $recipientIds = [];

        if ($chatable instanceof Order) {
            if ($chatable->customer_id) {
                $recipientIds[] = (int) $chatable->customer_id;
            }
            if ($chatable->rider_id) {
                $recipientIds[] = (int) $chatable->rider_id;
            }
            if (!$sender->isAdmin()) {
                foreach (User::where('role', 'admin')->pluck('id') as $adminId) {
                    $recipientIds[] = (int) $adminId;
                }
            }
        } elseif ($chatable instanceof Reservation) {
            if ($chatable->customer_id) {
                $recipientIds[] = (int) $chatable->customer_id;
            }
            $riderId = $chatable->rider_id ?? $chatable->order?->rider_id;
            if ($riderId) {
                $recipientIds[] = (int) $riderId;
            }
            if (!$sender->isAdmin()) {
                foreach (User::where('role', 'admin')->pluck('id') as $adminId) {
                    $recipientIds[] = (int) $adminId;
                }
            }
        }

        return array_values(array_unique(array_filter(
            $recipientIds,
            fn (int $id) => $id !== (int) $sender->id
        )));
    }

    /**
     * Determine whether the given user can access a chatable Order or Reservation.
     */
    public static function canUserAccessChatable(User $user, ?Model $chatable): bool
    {
        if ($user->isAdmin()) {
            return true;
        }

        if (!$chatable) {
            return false;
        }

        if ($chatable instanceof Order) {
            if ($user->isCustomer()) {
                return (int) $chatable->customer_id === (int) $user->id;
            }

            if ($user->isRider()) {
                return $chatable->rider_id !== null && (int) $chatable->rider_id === (int) $user->id;
            }

            return false;
        }

        if ($chatable instanceof Reservation) {
            if ($user->isCustomer()) {
                return $chatable->customer_id !== null && (int) $chatable->customer_id === (int) $user->id;
            }

            if ($user->isRider()) {
                if ($chatable->rider_id !== null && (int) $chatable->rider_id === (int) $user->id) {
                    return true;
                }

                $chatable->loadMissing('order');
                return $chatable->order !== null
                    && $chatable->order->rider_id !== null
                    && (int) $chatable->order->rider_id === (int) $user->id;
            }

            return false;
        }

        return false;
    }

    /**
     * Count unread messages from other roles for the given viewer role.
     */
    public function unreadCountForRole(string $viewerRole): int
    {
        return $this->messages()
            ->whereNull('read_at')
            ->where('sender_role', '!=', $viewerRole)
            ->count();
    }

    /**
     * Count unread messages from other users for the given viewer.
     */
    public function unreadCountForUser(User $viewer): int
    {
        return $this->messages()
            ->whereNull('read_at')
            ->where('sender_id', '!=', $viewer->id)
            ->count();
    }
}
