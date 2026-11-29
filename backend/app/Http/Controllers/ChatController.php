<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Events\NewMessage;
use App\Http\Requests\PostMessageRequest;
use App\Http\Requests\PostThreadRequest;
use App\Models\Message;
use App\Models\Thread;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ChatController extends Controller
{
    /** Max number of messages returned by getThread (the most recent ones). */
    private const THREAD_MESSAGES_LIMIT = 200;

    /** Max number of results returned by searchContacts. */
    private const SEARCH_LIMIT = 50;

    /** Max length of a contacts search query. */
    private const SEARCH_MAX_LENGTH = 100;

    private const CONTACT_COLUMNS = ['id', 'name', 'email', 'avatar'];

    public function getThread(string $id): JsonResponse
    {
        $user = $this->currentUser();

        if (!Thread::isId($id)) {
            return $this->threadNotFound();
        }

        // Non-participants get the same 404 as a missing thread, to not leak existence.
        $thread = Thread::query()
            ->whereKey((int) $id)
            ->forParticipant($user->id)
            ->first();

        if (!$thread) {
            return $this->threadNotFound();
        }

        return response()->json($this->presentThreadWithLatestMessages($thread));
    }

    public function getThreadByUser(string $id): JsonResponse
    {
        $user = $this->currentUser();

        if (!Thread::isId($id)) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        $otherId = (int) $id;

        if ($otherId === (int) $user->id) {
            return response()->json(['message' => 'You cannot start a conversation with yourself.'], 422);
        }

        if (!User::query()->whereKey($otherId)->exists()) {
            return response()->json(['message' => 'User not found.'], 404);
        }

        [$thread] = $this->findOrCreateOneToOne((int) $user->id, $otherId);

        return response()->json($this->presentThreadWithLatestMessages($thread));
    }

    public function getThreads(): JsonResponse
    {
        $user = $this->currentUser();

        $threads = Thread::query()
            ->forParticipant($user->id)
            ->with(['participants' => $this->participantColumns(), 'latestMessage'])
            ->withMax('messages', 'created_at')
            ->orderByRaw('COALESCE(messages_max_created_at, threads.updated_at, threads.created_at) DESC')
            ->orderByDesc('threads.id')
            ->get();

        // The sidebar only renders the last message as a preview: send just that one in `messages`.
        $payload = $threads->map(function (Thread $thread) {
            $messages = $thread->latestMessage ? collect([$thread->latestMessage]) : collect();

            return $this->presentThread($thread, $messages);
        })->values();

        return response()->json($payload);
    }

    public function createThread(PostThreadRequest $request): JsonResponse
    {
        $user = $this->currentUser();
        $selfId = (int) $user->id;

        $otherIds = collect($request->validated('participants'))
            ->map(fn ($id) => (int) $id)
            ->reject(fn (int $id) => $id === $selfId)
            ->unique()
            ->values();

        if ($otherIds->isEmpty()) {
            return response()->json([
                'message' => 'A thread needs at least one participant other than yourself.',
                'errors' => ['participants' => ['A thread needs at least one participant other than yourself.']],
            ], 422);
        }

        if ($otherIds->count() === 1) {
            [$thread, $created] = $this->findOrCreateOneToOne($selfId, $otherIds->first());

            return response()->json($this->presentThreadWithLatestMessages($thread), $created ? 201 : 200);
        }

        $thread = DB::transaction(function () use ($selfId, $otherIds) {
            $thread = new Thread();
            $thread->type = Thread::TYPE_GROUP;
            $thread->save();
            $thread->participants()->attach($otherIds->prepend($selfId)->all());

            return $thread;
        });

        return response()->json($this->presentThreadWithLatestMessages($thread), 201);
    }

    public function getContacts(): JsonResponse
    {
        $user = $this->currentUser();

        $contacts = User::query()
            ->select(self::CONTACT_COLUMNS)
            ->whereKeyNot($user->id)
            ->orderBy('name')
            ->orderBy('id')
            ->get();

        return response()->json($contacts);
    }

    public function searchContacts(string $query): JsonResponse
    {
        $user = $this->currentUser();
        $query = trim($query);

        if ($query === '') {
            return response()->json([]);
        }

        if (mb_strlen($query) > self::SEARCH_MAX_LENGTH) {
            return response()->json(['message' => 'The search query is too long.'], 422);
        }

        // Escape LIKE wildcards with "!" (portable across MySQL and SQLite, unlike backslash).
        $like = '%' . str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $query) . '%';

        $contacts = User::query()
            ->select(self::CONTACT_COLUMNS)
            ->whereKeyNot($user->id)
            ->where(function (Builder $q) use ($like) {
                $q->whereRaw("email LIKE ? ESCAPE '!'", [$like])
                    ->orWhereRaw("name LIKE ? ESCAPE '!'", [$like]);
            })
            ->orderBy('name')
            ->orderBy('id')
            ->limit(self::SEARCH_LIMIT)
            ->get();

        return response()->json($contacts);
    }

    public function sendMessage(string $threadId, PostMessageRequest $request): JsonResponse
    {
        // PostMessageRequest::authorize() already ensured the user is a participant of $threadId (403 otherwise).
        $user = $this->currentUser();

        $message = new Message();
        $message->author_id = (int) $user->id;
        $message->thread_id = (int) $threadId;
        $message->body = $request->validated('body');
        $message->content_type = 'text';
        $message->save();

        Thread::query()->whereKey($message->thread_id)->update(['updated_at' => $message->created_at]);

        try {
            event(new NewMessage($message));
        } catch (\Throwable $e) {
            // The message is stored: a websocket outage must not turn the request into a 500.
            report($e);
        }

        return response()->json([
            'result' => 'success',
            'message' => $message->toPublicArray(),
        ]);
    }

    private function currentUser(): User
    {
        /** @var User|null $user */
        $user = auth('api')->user();

        // Routes are behind auth:api, this is a safety net.
        abort_if($user === null, response()->json(['message' => 'Requires authentication'], 401));

        return $user;
    }

    private function threadNotFound(): JsonResponse
    {
        return response()->json(['message' => 'Thread not found.'], 404);
    }

    /**
     * Eager-load constraint selecting only the user columns safe to expose to other participants.
     */
    private function participantColumns(): \Closure
    {
        return function (BelongsToMany $q) {
            $q->select(Thread::PARTICIPANT_COLUMNS);
        };
    }

    /**
     * Find the ONE_TO_ONE thread between two users, or create it.
     * Serialized per pair of users (row locks on both users) so double clicks can't create duplicates.
     *
     * @return array{0: Thread, 1: bool} [thread, created]
     */
    private function findOrCreateOneToOne(int $userId, int $otherId): array
    {
        return DB::transaction(function () use ($userId, $otherId) {
            $ids = [$userId, $otherId];
            sort($ids);

            // Lock both user rows in a stable order: concurrent requests for the same pair wait here.
            User::query()->whereKey($ids)->orderBy('id')->lockForUpdate()->get(['id']);

            $existing = Thread::query()
                ->where('type', Thread::TYPE_ONE_TO_ONE)
                ->forParticipant($userId)
                ->forParticipant($otherId)
                ->orderBy('id')
                ->first();

            if ($existing) {
                return [$existing, false];
            }

            $thread = new Thread();
            $thread->type = Thread::TYPE_ONE_TO_ONE;
            $thread->save();
            $thread->participants()->attach([$userId, $otherId]);

            return [$thread, true];
        });
    }

    /**
     * Thread with safe participant fields and its latest messages (max THREAD_MESSAGES_LIMIT), oldest first.
     */
    private function presentThreadWithLatestMessages(Thread $thread): array
    {
        $thread->load(['participants' => $this->participantColumns()]);

        $messages = $thread->messages()
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit(self::THREAD_MESSAGES_LIMIT)
            ->get()
            ->reverse()
            ->values();

        return $this->presentThread($thread, $messages);
    }

    /**
     * @param Collection<int, Message> $messages
     */
    private function presentThread(Thread $thread, Collection $messages): array
    {
        return [
            'id' => (int) $thread->id,
            'type' => $thread->type,
            'unread_count' => (int) ($thread->unread_count ?? 0),
            'created_at' => $thread->created_at?->toJSON(),
            'updated_at' => $thread->updated_at?->toJSON(),
            'participants' => $thread->participants
                ->map(fn (User $p) => [
                    'id' => (int) $p->id,
                    'name' => $p->name,
                    'email' => $p->email,
                    'avatar' => $p->avatar,
                ])
                ->values()
                ->all(),
            'messages' => $messages->map(fn (Message $m) => $m->toPublicArray())->values()->all(),
        ];
    }
}
