<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @mixin Builder
 * @mixin \Illuminate\Database\Query\Builder
 * @property int $id
 * @property string $name
 * @property string $notes
 * @property boolean $completed
 * @property string $due_date
 * @property User $user
 * @property int $user_id
 */
class Todo extends Authenticable
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'notes',
        'completed',
        'due_date',
    ];

    /**
     * Timezone the business days ("today", "tomorrow", due dates) live in.
     * The app timezone stays UTC; only date computations use this one.
     */
    public const TIMEZONE = 'Europe/Rome';

    public function user(): BelongsTo {
        return $this->belongsTo(User::class);
    }

    /**
     * Only the owner or an admin may read / change a todo.
     */
    public function isAccessibleBy(?User $user): bool
    {
        if (!$user) {
            return false;
        }

        return (bool) $user->is_admin || (int) $this->user_id === (int) $user->id;
    }

    /**
     * Today's date (Y-m-d) in the business timezone.
     */
    public static function today(): string
    {
        return Carbon::now(self::TIMEZONE)->toDateString();
    }

    /**
     * Tomorrow's date (Y-m-d) in the business timezone.
     */
    public static function tomorrow(): string
    {
        return Carbon::now(self::TIMEZONE)->addDay()->toDateString();
    }

    /**
     * Normalize an incoming due date to "Y-m-d", or null when it is not valid.
     *
     * Accepted formats:
     *  - "Y-m-d" (preferred)
     *  - "d/m/Y"
     *  - ISO 8601 datetime (converted to Europe/Rome, then the date is taken)
     *  - numeric millisecond timestamp (legacy, interpreted in Europe/Rome)
     */
    public static function normalizeDueDate(mixed $value): ?string
    {
        if (is_int($value) || is_float($value) || (is_string($value) && preg_match('/^\d{1,15}$/', trim($value)))) {
            $ms = (int) $value;
            if ($ms <= 0) {
                return null;
            }

            return Carbon::createFromTimestampMs($ms)->setTimezone(self::TIMEZONE)->toDateString();
        }

        if (!is_string($value)) {
            return null;
        }

        $value = trim($value);

        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[3], (int) $m[1])
                ? sprintf('%04d-%02d-%02d', $m[1], $m[2], $m[3])
                : null;
        }

        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $value, $m)) {
            return checkdate((int) $m[2], (int) $m[1], (int) $m[3])
                ? sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1])
                : null;
        }

        // ISO 8601 datetime, e.g. 2024-11-15T23:30:00.000Z or 2024-11-15T10:00:00+01:00
        if (preg_match('/^(\d{4})-(\d{2})-(\d{2})T\d{2}:\d{2}(:\d{2}(\.\d+)?)?(Z|[+-]\d{2}:?\d{2})?$/i', $value, $m)) {
            if (!checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return null;
            }

            try {
                // Without an explicit offset the time is taken as Rome local time.
                return Carbon::parse($value, self::TIMEZONE)->setTimezone(self::TIMEZONE)->toDateString();
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }
}
