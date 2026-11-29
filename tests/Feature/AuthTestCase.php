<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Todo;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Base class for the auth / user / todo API tests.
 *
 * Runs on an in-memory SQLite DB with only the migrations these endpoints
 * need: the full set contains a ->change() that requires doctrine/dbal on
 * SQLite. The todos "completed default 0" change is therefore skipped, so
 * tests always set "completed" explicitly.
 */
abstract class AuthTestCase extends TestCase
{
    private const MIGRATIONS = [
        '2014_10_12_000000_create_users_table.php',
        '2023_05_17_190413_alter_users_table.php',
        '2023_05_19_102331_create_todos_table.php',
        '2023_07_10_103413_add_is_admin_column_to_users_table.php',
        '2023_07_10_140450_alter_users_table.php',
        '2023_09_13_083601_add_password_columns_to_users_table.php',
        '2023_09_13_083605_create_password_resets_table.php',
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
            config(['jwt.secret' => str_repeat('auth-test-secret', 4)]);
        }

        $this->artisan('migrate', [
            '--path' => array_map(fn ($f) => 'database/migrations/' . $f, self::MIGRATIONS),
            '--force' => true,
        ])->assertSuccessful();
    }

    protected function makeUser(string $email, bool $admin = false, string $password = 'secret-password'): User
    {
        $user = new User();
        $user->email = $email;
        $user->name = ucfirst(strstr($email, '@', true));
        $user->password = Hash::make($password);
        $user->auth0_id = uniqid('auth0|', true);
        $user->is_admin = $admin;
        $user->save();

        return $user->fresh();
    }

    protected function makeTodo(User $owner, array $attributes = []): Todo
    {
        $todo = new Todo();
        $todo->user_id = $owner->id;
        $todo->name = $attributes['name'] ?? 'Practice scales';
        $todo->notes = $attributes['notes'] ?? 'Some notes';
        $todo->completed = $attributes['completed'] ?? false;
        $todo->due_date = $attributes['due_date'] ?? '2024-11-15';
        $todo->save();

        return $todo->fresh();
    }

    protected function tokenFor(User $user, array $claims = []): string
    {
        return $user->issueJwt($claims);
    }

    /**
     * Authenticate the next request with $token, dropping anything cached by
     * a previous request (guard user, parsed token): in production every
     * request starts from a fresh container.
     */
    protected function withJwt(string $token): static
    {
        $this->resetAuthState();

        return $this->withHeader('Authorization', 'Bearer ' . $token)
            ->withHeader('Accept', 'application/json');
    }

    protected function actingAsJwt(User $user): static
    {
        return $this->withJwt($this->tokenFor($user));
    }

    protected function resetAuthState(): void
    {
        $this->app['auth']->forgetGuards();
        $this->app['tymon.jwt']->unsetToken();
        $this->app['tymon.jwt.auth']->unsetToken();
        // The payload factory singleton accumulates claims of every token it decoded.
        $this->app['tymon.jwt.payload.factory']->emptyClaims();
    }
}
