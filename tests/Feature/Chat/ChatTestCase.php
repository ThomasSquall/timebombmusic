<?php

declare(strict_types=1);

namespace Tests\Feature\Chat;

use App\Models\Message;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;
use Tymon\JWTAuth\Facades\JWTAuth;

/**
 * Base class for chat tests: an in-memory SQLite DB with only the tables the chat needs
 * (the full migration set needs doctrine/dbal for ->change() on SQLite), plus JWT helpers.
 */
abstract class ChatTestCase extends TestCase
{
    private const MIGRATIONS = [
        '2014_10_12_000000_create_users_table.php',
        '2023_05_08_094401_create_threads_table.php',
        '2023_05_08_094909_create_messages_table.php',
        '2023_05_17_190413_alter_users_table.php',
        '2023_05_20_125838_create_thread_user_table.php',
        '2023_07_10_103413_add_is_admin_column_to_users_table.php',
        '2023_07_10_140450_alter_users_table.php',
        '2023_09_13_083601_add_password_columns_to_users_table.php',
        '2026_11_29_000100_add_chat_indexes.php',
    ];

    /** Run when present (added by parallel work on the users table). */
    private const OPTIONAL_MIGRATIONS = [
        '2026_11_29_000000_add_token_version_to_users_table.php',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'sqlite',
            'database.connections.sqlite.database' => ':memory:',
            'broadcasting.default' => 'null',
        ]);
        $this->app['db']->purge();

        if (empty(config('jwt.secret'))) {
            config(['jwt.secret' => str_repeat('chat-test-secret', 4)]);
        }

        $optional = array_filter(
            self::OPTIONAL_MIGRATIONS,
            fn ($f) => file_exists(database_path('migrations/' . $f))
        );

        $this->artisan('migrate', [
            '--path' => array_map(fn ($f) => 'database/migrations/' . $f, [...self::MIGRATIONS, ...$optional]),
            '--force' => true,
        ])->assertSuccessful();
    }

    protected function makeUser(string $email, string $name = ''): User
    {
        $user = new User();
        $user->email = $email;
        $user->name = $name !== '' ? $name : ucfirst(strstr($email, '@', true));
        $user->password = Hash::make('secret-password');
        $user->auth0_id = uniqid('auth0|', true);
        $user->save();

        return $user;
    }

    protected function makeThread(array $participants, string $type = Thread::TYPE_ONE_TO_ONE): Thread
    {
        $thread = new Thread();
        $thread->type = $type;
        $thread->save();
        $thread->participants()->attach(array_map(fn (User $u) => $u->id, $participants));

        return $thread;
    }

    protected function makeMessage(Thread $thread, User $author, string $body, ?string $createdAt = null): Message
    {
        $message = new Message();
        $message->thread_id = $thread->id;
        $message->author_id = $author->id;
        $message->body = $body;
        $message->content_type = 'text';
        if ($createdAt) {
            $message->created_at = $createdAt;
            $message->updated_at = $createdAt;
        }
        $message->save();

        return $message;
    }

    /**
     * Authenticate the next request(s) with a real JWT for $user (no cached guard user).
     */
    protected function actingAsJwt(User $user): static
    {
        $token = JWTAuth::fromUser($user);

        // Make sure nothing from a previous request (guard user, parsed token) leaks into the next one.
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        $this->app['tymon.jwt.auth']->unsetToken();

        return $this->withHeader('Authorization', 'Bearer ' . $token)
            ->withHeader('Accept', 'application/json');
    }
}
