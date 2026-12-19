<?php

namespace Tests\Feature;

use App\Events\MessageDeleted;
use App\Events\MessagePinned;
use App\Events\MessageUpdated;
use App\Models\ChatMessage;
use App\Models\Guest;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Str;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ChatMessageActionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_author_can_update_own_message_and_broadcasts_event(): void
    {
        Event::fake([MessageUpdated::class]);

        $author = Guest::create(['guest_token' => (string) Str::uuid(),
            'username' => 'alice',
            'password' => bcrypt('secret123'),
            'nickname' => 'Alice',
        ]);
        $message = ChatMessage::create([
            'guest_id' => $author->id,
            'content' => 'Original text',
        ]);

        Sanctum::actingAs($author);

        $response = $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Edited text',
        ]);

        $response->assertOk()
            ->assertJsonPath('data.content', 'Edited text');

        $this->assertNotNull($response->json('data.edited_at'));
        $this->assertDatabaseHas('chat_messages', [
            'id' => $message->id,
            'content' => 'Edited text',
        ]);

        Event::assertDispatched(MessageUpdated::class, fn ($e) => $e->message->id === $message->id);
    }

    public function test_non_author_cannot_update_message(): void
    {
        $author = Guest::create(['guest_token' => (string) Str::uuid(),
            'username' => 'alice',
            'password' => bcrypt('secret123'),
            'nickname' => 'Alice',
        ]);
        $other = Guest::create(['guest_token' => (string) Str::uuid(),
            'username' => 'bob',
            'password' => bcrypt('secret123'),
            'nickname' => 'Bob',
        ]);
        $message = ChatMessage::create([
            'guest_id' => $author->id,
            'content' => 'Original text',
        ]);

        Sanctum::actingAs($other);

        $this->putJson("/api/messages/{$message->id}", [
            'content' => 'Hacked text',
        ])->assertForbidden();
    }

    public function test_author_can_soft_delete_own_message_and_broadcasts_event(): void
    {
        Event::fake([MessageDeleted::class]);

        $author = Guest::create(['guest_token' => (string) Str::uuid(),
            'username' => 'alice',
            'password' => bcrypt('secret123'),
            'nickname' => 'Alice',
        ]);
        $message = ChatMessage::create([
            'guest_id' => $author->id,
            'content' => 'To be deleted',
        ]);

        Sanctum::actingAs($author);

        $this->deleteJson("/api/messages/{$message->id}")
            ->assertOk()
            ->assertJson(['deleted' => true, 'id' => $message->id]);

        $this->assertSoftDeleted('chat_messages', ['id' => $message->id]);
        Event::assertDispatched(MessageDeleted::class, fn ($e) => $e->messageId === $message->id);
    }

    public function test_non_author_cannot_delete_message(): void
    {
        $author = Guest::create(['guest_token' => (string) Str::uuid(),
            'username' => 'alice',
            'password' => bcrypt('secret123'),
            'nickname' => 'Alice',
        ]);
        $other = Guest::create(['guest_token' => (string) Str::uuid(),
            'username' => 'bob',
            'password' => bcrypt('secret123'),
            'nickname' => 'Bob',
        ]);
        $message = ChatMessage::create([
            'guest_id' => $author->id,
            'content' => 'Keep me',
        ]);

        Sanctum::actingAs($other);

        $this->deleteJson("/api/messages/{$message->id}")
            ->assertForbidden();
    }

    public function test_authenticated_user_can_pin_and_unpin_global_message(): void
    {
        Event::fake([MessagePinned::class]);

        $author = Guest::create(['guest_token' => (string) Str::uuid(),
            'username' => 'alice',
            'password' => bcrypt('secret123'),
            'nickname' => 'Alice',
        ]);
        $message = ChatMessage::create([
            'guest_id' => $author->id,
            'content' => 'Important announcement',
        ]);

        Sanctum::actingAs($author);

        $pinRes = $this->postJson("/api/messages/{$message->id}/pin");
        $pinRes->assertOk();
        $this->assertNotNull($pinRes->json('data.pinned_at'));

        $unpinRes = $this->deleteJson("/api/messages/{$message->id}/pin");
        $unpinRes->assertOk();
        $this->assertNull($unpinRes->json('data.pinned_at'));

        Event::assertDispatchedTimes(MessagePinned::class, 2);
    }

    public function test_reply_to_deleted_message_returns_message_deleted_placeholder(): void
    {
        $author = Guest::create(['guest_token' => (string) Str::uuid(),
            'username' => 'alice',
            'password' => bcrypt('secret123'),
            'nickname' => 'Alice',
        ]);
        $parent = ChatMessage::create([
            'guest_id' => $author->id,
            'content' => 'Parent content',
        ]);
        $reply = ChatMessage::create([
            'guest_id' => $author->id,
            'reply_to_id' => $parent->id,
            'content' => 'Reply content',
        ]);

        $parent->delete();

        Sanctum::actingAs($author);

        $res = $this->getJson('/api/messages');
        $res->assertOk()
            ->assertJsonPath('data.0.reply_to.deleted', true)
            ->assertJsonPath('data.0.reply_to.preview', 'Message deleted');
    }

    public function test_store_message_is_idempotent_on_client_id(): void
    {
        $author = Guest::create(['guest_token' => (string) Str::uuid(),
            'username' => 'alice',
            'password' => bcrypt('secret123'),
            'nickname' => 'Alice',
        ]);
        Sanctum::actingAs($author);

        $clientId = (string) Str::uuid();

        $first = $this->postJson('/api/messages', [
            'client_id' => $clientId,
            'content' => 'Queued offline message',
        ])->assertCreated();

        $second = $this->postJson('/api/messages', [
            'client_id' => $clientId,
            'content' => 'Queued offline message',
        ])->assertOk();

        $this->assertSame($first->json('data.id'), $second->json('data.id'));
        $this->assertDatabaseCount('chat_messages', 1);
    }
}
