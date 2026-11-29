<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * @mixin Builder
 * @mixin \Illuminate\Database\Query\Builder
 * @property int $id
 * @property string $type
 * @property Message[] $messages
 * @property Message|null $latestMessage
 * @property User[] $participants
 * @method static Builder forParticipant(int $userId)
 */
class Thread extends Model
{
    use HasFactory;

    public const TYPE_ONE_TO_ONE = 'ONE_TO_ONE';
    public const TYPE_GROUP = 'GROUP';

    /**
     * User columns that are safe to expose to other chat participants.
     */
    public const PARTICIPANT_COLUMNS = ['users.id', 'users.name', 'users.email', 'users.avatar'];

    public function messages(): HasMany {
        return $this->hasMany(Message::class);
    }

    public function latestMessage(): HasOne {
        return $this->hasOne(Message::class)->latestOfMany();
    }

    public function participants(): BelongsToMany {
        return $this->belongsToMany(User::class, 'thread_user', 'thread_id', 'user_id');
    }

    /**
     * Restrict the query to threads the given user takes part in.
     */
    public function scopeForParticipant(Builder $query, int $userId): Builder
    {
        return $query->whereHas('participants', function (Builder $q) use ($userId) {
            $q->where('users.id', $userId);
        });
    }

    /**
     * Whether the given user is a participant of the given thread.
     * Returns false (never throws) for unknown threads.
     */
    public static function userParticipates(int|string|null $threadId, int|string|null $userId): bool
    {
        if (!self::isId($threadId) || !self::isId($userId)) {
            return false;
        }

        return static::query()
            ->whereKey((int) $threadId)
            ->forParticipant((int) $userId)
            ->exists();
    }

    public static function isId(mixed $value): bool
    {
        if (is_int($value)) {
            return $value > 0;
        }

        return is_string($value) && $value !== '' && strlen($value) <= 18 && ctype_digit($value) && (int) $value > 0;
    }
}
