<?php

namespace Tests\Feature;

use App\Events\ChatMessageSent;
use App\Events\CommentCreated;
use App\Events\CommentDeleted;
use App\Events\DirectChanged;
use App\Events\DirectMessageSent;
use App\Events\NotificationCreated;
use App\Events\PostCreated;
use App\Events\PostDeleted;
use App\Events\PostUpdated;
use App\Events\ReactionChanged;
use App\Models\GroupChat;
use App\Models\Guest;
use App\Models\Post;
use App\Notifications\Activity;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Contracts\Broadcasting\Broadcaster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Event;
use Laravel\Sanctum\Sanctum;
use Minishlink\WebPush\MessageSentReport;
use Minishlink\WebPush\WebPush;
use Tests\TestCase;

class SocialTest extends TestCase
{
    use RefreshDatabase;

    private function user($name)
    {
        return Guest::create(['nickname' => $name, 'username' => $name, 'guest_token' => (string) \Str::uuid()]);
    }

    public function test_reactions_survive_notification_and_feed_broadcast_failures(): void
    {
        $author = $this->user('author');
        $reader = $this->user('reader');
        $post = Post::create(['guest_id' => $author->id, 'content' => 'A post']);
        Sanctum::actingAs($reader);
        $attempts = 0;
        Event::listen(NotificationCreated::class, function () {
            throw new \RuntimeException('Notification channel unavailable');
        });
        Event::listen(ReactionChanged::class, function () use (&$attempts) {
            $attempts++;
            throw new \RuntimeException('Feed channel unavailable');
        });
        foreach (['Like', 'Love', null] as $reaction) {
            $this->postJson("/api/posts/$post->id/like", ['reaction' => $reaction])
                ->assertOk()->assertJsonPath('data.reaction', $reaction)
                ->assertJsonPath('data.likes_count', $reaction ? 1 : 0);
            $this->getJson("/api/posts/$post->id")->assertOk()->assertJsonPath('data.reaction', $reaction);
        }
        $this->assertSame(3, $attempts);
    }

    public function test_feed_privacy_reactions_and_inbox()
    {
        Event::fake([PostCreated::class, PostUpdated::class, PostDeleted::class, ReactionChanged::class, NotificationCreated::class]);
        $a = $this->user('alice');
        $b = $this->user('bob');
        Sanctum::actingAs($a);
        $id = $this->postJson('/api/posts', ['content' => 'Hello @bob', 'anonymous' => true])->assertSuccessful()->assertJsonPath('data.guest', null)->json('data.id');
        $this->putJson("/api/posts/$id", ['content' => 'Updated text'])->assertOk();
        $this->getJson('/api/posts?stream=1')->assertOk()->assertJsonStructure(['meta' => ['next_cursor']]);
        Sanctum::actingAs($b);
        $this->getJson("/api/guests/$a->id/posts")->assertJsonCount(0, 'data');
        $this->getJson('/api/notifications')->assertJsonPath('data.0.data.name', 'Someone');
        $this->putJson("/api/posts/$id", ['content' => 'Wrong owner'])->assertForbidden();
        foreach (['Love', 'Wow', null] as $type) {
            $this->postJson("/api/posts/$id/like", ['reaction' => $type])->assertOk()->assertJsonPath('data.likes_count', $type ? 1 : 0);
        }
        $this->postJson("/api/posts/$id/like", ['reaction' => 'bad'])->assertUnprocessable();
        $this->postJson("/api/posts/$id/report")->assertNoContent();
        $key = $a->notifications()->firstOrFail()->id;
        $this->postJson("/api/notifications/$key/read")->assertNotFound();
        Sanctum::actingAs($a);
        $this->getJson('/api/notifications/unread-count')->assertJsonPath('count', 2);
        $this->postJson("/api/notifications/$key/read")->assertJsonPath('count', 1);
        $this->postJson('/api/notifications/read-all')->assertJsonPath('count', 0);
        $this->deleteJson("/api/posts/$id")->assertOk();
        foreach ([PostCreated::class, PostUpdated::class, PostDeleted::class, ReactionChanged::class, NotificationCreated::class] as $class) {
            Event::assertDispatched($class);
        }
    }

    public function test_authenticated_call_signals_and_push_configuration(): void
    {
        Event::fake([\App\Events\CallSignal::class]);
        $a = $this->user('caller');
        $b = $this->user('callee');
        $url = "/api/calls/$b->id";
        $payload = ['id' => (string) \Str::uuid(), 'type' => 'voice', 'kind' => 'offer', 'sdp' => 'v=0', 'from' => 1000];
        $this->postJson($url, $payload)->assertUnauthorized();
        Sanctum::actingAs($a);
        $this->postJson("/api/calls/$a->id", $payload)->assertUnprocessable();
        $this->postJson($url, ['kind' => 'bad'] + $payload)->assertUnprocessable();
        $this->postJson($url, $payload)->assertNoContent();
        Event::assertDispatched(\App\Events\CallSignal::class, fn ($e) => $e->broadcastWith()['from'] === $a->id && $e->broadcastOn()[0]->name === "private-user.$b->id");
        config(['services.vapid.publicKey' => 'public', 'services.vapid.privateKey' => 'private']);
        $this->getJson('/api/push/key')->assertExactJson(['key' => 'public']);
    }

    public function test_voice_notes_and_incremental_message_delivery(): void
    {
        Event::fake([DirectMessageSent::class, ChatMessageSent::class, NotificationCreated::class]);
        \Storage::fake('public');
        config(['filesystems.media' => 'public']);
        $a = $this->user('speaker');
        $b = $this->user('listener');
        Sanctum::actingAs($a);
        $voice = fn () => ['media' => UploadedFile::fake()->create('note.webm', 10, 'audio/webm'), 'media_type' => 'voice'];
        $this->postJson('/api/messages', $voice())->assertSuccessful()->assertJsonPath('data.media_type', 'voice');
        $this->getJson('/api/messages?after_id=0')->assertOk()->assertJsonCount(1, 'data');
        $id = $this->postJson('/api/direct-messages', ['receiver_id' => $b->id] + $voice())->assertSuccessful()->assertJsonPath('data.media_type', 'voice')->json('data.id');
        Sanctum::actingAs($b);
        $this->getJson('/api/notifications/unread-count?sync=1')->assertJsonPath('latest_dm', $id);
        $this->getJson("/api/direct-messages/$a->id?after_id=0")->assertJsonPath('data.0.id', $id);
        $this->getJson("/api/direct-messages/$a->id?after_id=$id")->assertJsonCount(0, 'data');
        Event::assertDispatched(DirectMessageSent::class);
        Event::assertDispatched(ChatMessageSent::class);
        Event::assertDispatched(NotificationCreated::class);
    }

    public function test_cloudinary_voice_and_video_use_playable_urls(): void
    {
        config(['filesystems.media' => 'cloudinary', 'filesystems.disks.cloudinary.cloud' => 'sample', 'cloudinary.cloud_url' => 'cloudinary://key:secret@sample']);
        $this->assertSame('https://res.cloudinary.com/sample/video/upload/vibechat/chat/clip.mp3', \App\Support\ChatMedia::url('vibechat/chat/clip.webm', 'voice'));
        $this->assertSame('https://res.cloudinary.com/sample/video/upload/vibechat/chat/clip.mp4', \App\Support\ChatMedia::url('vibechat/chat/clip.mp4', 'video'));
    }

    public function test_threads()
    {
        Event::fake([CommentCreated::class, CommentDeleted::class, NotificationCreated::class]);
        $a = $this->user('alice');
        $b = $this->user('bob');
        $p = Post::create(['guest_id' => $a->id, 'content' => 'hello']);
        Sanctum::actingAs($b);
        $data = ['post_id' => $p->id, 'content' => 'First'];
        $id = $this->postJson('/api/comments', $data)->assertSuccessful()->json('data.id');
        $this->putJson("/api/comments/$id", ['content' => 'Edited'])->assertOk();
        Sanctum::actingAs($a);
        $this->putJson("/api/comments/$id", ['content' => 'Denied'])->assertForbidden();
        $this->postJson("/api/comments/$id/like")->assertJsonPath('data.liked', true);
        $reply = $this->postJson('/api/comments', $data + ['parent_id' => $id])->assertSuccessful()->json('data.id');
        $this->postJson('/api/comments', $data + ['parent_id' => $reply])->assertUnprocessable();
        $this->getJson("/api/comments/$p->id")->assertJsonCount(1, 'data.0.replies');
        $this->deleteJson("/api/comments/$reply")->assertOk();
        Event::assertDispatched(CommentCreated::class);
        Event::assertDispatched(CommentDeleted::class);
    }

    public function test_settings_and_push_scope()
    {
        $this->getJson('/api/notifications')->assertUnauthorized();
        $a = $this->user('alice');
        $b = $this->user('bob');
        Sanctum::actingAs($a);
        $this->putJson('/api/notifications/settings', ['mute_all' => true])->assertOk();
        $this->getJson('/api/notifications/settings')->assertJsonPath('mute_all', true);
        Activity::send($b, $a, 'messages', 'sent a message', '/chat');
        $this->assertDatabaseCount('notifications', 0);
        $data = ['endpoint' => 'https://fcm.googleapis.com/fcm/send/example', 'keys' => ['p256dh' => 'B'.str_repeat('a', 86), 'auth' => str_repeat('b', 22)]];
        $this->postJson('/api/push/subscribe', ['endpoint' => 'https://localhost/test'] + $data)->assertUnprocessable();
        $this->postJson('/api/push/subscribe', $data)->assertNoContent();
        $this->patchJson('/api/push/visibility', $data + ['visible' => true])->assertNoContent();
        Sanctum::actingAs($b);
        $this->deleteJson('/api/push/unsubscribe', $data)->assertNoContent();
        $this->assertDatabaseCount('push_subscriptions', 1);
        Sanctum::actingAs($a);
        $this->deleteJson('/api/push/unsubscribe', $data)->assertNoContent();
        $this->assertDatabaseCount('push_subscriptions', 0);
    }

    public function test_direct_message_actions()
    {
        Event::fake([DirectChanged::class, DirectMessageSent::class, NotificationCreated::class]);
        $a = $this->user('alice');
        $b = $this->user('bob');
        Sanctum::actingAs($a);
        $id = $this->postJson('/api/direct-messages', ['receiver_id' => $b->id, 'content' => 'Hello'])->assertSuccessful()->json('data.id');
        $url = "/api/direct-messages/$id/action";
        Sanctum::actingAs($b);
        $this->putJson($url, ['content' => 'Denied'])->assertForbidden();
        $this->deleteJson($url)->assertForbidden();
        $this->postJson($url)->assertNoContent();
        Sanctum::actingAs($a);
        $this->putJson($url, ['content' => 'Updated'])->assertNoContent();
        $this->deleteJson($url)->assertNoContent();
        $this->assertSoftDeleted('direct_messages', ['id' => $id]);
        Event::assertDispatched(DirectChanged::class);
    }

    public function test_gallery_and_cursor()
    {
        $guest = $this->user('alice');
        Sanctum::actingAs($guest);
        config(['filesystems.media' => 'public']);
        \Storage::fake('public');
        $file = fn () => UploadedFile::fake()->createWithContent('pic.png', base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRZkAAAAASUVORK5CYII='));
        $this->post('/api/posts', ['media' => $file(), 'gallery' => [$file()], 'anonymous' => '1'], ['Accept' => 'application/json'])->assertSuccessful()->assertJsonCount(1, 'data.gallery')->assertJsonPath('data.guest', null);
        for ($i = 0; $i < 11; $i++) {
            Post::create(['guest_id' => $guest->id, 'content' => 'Test '.$i]);
        }
        $page = $this->getJson('/api/posts?stream=1')->assertOk()->assertJsonCount(10, 'data');
        $this->getJson('/api/posts?stream=1&cursor='.urlencode($page->json('meta.next_cursor')))->assertJsonCount(2, 'data');
        $this->getJson('/api/people?q=alice')->assertJsonPath('0.nickname', 'alice')->assertJsonMissingPath('0.guest_token');
        $this->putJson('/api/guest', ['nickname' => 'Alice', 'bio' => 'Designer'])->assertJsonPath('guest.bio', 'Designer');
    }

    public function test_push_visibility_and_expired_endpoints()
    {
        Event::fake([NotificationCreated::class]);
        $actor = $this->user('alice');
        $user = $this->user('bob');
        Sanctum::actingAs($user);
        config(['services.vapid.privateKey' => 'mock']);
        $endpoint = 'https://fcm.googleapis.com/fcm/send/example';
        $data = ['endpoint' => $endpoint, 'keys' => ['p256dh' => 'B'.str_repeat('a', 86), 'auth' => str_repeat('b', 22)], 'visible' => true];
        $transport = \Mockery::mock(WebPush::class);
        $this->app->instance(WebPush::class, $transport);
        $reports = [];
        foreach ([410, 404] as $code) {
            $reports[] = new MessageSentReport(new Request('POST', $endpoint), new Response($code), false);
        }
        $transport->shouldReceive('sendOneNotification')->twice()->withArgs(function ($sub, $payload) use ($endpoint) {
            $json = json_decode($payload, true);

            return $sub->getEndpoint() === $endpoint && $json['url'] === '/chat' && isset($json['title'],$json['body'],$json['tag'],$json['icon']);
        })->andReturn(...$reports);
        foreach ([410, 404] as $code) {
            $this->postJson('/api/push/subscribe', $data)->assertNoContent();
            Activity::send($actor, $user, 'messages', 'sent you a message', '/chat');
            $this->assertDatabaseCount('push_subscriptions', 1);
            $this->patchJson('/api/push/visibility', ['endpoint' => $endpoint, 'visible' => false])->assertNoContent();
            Activity::send($actor, $user, 'messages', 'sent you a message', '/chat');
            $this->assertDatabaseCount('push_subscriptions', 0);
        }
    }

    public function test_private_presence_and_group_membership()
    {
        $owner = $this->user('alice');
        $bob = $this->user('bob');
        $other = $this->user('charlie');
        $room = GroupChat::create(['creator_id' => $owner->id, 'type' => 'private', 'name' => 'Local']);
        $room->members()->attach([$owner->id, $bob->id]);
        Event::fake([NotificationCreated::class, ChatMessageSent::class]);
        Sanctum::actingAs($other);
        $this->postJson('/api/messages', ['group_chat_id' => $room->id, 'content' => 'Denied'])->assertForbidden();
        Sanctum::actingAs($owner);
        $this->postJson('/api/messages', ['group_chat_id' => $room->id, 'content' => 'Hello group'])->assertSuccessful();
        $this->assertSame(1, $bob->notifications()->count());
        $this->assertSame(0, $other->notifications()->count());
        $this->assertSame(0, $owner->notifications()->count());
        config(['broadcasting.default' => 'pusher', 'broadcasting.connections.pusher.key' => 'test-key', 'broadcasting.connections.pusher.secret' => 'test-secret', 'broadcasting.connections.pusher.app_id' => '123']);
        $app = $this->app;
        $app->forgetInstance(Broadcaster::class);
        // The original callbacks were registered on the test suite's null broadcaster.
        require base_path('routes/channels.php');
        $auth = fn ($channel) => $this->postJson('/api/broadcasting/auth', ['channel_name' => $channel, 'socket_id' => '123.123']);
        $auth('private-user.'.$owner->id)->assertOk()->assertJsonStructure(['auth']);
        $auth('private-user.'.$bob->id)->assertForbidden();
        $auth('presence-online')->assertOk()->assertJsonStructure(['auth', 'channel_data']);
    }
}
