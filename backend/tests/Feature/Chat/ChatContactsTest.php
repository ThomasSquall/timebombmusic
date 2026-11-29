<?php

declare(strict_types=1);

namespace Tests\Feature\Chat;

class ChatContactsTest extends ChatTestCase
{
    public function test_contacts_expose_only_safe_fields_and_exclude_current_user(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $bob = $this->makeUser('bob@example.com');

        $response = $this->actingAsJwt($alice)->getJson('/api/contacts')->assertOk();

        $this->assertSame([$bob->id], array_column($response->json(), 'id'));
        $this->assertSame(['id', 'name', 'email', 'avatar'], array_keys($response->json()[0]));
        $this->assertStringNotContainsString('password', $response->getContent());
        $this->assertStringNotContainsString('remember_token', $response->getContent());
        $this->assertStringNotContainsString('auth0', $response->getContent());
    }

    public function test_search_excludes_current_user_even_when_name_matches(): void
    {
        $alice = $this->makeUser('alice@example.com', 'Sam Alice');
        $bob = $this->makeUser('bob@example.com', 'Sam Bob');

        $response = $this->actingAsJwt($alice)->getJson('/api/contacts/Sam')->assertOk();

        $this->assertSame([$bob->id], array_column($response->json(), 'id'));
        $this->assertSame(['id', 'name', 'email', 'avatar'], array_keys($response->json()[0]));
        $this->assertStringNotContainsString('password', $response->getContent());
    }

    public function test_search_matches_email_or_name(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $byEmail = $this->makeUser('dj.zed@example.com', 'Someone');
        $byName = $this->makeUser('other@example.com', 'Zed Producer');
        $this->makeUser('nomatch@example.com', 'Nobody');

        $response = $this->actingAsJwt($alice)->getJson('/api/contacts/zed')->assertOk();

        $this->assertEqualsCanonicalizing([$byEmail->id, $byName->id], array_column($response->json(), 'id'));
    }

    public function test_search_escapes_like_wildcards(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $this->makeUser('bob@example.com', 'Bob');
        $underscore = $this->makeUser('a_b@example.com', 'Under Score');

        // "%" and "_" are literal characters, not wildcards.
        $this->actingAsJwt($alice)->getJson('/api/contacts/' . rawurlencode('%'))
            ->assertOk()->assertExactJson([]);

        $response = $this->actingAsJwt($alice)->getJson('/api/contacts/' . rawurlencode('_'))->assertOk();
        $this->assertSame([$underscore->id], array_column($response->json(), 'id'));
    }
}
