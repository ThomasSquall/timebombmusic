<?php

declare(strict_types=1);

namespace Tests\Feature\Chat;

use App\Events\NewMessage;
use App\Models\Message;
use App\Models\Thread;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Support\Facades\Event;

class ChatThreadSecurityTest extends ChatTestCase
{
    public function test_requests_without_token_are_rejected(): void
    {
        $this->getJson('/api/thread/all')->assertStatus(401);
        $this->postJson('/api/message/1', ['body' => 'hi'])->assertStatus(401);
    }

    public function test_non_participant_cannot_send_a_message(): void
    {
        Event::fake([NewMessage::class]);
        $alice = $this->makeUser('alice@example.com');
        $bob = $this->makeUser('bob@example.com');
        $mallory = $this->makeUser('mallory@example.com');
        $thread = $this->makeThread([$alice, $bob]);

        $this->actingAsJwt($mallory)
            ->postJson('/api/message/' . $thread->id, ['body' => 'injected'])
            ->assertStatus(403)
            ->assertJsonStructure(['message']);

        // Authorization runs before validation: an invalid body still gets 403, not 422.
        $this->actingAsJwt($mallory)
            ->postJson('/api/message/' . $thread->id, [])
            ->assertStatus(403);

        // Unknown thread: 403 as well.
        $this->actingAsJwt($mallory)
            ->postJson('/api/message/999999', ['body' => 'x'])
            ->assertStatus(403);

        $this->assertSame(0, Message::count());
        Event::assertNotDispatched(NewMessage::class);
    }

    public function test_participant_can_send_and_event_is_private_with_full_payload(): void
    {
        Event::fake([NewMessage::class]);
        $alice = $this->makeUser('alice@example.com');
        $bob = $this->makeUser('bob@example.com');
        $thread = $this->makeThread([$alice, $bob]);

        $this->actingAsJwt($alice)
            ->postJson('/api/message/' . $thread->id, ['body' => '  hello bob  '])
            ->assertOk()
            ->assertJsonPath('result', 'success')
            ->assertJsonPath('message.body', 'hello bob')
            ->assertJsonPath('message.author_id', $alice->id)
            ->assertJsonPath('message.thread_id', $thread->id);

        $message = Message::sole();
        $this->assertSame($alice->id, $message->author_id);
        $this->assertSame('hello bob', $message->body);

        Event::assertDispatched(NewMessage::class, function (NewMessage $event) use ($thread, $alice) {
            $channels = $event->broadcastOn();
            $payload = $event->broadcastWith();

            return count($channels) === 1
                && $channels[0] instanceof PrivateChannel
                && $channels[0]->name === 'private-thread.' . $thread->id
                && array_keys($payload) === ['message']
                && $payload['message']['author_id'] === $alice->id
                && $payload['message']['thread_id'] === $thread->id
                && $payload['message']['body'] === 'hello bob'
                && is_int($payload['message']['id'])
                && is_string($payload['message']['created_at'])
                && $payload['message']['content_type'] === 'text';
        });
    }

    public function test_message_body_is_validated(): void
    {
        Event::fake([NewMessage::class]);
        $alice = $this->makeUser('alice@example.com');
        $bob = $this->makeUser('bob@example.com');
        $thread = $this->makeThread([$alice, $bob]);

        foreach ([[], ['body' => ''], ['body' => '   '], ['body' => ['x']], ['body' => str_repeat('a', Message::MAX_BODY_LENGTH + 1)]] as $payload) {
            $this->actingAsJwt($alice)
                ->postJson('/api/message/' . $thread->id, $payload)
                ->assertStatus(422)
                ->assertJsonStructure(['message', 'errors' => ['body']]);
        }

        $this->assertSame(0, Message::count());
    }

    public function test_get_thread_returns_404_for_missing_and_non_participants(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $bob = $this->makeUser('bob@example.com');
        $mallory = $this->makeUser('mallory@example.com');
        $thread = $this->makeThread([$alice, $bob]);
        $this->makeMessage($thread, $alice, 'secret');

        $this->actingAsJwt($mallory)->getJson('/api/thread/' . $thread->id)
            ->assertStatus(404)
            ->assertJsonStructure(['message'])
            ->assertJsonMissing(['body' => 'secret']);

        $this->actingAsJwt($alice)->getJson('/api/thread/999999')->assertStatus(404);
        $this->actingAsJwt($alice)->getJson('/api/thread/abc')->assertStatus(404);
    }

    public function test_get_thread_returns_ordered_messages_and_safe_participants(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $bob = $this->makeUser('bob@example.com');
        $thread = $this->makeThread([$alice, $bob]);
        $this->makeMessage($thread, $bob, 'second', '2026-01-02 10:00:00');
        $this->makeMessage($thread, $alice, 'first', '2026-01-01 10:00:00');
        $this->makeMessage($thread, $alice, 'third', '2026-01-03 10:00:00');

        $response = $this->actingAsJwt($bob)->getJson('/api/thread/' . $thread->id)
            ->assertOk()
            ->assertJsonPath('id', $thread->id)
            ->assertJsonPath('type', 'ONE_TO_ONE');

        $this->assertSame(['first', 'second', 'third'], array_column($response->json('messages'), 'body'));

        foreach ($response->json('participants') as $participant) {
            $this->assertSame(['id', 'name', 'email', 'avatar'], array_keys($participant));
        }
        $this->assertStringNotContainsString('password', $response->getContent());
        $this->assertStringNotContainsString('auth0', $response->getContent());
    }

    public function test_get_threads_lists_only_own_threads_with_last_message_by_activity(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $bob = $this->makeUser('bob@example.com');
        $carol = $this->makeUser('carol@example.com');
        $withBob = $this->makeThread([$alice, $bob]);
        $withCarol = $this->makeThread([$alice, $carol]);
        $notMine = $this->makeThread([$bob, $carol]);

        $this->makeMessage($withBob, $bob, 'bob old', '2026-01-01 10:00:00');
        $this->makeMessage($withBob, $alice, 'bob latest', '2026-01-05 10:00:00');
        $this->makeMessage($withCarol, $carol, 'carol latest', '2026-01-03 10:00:00');
        $this->makeMessage($notMine, $bob, 'private', '2026-01-09 10:00:00');

        $response = $this->actingAsJwt($alice)->getJson('/api/thread/all')->assertOk();
        $threads = $response->json();

        $this->assertSame([$withBob->id, $withCarol->id], array_column($threads, 'id'));
        $this->assertSame(['bob latest'], array_column($threads[0]['messages'], 'body'));
        $this->assertSame(['carol latest'], array_column($threads[1]['messages'], 'body'));
        $this->assertStringNotContainsString('private', $response->getContent());
        $this->assertStringNotContainsString('password', $response->getContent());
    }

    public function test_get_thread_by_user_is_idempotent_and_validated(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $bob = $this->makeUser('bob@example.com');

        $first = $this->actingAsJwt($alice)->getJson('/api/thread/user/' . $bob->id)->assertOk();
        $second = $this->actingAsJwt($alice)->getJson('/api/thread/user/' . $bob->id)->assertOk();
        $fromBob = $this->actingAsJwt($bob)->getJson('/api/thread/user/' . $alice->id)->assertOk();

        $this->assertSame($first->json('id'), $second->json('id'));
        $this->assertSame($first->json('id'), $fromBob->json('id'));
        $this->assertSame(1, Thread::count());
        $this->assertSame(2, Thread::sole()->participants()->count());
        $this->assertEqualsCanonicalizing([$alice->id, $bob->id], array_column($first->json('participants'), 'id'));

        $this->actingAsJwt($alice)->getJson('/api/thread/user/' . $alice->id)
            ->assertStatus(422)->assertJsonStructure(['message']);
        $this->actingAsJwt($alice)->getJson('/api/thread/user/999999')
            ->assertStatus(404)->assertJsonStructure(['message']);
        $this->actingAsJwt($alice)->getJson('/api/thread/user/abc')->assertStatus(404);

        $this->assertSame(1, Thread::count());
    }

    public function test_create_thread(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $bob = $this->makeUser('bob@example.com');
        $carol = $this->makeUser('carol@example.com');

        $this->actingAsJwt($alice)->postJson('/api/thread', [])->assertStatus(422);
        $this->actingAsJwt($alice)->postJson('/api/thread', ['participants' => [999999]])->assertStatus(422);
        $this->actingAsJwt($alice)->postJson('/api/thread', ['participants' => [$alice->id]])->assertStatus(422);

        $group = $this->actingAsJwt($alice)
            ->postJson('/api/thread', ['participants' => [$bob->id, $carol->id]])
            ->assertStatus(201)
            ->assertJsonPath('type', 'GROUP');
        $this->assertEqualsCanonicalizing(
            [$alice->id, $bob->id, $carol->id],
            array_column($group->json('participants'), 'id')
        );

        // One other participant: reuses the ONE_TO_ONE thread getThreadByUser would return.
        $oneToOne = $this->actingAsJwt($alice)->postJson('/api/thread', ['participants' => [$bob->id]])
            ->assertStatus(201)->assertJsonPath('type', 'ONE_TO_ONE');
        $again = $this->actingAsJwt($alice)->getJson('/api/thread/user/' . $bob->id)->assertOk();
        $this->assertSame($oneToOne->json('id'), $again->json('id'));
    }
}
