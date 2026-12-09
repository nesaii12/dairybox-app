<?php

namespace App\Events;

use App\Models\ChatMessage;
use Illuminate\Broadcasting\InteractsWithSockets;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

class ChatMessageSent implements ShouldBroadcastNow
{
    use Dispatchable, InteractsWithSockets, SerializesModels;

    public $afterCommit = true;

    public array $message;

    public array $meta;

    /** @var array<int, int> */
    protected array $recipientIds;

    /**
     * @param array<int, int> $recipientIds
     * @param array<string, mixed> $meta
     */
    public function __construct(ChatMessage $chatMessage, array $recipientIds = [], array $meta = [])
    {
        $this->message = $chatMessage->toPayload();
        $this->recipientIds = array_values(array_unique(array_map('intval', $recipientIds)));
        $this->meta = $meta;
    }

    public function broadcastOn(): array
    {
        $channels = [
            new PrivateChannel('transaction.chat.' . $this->message['chat_thread_id']),
        ];

        foreach ($this->recipientIds as $recipientId) {
            $channels[] = new PrivateChannel('App.Models.User.' . $recipientId);
        }

        return $channels;
    }

    public function broadcastAs(): string
    {
        return 'message.sent';
    }
}
