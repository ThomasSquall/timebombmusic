<?php

declare(strict_types=1);

namespace Tests\Feature\Chat;

use App\Models\Thread;
use Illuminate\Broadcasting\BroadcastManager;

class ChatChannelAuthorizationTest extends ChatTestCase
{
    public function test_participation_check_logic(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $bob = $this->makeUser('bob@example.com');
        $mallory = $this->makeUser('mallory@example.com');
        $thread = $this->makeThread([$alice, $bob]);

        $this->assertTrue(Thread::userParticipates($thread->id, $alice->id));
        $this->assertTrue(Thread::userParticipates((string) $thread->id, $bob->id));
        $this->assertFalse(Thread::userParticipates($thread->id, $mallory->id));
        $this->assertFalse(Thread::userParticipates(999999, $alice->id));
        $this->assertFalse(Thread::userParticipates('abc', $alice->id));
        $this->assertFalse(Thread::userParticipates('1 OR 1=1', $alice->id));
        $this->assertFalse(Thread::userParticipates(null, $alice->id));
    }

    public function test_broadcasting_auth_endpoint_allows_only_participants(): void
    {
        $this->usePusherBroadcaster();

        $alice = $this->makeUser('alice@example.com');
        $bob = $this->makeUser('bob@example.com');
        $mallory = $this->makeUser('mallory@example.com');
        $thread = $this->makeThread([$alice, $bob]);
        $request = ['socket_id' => '1234.5678', 'channel_name' => 'private-thread.' . $thread->id];

        $this->actingAsJwt($alice)->postJson('/broadcasting/auth', $request)
            ->assertOk()
            ->assertJsonStructure(['auth']);

        $this->actingAsJwt($mallory)->postJson('/broadcasting/auth', $request)->assertStatus(403);

        // Unknown thread: denied, not a 500 (no findOrFail).
        $this->actingAsJwt($alice)
            ->postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-thread.999999'])
            ->assertStatus(403);
    }

    public function test_broadcasting_auth_requires_a_token(): void
    {
        $this->usePusherBroadcaster();
        $thread = $this->makeThread([$this->makeUser('alice@example.com'), $this->makeUser('bob@example.com')]);

        $this->postJson('/broadcasting/auth', ['socket_id' => '1234.5678', 'channel_name' => 'private-thread.' . $thread->id])
            ->assertStatus(401);
    }

    /**
     * Swap the default broadcaster for Pusher (dummy credentials, nothing is sent)
     * and re-register the channels on it.
     */
    private function usePusherBroadcaster(): void
    {
        config([
            'broadcasting.default' => 'pusher',
            'broadcasting.connections.pusher.key' => 'test-key',
            'broadcasting.connections.pusher.secret' => 'test-secret',
            'broadcasting.connections.pusher.app_id' => 'test-app',
            'broadcasting.connections.pusher.options' => ['cluster' => 'mt1', 'host' => '127.0.0.1', 'port' => 6001, 'scheme' => 'http'],
        ]);
        $this->app->make(BroadcastManager::class)->forgetDrivers();

        require base_path('routes/channels.php');
    }
}
