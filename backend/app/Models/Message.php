<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @mixin Builder
 * @mixin \Illuminate\Database\Query\Builder
 * @property int $id
 * @property int $author_id
 * @property int $thread_id
 * @property string $content_type
 * @property string $body
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property Attachment[] $attachments
 * @property Thread $thread
 */
class Message extends Model
{
    use HasFactory;

    public const MAX_BODY_LENGTH = 5000;

    protected $casts = [
        'author_id' => 'integer',
        'thread_id' => 'integer',
    ];

    public function attachments(): HasMany {
        return $this->hasMany(Attachment::class);
    }

    public function thread(): BelongsTo {
        return $this->belongsTo(Thread::class);
    }

    /**
     * Public representation of a message, shared by the REST API and the broadcast payload.
     *
     * @return array{id:int, thread_id:int, author_id:int, body:string, content_type:string, created_at:?string, updated_at:?string}
     */
    public function toPublicArray(): array
    {
        return [
            'id' => (int) $this->id,
            'thread_id' => (int) $this->thread_id,
            'author_id' => (int) $this->author_id,
            'body' => (string) $this->body,
            'content_type' => (string) $this->content_type,
            'created_at' => $this->created_at?->toJSON(),
            'updated_at' => $this->updated_at?->toJSON(),
        ];
    }
}
