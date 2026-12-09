<?php

namespace Tests\Feature;

use App\Events\ChatMessageSent;
use App\Models\AppNotification;
use App\Models\ChatMessage;
use App\Models\ChatThread;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class DirectRealtimeChatTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $migrationFiles = glob(database_path('migrations/*.php'));
        sort($migrationFiles);

        foreach ($migrationFiles as $file) {
            $basename = basename($file);
            if ($basename === '2026_11_11_000001_create_rider_remittances_and_cash_ledger_tables.php') {
                if (!Schema::hasColumn('orders', 'remittance_id')) {
                    Schema::table('orders', function (Blueprint $table) {
                        $table->unsignedBigInteger('remittance_id')->nullable()->after('rider_id');
                    });
                }
                continue;
            }

            Artisan::call('migrate', ['--path' => 'database/migrations/' . $basename, '--force' => true]);
        }
    }

    public function test_admin_to_rider_direct_messaging_and_realtime_notifications(): void
    {
        Event::fake([ChatMessageSent::class]);

        $admin = User::factory()->create(['name' => 'Admin Boss', 'role' => 'admin', 'status' => 'active']);
        $rider = User::factory()->create(['name' => 'Juno Rider', 'role' => 'rider', 'status' => 'active']);

        // Admin initiates direct chat with Rider anytime (no order required)
        $open = $this->actingAs($admin)->getJson("/chat/thread/direct/{$rider->id}");
        $open->assertOk()
            ->assertJsonPath('thread.type', 'direct')
            ->assertJsonPath('thread.reference', 'Juno Rider');

        $threadId = $open->json('thread.id');

        // Admin sends message to Rider
        $this->actingAs($admin)->postJson("/chat/thread/{$threadId}/messages", [
            'body' => 'Please pick up the morning batch at 8 AM.',
        ])->assertCreated()
            ->assertJsonPath('message.sender_role', 'admin')
            ->assertJsonPath('message.body', 'Please pick up the morning batch at 8 AM.');

        // Broadcast dispatched on both thread channel and rider's private user notification channel
        Event::assertDispatched(ChatMessageSent::class, function (ChatMessageSent $event) use ($threadId, $rider) {
            $channels = array_map(fn ($ch) => $ch->name, $event->broadcastOn());
            return in_array("private-transaction.chat.{$threadId}", $channels, true)
                && in_array("private-App.Models.User.{$rider->id}", $channels, true);
        });

        // Database notification created for Rider
        $riderNotif = AppNotification::where('user_id', $rider->id)->first();
        $this->assertNotNull($riderNotif);
        $this->assertStringContainsString('Admin Boss', $riderNotif->title);
        $this->assertStringContainsString('open_chat=direct-' . $admin->id, $riderNotif->link);

        // Rider threads endpoint reports unread count and latest_unread_message for live toast
        $this->actingAs($rider)->getJson('/chat/threads')
            ->assertOk()
            ->assertJsonPath('direct_unread', 1)
            ->assertJsonPath('total_unread', 1)
            ->assertJsonPath('latest_unread_message.sender_name', 'Admin Boss')
            ->assertJsonPath('latest_unread_message.chat_type', 'direct')
            ->assertJsonPath('latest_unread_message.chat_id', $admin->id);

        // Rider opens direct chat with Admin -> marks message and notification as read
        $this->actingAs($rider)->getJson("/chat/thread/direct/{$admin->id}")
            ->assertOk()
            ->assertJsonCount(1, 'messages');

        $this->assertNotNull(ChatMessage::first()->read_at);
        $this->assertTrue((bool) $riderNotif->fresh()->is_read);

        // Rider replies back to Admin
        $this->actingAs($rider)->postJson("/chat/thread/{$threadId}/messages", [
            'body' => 'Copy that, on my way now!',
        ])->assertCreated();

        $this->assertSame(1, AppNotification::where('user_id', $admin->id)->count());
    }

    public function test_rider_to_customer_and_customer_to_admin_messaging_anytime(): void
    {
        Event::fake([ChatMessageSent::class]);

        $admin = User::factory()->create(['name' => 'DairyBox Admin', 'role' => 'admin', 'status' => 'active']);
        $rider = User::factory()->create(['name' => 'Marco Rider', 'role' => 'rider', 'status' => 'active']);
        $customer = User::factory()->create(['name' => 'Ana Customer', 'role' => 'customer', 'status' => 'active']);

        // 1. Rider-to-Customer direct chat
        $rcOpen = $this->actingAs($rider)->getJson("/chat/thread/direct/{$customer->id}");
        $rcOpen->assertOk()->assertJsonPath('thread.recipient_role', 'customer');
        $rcThreadId = $rcOpen->json('thread.id');

        $this->actingAs($rider)->postJson("/chat/thread/{$rcThreadId}/messages", [
            'body' => 'Hi Ana, I am near your barangay gate.',
        ])->assertCreated();

        $this->assertSame(1, AppNotification::where('user_id', $customer->id)->count());
        $this->actingAs($customer)->getJson('/chat/threads')
            ->assertOk()
            ->assertJsonPath('direct_unread', 1);

        // Customer replies to Rider
        $this->actingAs($customer)->postJson("/chat/thread/{$rcThreadId}/messages", [
            'body' => 'Thank you! Going out now.',
        ])->assertCreated();

        $this->assertSame(1, AppNotification::where('user_id', $rider->id)->count());

        // 2. Customer-to-Admin direct chat (even with zero orders)
        $caOpen = $this->actingAs($customer)->getJson("/chat/thread/direct/{$admin->id}");
        $caOpen->assertOk()->assertJsonPath('thread.recipient_role', 'admin');
        $caThreadId = $caOpen->json('thread.id');

        $this->actingAs($customer)->postJson("/chat/thread/{$caThreadId}/messages", [
            'body' => 'Hello Admin, do you have fresh carabao milk today?',
        ])->assertCreated();

        $this->assertSame(1, AppNotification::where('user_id', $admin->id)->count());
        $this->actingAs($admin)->getJson('/chat/threads')
            ->assertOk()
            ->assertJsonPath('direct_unread', 1)
            ->assertJsonPath('latest_unread_message.sender_name', 'Ana Customer');
    }

    public function test_direct_chat_enforces_role_pair_and_participant_authorization(): void
    {
        $customerA = User::factory()->create(['role' => 'customer', 'status' => 'active']);
        $customerB = User::factory()->create(['role' => 'customer', 'status' => 'active']);
        $rider = User::factory()->create(['role' => 'rider', 'status' => 'active']);
        $admin = User::factory()->create(['role' => 'admin', 'status' => 'active']);

        // Customer cannot directly chat with another Customer or with self
        $this->actingAs($customerA)->getJson("/chat/thread/direct/{$customerB->id}")->assertForbidden();
        $this->actingAs($customerA)->getJson("/chat/thread/direct/{$customerA->id}")->assertForbidden();

        // Private Admin <-> Rider thread cannot be posted into by an unrelated Customer
        $thread = ChatThread::findOrCreateDirect($admin, $rider);
        $this->actingAs($customerA)->postJson("/chat/thread/{$thread->id}/messages", [
            'body' => 'Trying to intrude',
        ])->assertForbidden();
    }
}
