<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Todo;
use Illuminate\Support\Carbon;

class TodoApiTest extends AuthTestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    public function test_get_todo_is_restricted_to_owner_and_admin(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $mallory = $this->makeUser('mallory@example.com');
        $admin = $this->makeUser('admin@example.com', true);
        $todo = $this->makeTodo($alice);

        $this->actingAsJwt($mallory)->getJson("/api/todo/{$todo->id}")
            ->assertForbidden()
            ->assertJson(['error' => true, 'code' => 101])
            ->assertJsonStructure(['message']);

        $this->actingAsJwt($alice)->getJson("/api/todo/{$todo->id}")->assertOk()->assertJson(['id' => $todo->id]);
        $this->actingAsJwt($admin)->getJson("/api/todo/{$todo->id}")->assertOk()->assertJson(['id' => $todo->id]);
    }

    public function test_missing_todo_is_404_json(): void
    {
        $alice = $this->makeUser('alice@example.com');

        $this->actingAsJwt($alice)->getJson('/api/todo/999')
            ->assertNotFound()
            ->assertJson(['error' => true, 'code' => 101])
            ->assertJsonStructure(['message']);
    }

    public function test_update_without_completed_keeps_completed(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $todo = $this->makeTodo($alice, ['completed' => true, 'notes' => 'keep me']);

        // Calendar drag & drop: only the due date is sent.
        $this->actingAsJwt($alice)->putJson("/api/todo/{$todo->id}", ['due_date' => '2024-12-01'])
            ->assertOk()
            ->assertExactJson(['error' => false, 'code' => 100]);

        $todo->refresh();
        $this->assertTrue((bool) $todo->completed);
        $this->assertSame('2024-12-01', $todo->due_date);
        $this->assertSame('keep me', $todo->notes);
        $this->assertSame('Practice scales', $todo->name);
    }

    public function test_update_changes_only_present_fields_and_can_clear_notes(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $todo = $this->makeTodo($alice, ['completed' => true, 'due_date' => '2024-11-15']);

        $this->actingAsJwt($alice)->putJson("/api/todo/{$todo->id}", ['notes' => '', 'completed' => false])->assertOk();

        $todo->refresh();
        $this->assertSame('', $todo->notes);
        $this->assertFalse((bool) $todo->completed);
        $this->assertSame('2024-11-15', $todo->due_date);

        $this->actingAsJwt($alice)->putJson("/api/todo/{$todo->id}", ['notes' => null, 'name' => 'Renamed'])->assertOk();
        $todo->refresh();
        $this->assertSame('', $todo->notes);
        $this->assertSame('Renamed', $todo->name);
    }

    public function test_update_by_non_owner_is_forbidden(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $mallory = $this->makeUser('mallory@example.com');
        $todo = $this->makeTodo($alice, ['completed' => false]);

        $this->actingAsJwt($mallory)->putJson("/api/todo/{$todo->id}", ['completed' => true])
            ->assertForbidden()
            ->assertJson(['error' => true, 'code' => 101]);

        $this->assertFalse((bool) $todo->fresh()->completed);
    }

    /**
     * @dataProvider dueDateFormats
     */
    public function test_update_accepts_all_supported_date_formats(mixed $input, string $expected): void
    {
        $alice = $this->makeUser('alice@example.com');
        $todo = $this->makeTodo($alice);

        $this->actingAsJwt($alice)->putJson("/api/todo/{$todo->id}", ['due_date' => $input])->assertOk();

        $this->assertSame($expected, $todo->fresh()->due_date);
    }

    /**
     * @return array<string, array{0: mixed, 1: string}>
     */
    public static function dueDateFormats(): array
    {
        return [
            'Y-m-d' => ['2024-11-20', '2024-11-20'],
            'd/m/Y' => ['20/11/2024', '2024-11-20'],
            'ISO UTC late evening is next day in Rome' => ['2024-11-19T23:30:00.000Z', '2024-11-20'],
            'ISO with offset' => ['2024-11-20T10:00:00+01:00', '2024-11-20'],
            'ms timestamp (midnight Rome)' => [1732057200000, '2024-11-20'],
            'ms timestamp as string' => ['1732057200000', '2024-11-20'],
        ];
    }

    /**
     * @dataProvider invalidDueDates
     */
    public function test_update_rejects_invalid_dates_with_422(mixed $input): void
    {
        $alice = $this->makeUser('alice@example.com');
        $todo = $this->makeTodo($alice, ['due_date' => '2024-11-15']);

        $this->actingAsJwt($alice)->putJson("/api/todo/{$todo->id}", ['due_date' => $input])
            ->assertStatus(422)
            ->assertJson(['error' => true, 'code' => 101])
            ->assertJsonStructure(['message', 'errors' => ['due_date']]);

        $this->assertSame('2024-11-15', $todo->fresh()->due_date);
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function invalidDueDates(): array
    {
        return [
            'garbage' => ['not a date'],
            'impossible day' => ['2024-02-31'],
            'impossible d/m/Y' => ['31/02/2024'],
            'empty' => [''],
        ];
    }

    public function test_update_rejects_non_boolean_completed(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $todo = $this->makeTodo($alice);

        $this->actingAsJwt($alice)->putJson("/api/todo/{$todo->id}", ['completed' => 'maybe'])->assertStatus(422);
    }

    public function test_create_todo_validates_and_normalizes_the_date(): void
    {
        $admin = $this->makeUser('admin@example.com', true);
        $alice = $this->makeUser('alice@example.com');

        $id = $this->actingAsJwt($admin)->postJson('/api/todo', [
            'user_id' => $alice->id,
            'name' => 'Record demo',
            'due_date' => '2024-11-20',
        ])->assertOk()->assertJson(['error' => false, 'code' => 100])->json('id');

        $todo = Todo::find($id);
        $this->assertSame('2024-11-20', $todo->due_date);
        $this->assertSame('', $todo->notes);
        $this->assertFalse((bool) $todo->completed);

        // Legacy ms timestamp: no more hardcoded +7200.
        $id = $this->actingAsJwt($admin)->postJson('/api/todo', [
            'user_id' => $alice->id,
            'name' => 'Legacy',
            'notes' => 'n',
            'due_date' => 1732057200000,
        ])->assertOk()->json('id');
        $this->assertSame('2024-11-20', Todo::find($id)->due_date);

        $this->actingAsJwt($admin)->postJson('/api/todo', ['user_id' => 999, 'due_date' => 'nope'])
            ->assertStatus(422)
            ->assertJson(['error' => true, 'code' => 101])
            ->assertJsonStructure(['message', 'errors' => ['user_id', 'name', 'due_date']]);
    }

    public function test_create_todo_requires_admin(): void
    {
        $alice = $this->makeUser('alice@example.com');

        $this->actingAsJwt($alice)->postJson('/api/todo', [
            'user_id' => $alice->id,
            'name' => 'Sneaky',
            'due_date' => '2024-11-20',
        ])->assertForbidden()->assertJson(['error' => true, 'code' => 101]);
    }

    public function test_complete_todo_needs_only_completed_and_allows_owner_and_admin(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $admin = $this->makeUser('admin@example.com', true);
        $mallory = $this->makeUser('mallory@example.com');
        $todo = $this->makeTodo($alice, ['completed' => false]);

        $this->actingAsJwt($alice)->patchJson("/api/todo/complete/{$todo->id}", ['completed' => true])
            ->assertOk()
            ->assertExactJson(['error' => false, 'code' => 100]);
        $this->assertTrue((bool) $todo->fresh()->completed);

        $this->actingAsJwt($admin)->patchJson("/api/todo/complete/{$todo->id}", ['completed' => false])->assertOk();
        $this->assertFalse((bool) $todo->fresh()->completed);

        $this->actingAsJwt($mallory)->patchJson("/api/todo/complete/{$todo->id}", ['completed' => true])->assertForbidden();
        $this->actingAsJwt($alice)->patchJson("/api/todo/complete/{$todo->id}", [])->assertStatus(422);
    }

    public function test_delete_todo_by_non_owner_is_forbidden(): void
    {
        $alice = $this->makeUser('alice@example.com');
        $mallory = $this->makeUser('mallory@example.com');
        $todo = $this->makeTodo($alice);

        $this->actingAsJwt($mallory)->deleteJson("/api/todo/{$todo->id}")->assertForbidden();
        $this->assertNotNull($todo->fresh());
    }

    public function test_today_and_tomorrow_use_the_rome_calendar_day(): void
    {
        // 23:30 UTC on Nov 15 is already 00:30 on Nov 16 in Rome.
        Carbon::setTestNow(Carbon::parse('2024-11-15 23:30:00', 'UTC'));

        $alice = $this->makeUser('alice@example.com');
        $this->makeTodo($alice, ['name' => 'utc-today', 'due_date' => '2024-11-15']);
        $this->makeTodo($alice, ['name' => 'rome-today', 'due_date' => '2024-11-16']);
        $this->makeTodo($alice, ['name' => 'rome-tomorrow', 'due_date' => '2024-11-17']);

        $today = $this->actingAsJwt($alice)->getJson('/api/todo/today')->assertOk()->json();
        $this->assertSame(['rome-today'], array_column($today, 'name'));

        $tomorrow = $this->actingAsJwt($alice)->getJson('/api/todo/tomorrow')->assertOk()->json();
        $this->assertSame(['rome-tomorrow'], array_column($tomorrow, 'name'));
    }

    public function test_dashboard_counts_completed_past_days_only(): void
    {
        Carbon::setTestNow(Carbon::parse('2024-11-15 23:30:00', 'UTC')); // Rome: Nov 16

        $alice = $this->makeUser('alice@example.com');
        // Nov 10: all done -> completed day
        $this->makeTodo($alice, ['due_date' => '2024-11-10', 'completed' => true]);
        $this->makeTodo($alice, ['due_date' => '2024-11-10', 'completed' => true]);
        // Nov 11: one of two done -> not completed (>= 50%)
        $this->makeTodo($alice, ['due_date' => '2024-11-11', 'completed' => true]);
        $this->makeTodo($alice, ['due_date' => '2024-11-11', 'completed' => false]);
        // Nov 12: nothing done (< 50%)
        $this->makeTodo($alice, ['due_date' => '2024-11-12', 'completed' => false]);
        // Nov 16 (today in Rome): done -> counts
        $this->makeTodo($alice, ['due_date' => '2024-11-16', 'completed' => true]);
        // Future: ignored even if completed
        $this->makeTodo($alice, ['due_date' => '2024-11-20', 'completed' => true]);

        $this->actingAsJwt($alice)->getJson('/api/dashboard/days/count')->assertOk()->assertExactJson([2]);
        $this->actingAsJwt($alice)->getJson('/api/dashboard/percentages')
            ->assertOk()
            ->assertExactJson(['100' => 2, 'above_50' => 1, 'below_50' => 1]);
    }
}
