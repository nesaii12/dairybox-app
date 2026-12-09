<?php

namespace App\Http\Controllers;

use App\Events\ChatMessageSent;
use App\Models\AppNotification;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\Order;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ChatController extends Controller
{
    /**
     * List direct contacts/conversations AND accessible order & reservation threads,
     * plus unread counts and the latest unread incoming message for real-time notifications.
     */
    public function threads(Request $request): JsonResponse
    {
        $user = $request->user();
        $role = $user->role;

        // 1. Direct Conversations & Allowed Contacts (Admin <-> Rider, Rider <-> Customer, Customer <-> Admin)
        $allowedTargetRoles = match ($role) {
            'admin' => ['rider', 'customer'],
            'rider' => ['admin', 'customer'],
            'customer' => ['admin', 'rider'],
            default => [],
        };

        $contacts = User::whereIn('role', $allowedTargetRoles)
            ->where('id', '!=', $user->id)
            ->orderByRaw("CASE role WHEN 'admin' THEN 1 WHEN 'rider' THEN 2 ELSE 3 END")
            ->orderBy('name')
            ->get(['id', 'name', 'role', 'phone']);

        // Load all existing direct threads involving this user in a single query
        $directTypeMap = [];
        foreach ($contacts as $contact) {
            $directTypeMap[$contact->id] = ChatThread::directTypeFor((int) $user->id, (int) $contact->id);
        }

        $existingDirectThreads = !empty($directTypeMap)
            ? ChatThread::with(['messages' => fn ($q) => $q->latest('id')->limit(1)])
                ->whereIn('chatable_type', array_values($directTypeMap))
                ->get()
                ->keyBy('chatable_type')
            : collect();

        $directItems = collect();
        $latestUnreadCandidate = null;

        foreach ($contacts as $contact) {
            $directType = $directTypeMap[$contact->id];
            /** @var ChatThread|null $thread */
            $thread = $existingDirectThreads->get($directType);
            $lastMsg = $thread?->messages->first();
            $unread = $thread ? $thread->unreadCountForUser($user) : 0;

            if ($unread > 0 && $thread) {
                $latestUnreadMsg = $thread->messages()
                    ->with('sender')
                    ->whereNull('read_at')
                    ->where('sender_id', '!=', $user->id)
                    ->latest('id')
                    ->first();

                if ($latestUnreadMsg && (!$latestUnreadCandidate || $latestUnreadMsg->id > $latestUnreadCandidate['id'])) {
                    $latestUnreadCandidate = [
                        'id' => $latestUnreadMsg->id,
                        'chat_thread_id' => $thread->id,
                        'chat_type' => 'direct',
                        'chat_id' => $contact->id,
                        'reference' => $contact->name,
                        'sender_id' => $latestUnreadMsg->sender_id,
                        'sender_name' => $latestUnreadMsg->sender?->name ?? $contact->name,
                        'sender_role' => $latestUnreadMsg->sender_role,
                        'body' => $latestUnreadMsg->body ?: 'Sent a photo attachment',
                        'time_formatted' => $latestUnreadMsg->created_at?->copy()->timezone('Asia/Manila')->format('h:i A') ?? 'Just now',
                    ];
                }
            }

            $directItems->push([
                'type' => 'direct',
                'id' => $contact->id,
                'thread_id' => $thread?->id,
                'reference' => $contact->name,
                'recipient_id' => $contact->id,
                'recipient_name' => $contact->name,
                'recipient_role' => $contact->role,
                'status_label' => ucfirst($contact->role),
                'subtitle' => ucfirst($contact->role) . ($contact->phone ? ' · ' . $contact->phone : ''),
                'has_messages' => $lastMsg !== null,
                'last_message' => $lastMsg ? ($lastMsg->body ?: 'Sent an attachment') : 'Start a conversation',
                'last_time' => $lastMsg?->created_at?->copy()->timezone('Asia/Manila')->format('h:i A') ?? '',
                'sort_ts' => $lastMsg?->created_at?->timestamp ?? 0,
                'unread_count' => $unread,
            ]);
        }

        $sortedDirect = $directItems
            ->sortBy([
                ['unread_count', 'desc'],
                ['sort_ts', 'desc'],
                ['recipient_name', 'asc'],
            ])
            ->values();

        // 2. Transaction Threads (Orders & Reservations)
        $ordersQuery = Order::with(['customer', 'rider', 'chatThread.messages' => fn ($q) => $q->latest('id')->limit(1)])
            ->latest('updated_at')
            ->limit(15);

        $reservationsQuery = Reservation::with(['customer', 'rider', 'order.rider', 'chatThread.messages' => fn ($q) => $q->latest('id')->limit(1)])
            ->latest('updated_at')
            ->limit(15);

        if ($user->isCustomer()) {
            $ordersQuery->where('customer_id', $user->id);
            $reservationsQuery->where('customer_id', $user->id);
        } elseif ($user->isRider()) {
            $ordersQuery->where('rider_id', $user->id);
            $reservationsQuery->where(function ($q) use ($user) {
                $q->where('rider_id', $user->id)
                    ->orWhereHas('order', fn ($oq) => $oq->where('rider_id', $user->id));
            });
        }

        $transactionItems = collect();

        foreach ($ordersQuery->get() as $order) {
            $thread = $order->chatThread;
            $lastMsg = $thread?->messages->first();
            $unread = $thread ? $thread->unreadCountForRole($role) : 0;

            if ($unread > 0 && $thread) {
                $latestUnreadMsg = $thread->messages()
                    ->with('sender')
                    ->whereNull('read_at')
                    ->where('sender_role', '!=', $role)
                    ->latest('id')
                    ->first();

                if ($latestUnreadMsg && (!$latestUnreadCandidate || $latestUnreadMsg->id > $latestUnreadCandidate['id'])) {
                    $latestUnreadCandidate = [
                        'id' => $latestUnreadMsg->id,
                        'chat_thread_id' => $thread->id,
                        'chat_type' => 'order',
                        'chat_id' => $order->id,
                        'reference' => 'Order #' . $order->order_number,
                        'sender_id' => $latestUnreadMsg->sender_id,
                        'sender_name' => $latestUnreadMsg->sender?->name ?? ucfirst($latestUnreadMsg->sender_role),
                        'sender_role' => $latestUnreadMsg->sender_role,
                        'body' => $latestUnreadMsg->body ?: 'Sent a photo attachment',
                        'time_formatted' => $latestUnreadMsg->created_at?->copy()->timezone('Asia/Manila')->format('h:i A') ?? 'Just now',
                    ];
                }
            }

            $transactionItems->push([
                'type' => 'order',
                'id' => $order->id,
                'thread_id' => $thread?->id,
                'reference' => 'Order #' . $order->order_number,
                'status_label' => $order->order_status,
                'subtitle' => $user->isCustomer()
                    ? ($order->rider ? 'Rider: ' . $order->rider->name : 'Admin Support')
                    : ($order->customer?->name ?? 'Customer'),
                'last_message' => $lastMsg ? ($lastMsg->body ?: 'Sent an attachment') : 'No messages yet',
                'last_time' => $lastMsg?->created_at?->copy()->timezone('Asia/Manila')->format('h:i A')
                    ?? $order->updated_at?->copy()->timezone('Asia/Manila')->format('M d'),
                'sort_ts' => ($lastMsg?->created_at ?? $order->updated_at)?->timestamp ?? 0,
                'unread_count' => $unread,
            ]);
        }

        foreach ($reservationsQuery->get() as $reservation) {
            $thread = $reservation->chatThread;
            $lastMsg = $thread?->messages->first();
            $unread = $thread ? $thread->unreadCountForRole($role) : 0;

            if ($unread > 0 && $thread) {
                $latestUnreadMsg = $thread->messages()
                    ->with('sender')
                    ->whereNull('read_at')
                    ->where('sender_role', '!=', $role)
                    ->latest('id')
                    ->first();

                if ($latestUnreadMsg && (!$latestUnreadCandidate || $latestUnreadMsg->id > $latestUnreadCandidate['id'])) {
                    $latestUnreadCandidate = [
                        'id' => $latestUnreadMsg->id,
                        'chat_thread_id' => $thread->id,
                        'chat_type' => 'reservation',
                        'chat_id' => $reservation->id,
                        'reference' => $reservation->reservation_code,
                        'sender_id' => $latestUnreadMsg->sender_id,
                        'sender_name' => $latestUnreadMsg->sender?->name ?? ucfirst($latestUnreadMsg->sender_role),
                        'sender_role' => $latestUnreadMsg->sender_role,
                        'body' => $latestUnreadMsg->body ?: 'Sent a photo attachment',
                        'time_formatted' => $latestUnreadMsg->created_at?->copy()->timezone('Asia/Manila')->format('h:i A') ?? 'Just now',
                    ];
                }
            }

            $transactionItems->push([
                'type' => 'reservation',
                'id' => $reservation->id,
                'thread_id' => $thread?->id,
                'reference' => $reservation->reservation_code,
                'status_label' => $reservation->status,
                'subtitle' => $user->isCustomer()
                    ? 'Reservation Inquiry'
                    : ($reservation->customer_name ?? $reservation->customer?->name ?? 'Customer'),
                'last_message' => $lastMsg ? ($lastMsg->body ?: 'Sent an attachment') : 'No messages yet',
                'last_time' => $lastMsg?->created_at?->copy()->timezone('Asia/Manila')->format('h:i A')
                    ?? $reservation->updated_at?->copy()->timezone('Asia/Manila')->format('M d'),
                'sort_ts' => ($lastMsg?->created_at ?? $reservation->updated_at)?->timestamp ?? 0,
                'unread_count' => $unread,
            ]);
        }

        $sortedTransactions = $transactionItems->sortByDesc('sort_ts')->take(20)->values();
        $directUnread = (int) $sortedDirect->sum('unread_count');
        $transactionUnread = (int) $sortedTransactions->sum('unread_count');
        $totalUnread = $directUnread + $transactionUnread;

        return response()->json([
            'direct_threads' => $sortedDirect,
            'transaction_threads' => $sortedTransactions,
            'threads' => $sortedTransactions,
            'direct_unread' => $directUnread,
            'transaction_unread' => $transactionUnread,
            'total_unread' => $totalUnread,
            'latest_unread_message' => $latestUnreadCandidate,
        ]);
    }

    /**
     * Fetch or auto-initialize a direct or transaction chat thread and mark incoming messages as read.
     */
    public function showThread(Request $request, string $type, int $id): JsonResponse
    {
        $user = $request->user();
        $normalizedType = strtolower($type);

        // Direct 1-to-1 chat anytime (Admin <-> Rider, Rider <-> Customer, Customer <-> Admin)
        if ($normalizedType === 'direct') {
            $recipient = User::find($id);
            if (!$recipient) {
                return response()->json(['message' => 'User not found.'], 404);
            }

            if (!ChatThread::isAllowedDirectPair($user, $recipient)) {
                return response()->json(['message' => 'Direct messaging is only available between Admin, Rider, and Customer accounts.'], 403);
            }

            $thread = ChatThread::findOrCreateDirect($user, $recipient);

            // Mark incoming unread messages as read
            $thread->messages()
                ->whereNull('read_at')
                ->where('sender_id', '!=', $user->id)
                ->update(['read_at' => now('Asia/Manila')]);

            // Mark matching chat AppNotifications as read
            AppNotification::where('user_id', $user->id)
                ->where('is_read', false)
                ->where('link', 'like', '%open_chat=direct-' . $recipient->id . '%')
                ->update(['is_read' => true]);

            $messages = $thread->messages()
                ->with('sender')
                ->orderBy('id')
                ->get()
                ->map(fn (ChatMessage $msg) => $msg->toPayload())
                ->values();

            return response()->json([
                'thread' => [
                    'id' => $thread->id,
                    'status' => $thread->status,
                    'type' => 'direct',
                    'chatable_id' => $recipient->id,
                    'reference' => $recipient->name,
                    'status_label' => ucfirst($recipient->role),
                    'fulfillment' => 'Direct Message',
                    'recipient_id' => $recipient->id,
                    'recipient_name' => $recipient->name,
                    'recipient_role' => $recipient->role,
                    'customer_name' => $recipient->role === 'customer' ? $recipient->name : ($user->isCustomer() ? $user->name : null),
                    'rider_name' => $recipient->role === 'rider' ? $recipient->name : ($user->isRider() ? $user->name : null),
                    'has_rider' => $recipient->role === 'rider' || $user->isRider(),
                ],
                'messages' => $messages,
                'unread_count' => 0,
            ]);
        }

        $chatable = match ($normalizedType) {
            'order' => Order::with(['customer', 'rider', 'reservation'])->find($id),
            'reservation' => Reservation::with(['customer', 'rider', 'order.rider'])->find($id),
            default => null,
        };

        if (!$chatable) {
            return response()->json(['message' => 'Transaction not found.'], 404);
        }

        if (!ChatThread::canUserAccessChatable($user, $chatable)) {
            return response()->json(['message' => 'Unauthorized to access this chat thread.'], 403);
        }

        $thread = ChatThread::firstOrCreate(
            [
                'chatable_type' => $chatable::class,
                'chatable_id' => $chatable->id,
            ],
            [
                'status' => ChatThread::STATUS_OPEN,
            ]
        );

        // Mark unread messages from other roles as read
        $thread->messages()
            ->whereNull('read_at')
            ->where('sender_role', '!=', $user->role)
            ->update(['read_at' => now('Asia/Manila')]);

        AppNotification::where('user_id', $user->id)
            ->where('is_read', false)
            ->where('link', 'like', '%open_chat=' . $normalizedType . '-' . $chatable->id . '%')
            ->update(['is_read' => true]);

        $messages = $thread->messages()
            ->with('sender')
            ->orderBy('id')
            ->get()
            ->map(fn (ChatMessage $msg) => $msg->toPayload())
            ->values();

        return response()->json([
            'thread' => $this->formatThreadMeta($thread, $chatable, $normalizedType),
            'messages' => $messages,
            'unread_count' => 0,
        ]);
    }

    /**
     * Store a new message in a direct or transaction chat thread, broadcast it in real time,
     * and create real-time notifications for the recipient(s).
     */
    public function storeMessage(Request $request, ChatThread $thread): JsonResponse
    {
        $user = $request->user();
        if (!$thread->isDirect()) {
            $thread->loadMissing('chatable');
        }

        if (!$thread->canAccess($user)) {
            return response()->json(['message' => 'Unauthorized to post in this chat thread.'], 403);
        }

        if ($thread->status === ChatThread::STATUS_CLOSED) {
            return response()->json(['message' => 'This chat thread is closed.'], 422);
        }

        $validated = $request->validate([
            'body' => ['nullable', 'string', 'max:2000'],
            'attachment' => ['nullable', 'image', 'max:10240'],
        ]);

        $body = trim((string) ($validated['body'] ?? ''));
        $attachmentPath = null;

        if ($request->hasFile('attachment')) {
            $attachmentPath = $request->file('attachment')->store('chat-attachments', 'public');
        }

        if ($body === '' && $attachmentPath === null) {
            return response()->json([
                'message' => 'Please enter a message or attach a photo.',
            ], 422);
        }

        $message = ChatMessage::create([
            'chat_thread_id' => $thread->id,
            'sender_id' => $user->id,
            'sender_role' => $user->role,
            'body' => $body !== '' ? $body : null,
            'attachment_path' => $attachmentPath,
            'created_at' => now('Asia/Manila'),
            'updated_at' => now('Asia/Manila'),
        ]);

        $message->load('sender');

        // Resolve recipients and build notification / broadcast metadata
        $recipientIds = $thread->recipientIdsForSender($user);
        $broadcastMeta = $this->buildBroadcastMeta($thread, $user);

        // Create database notifications for every recipient so their bell & live pollers alert immediately
        $this->notifyRecipients($thread, $user, $recipientIds, $body !== '' ? $body : 'Sent a photo attachment');

        try {
            broadcast(new ChatMessageSent($message, $recipientIds, $broadcastMeta))->toOthers();
        } catch (\Throwable $e) {
            Log::warning('ChatMessageSent broadcast failed: ' . $e->getMessage());
        }

        return response()->json([
            'message' => $message->toPayload(),
        ], 201);
    }

    /**
     * Metadata included in the broadcast payload so recipients' live toasts open the right thread.
     */
    private function buildBroadcastMeta(ChatThread $thread, User $sender): array
    {
        if ($thread->isDirect()) {
            return [
                'chat_type' => 'direct',
                'chat_id' => $sender->id,
                'reference' => $sender->name,
            ];
        }

        $chatable = $thread->chatable;
        if ($chatable instanceof Order) {
            return [
                'chat_type' => 'order',
                'chat_id' => $chatable->id,
                'reference' => 'Order #' . $chatable->order_number,
            ];
        }

        if ($chatable instanceof Reservation) {
            return [
                'chat_type' => 'reservation',
                'chat_id' => $chatable->id,
                'reference' => $chatable->reservation_code,
            ];
        }

        return [];
    }

    /**
     * Create AppNotification entries for message recipients with direct-open chat links.
     *
     * @param array<int, int> $recipientIds
     */
    private function notifyRecipients(ChatThread $thread, User $sender, array $recipientIds, string $previewText): void
    {
        if (empty($recipientIds)) {
            return;
        }

        $recipients = User::whereIn('id', $recipientIds)->get(['id', 'role']);
        $senderRoleLabel = ucfirst($sender->role);
        $snippet = Str::limit($previewText, 120);

        $openChatParam = null;
        $contextTitle = "New Message from {$sender->name} ({$senderRoleLabel})";

        if ($thread->isDirect()) {
            $openChatParam = 'direct-' . $sender->id;
        } elseif ($thread->chatable instanceof Order) {
            $openChatParam = 'order-' . $thread->chatable->id;
            $contextTitle = "New Message on Order #{$thread->chatable->order_number}";
        } elseif ($thread->chatable instanceof Reservation) {
            $openChatParam = 'reservation-' . $thread->chatable->id;
            $contextTitle = "New Message on {$thread->chatable->reservation_code}";
        }

        foreach ($recipients as $recipient) {
            $link = match ($recipient->role) {
                'admin' => route('admin.dashboard', $openChatParam ? ['open_chat' => $openChatParam] : []),
                'rider' => route('rider.dashboard', $openChatParam ? ['open_chat' => $openChatParam] : []),
                default => route('customer.catalog', $openChatParam ? ['open_chat' => $openChatParam] : []),
            };

            AppNotification::create([
                'user_id' => $recipient->id,
                'title' => $contextTitle,
                'message' => "{$sender->name}: {$snippet}",
                'link' => $link,
                'is_read' => false,
            ]);
        }
    }

    private function formatThreadMeta(ChatThread $thread, Order|Reservation $chatable, string $type): array
    {
        if ($chatable instanceof Order) {
            $reference = 'Order #' . $chatable->order_number;
            $statusLabel = $chatable->order_status;
            $customerName = $chatable->reservation?->customer_name ?? $chatable->customer?->name ?? 'Customer';
            $riderName = $chatable->rider?->name;
            $fulfillment = $chatable->order_type;
        } else {
            $reference = $chatable->reservation_code;
            $statusLabel = $chatable->status;
            $customerName = $chatable->customer_name ?? $chatable->customer?->name ?? 'Customer';
            $riderName = $chatable->rider?->name ?? $chatable->order?->rider?->name;
            $fulfillment = $chatable->fulfillment_type ?? 'Pickup';
        }

        return [
            'id' => $thread->id,
            'status' => $thread->status,
            'type' => $type,
            'chatable_id' => $chatable->id,
            'reference' => $reference,
            'status_label' => $statusLabel,
            'fulfillment' => $fulfillment,
            'customer_name' => $customerName,
            'rider_name' => $riderName,
            'has_rider' => !empty($riderName),
        ];
    }
}
