<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use App\Notifications\ResetPasswordNotification;
use Illuminate\Foundation\Auth\User as Authenticable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\HasApiTokens;
use Tymon\JWTAuth\Contracts\JWTSubject;

/**
 * @mixin Builder
 * @mixin \Illuminate\Database\Query\Builder
 * @property string $email
 * @property string $auth0_id
 * @property boolean $is_admin
 * @property string $avatar
 * @property string $name
 * @property string $password
 * @property int|null $token_version
 * @property Todo[] $todos
 * @property Thread[] $threads
 */
class User extends Authenticable implements JWTSubject
{
    use HasApiTokens, HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'email',
        'auth0_id'
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * auth0_id stays visible: the admin user pages display it.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
        'token_version',
    ];

    /**
     * Whether the users table already has the token_version column
     * (lets the code run before the migration has been applied).
     */
    private static ?bool $hasTokenVersionColumn = null;

    public static function supportsTokenVersion(): bool
    {
        if (self::$hasTokenVersionColumn === null) {
            try {
                self::$hasTokenVersionColumn = Schema::hasColumn('users', 'token_version');
            } catch (\Throwable) {
                self::$hasTokenVersionColumn = false;
            }
        }

        return self::$hasTokenVersionColumn;
    }

    /**
     * Current token version (missing column / null => 0).
     */
    public function currentTokenVersion(): int
    {
        return (int) ($this->getAttribute('token_version') ?? 0);
    }

    /**
     * Invalidate every JWT issued so far for this user. Caller must save().
     */
    public function bumpTokenVersion(): void
    {
        if (self::supportsTokenVersion()) {
            $this->setAttribute('token_version', $this->currentTokenVersion() + 1);
        }
    }

    public function todos(): HasMany {
        return $this->hasMany(Todo::class);
    }

    public function threads(): BelongsToMany {
        return $this->belongsToMany(Thread::class, 'thread_user', 'user_id', 'thread_id')
            ->with('participants')
            ->with('messages');
    }

    public function sendPasswordResetNotification($token): void
    {
        $this->notify(new ResetPasswordNotification($token));
    }

    /**
     * Issue a new JWT for this user with the given extra claims.
     *
     * The payload factory is a singleton that keeps the claims of the last
     * token it built; reset it so claims (e.g. impersonator_id) never leak
     * from one token into the next within the same process.
     */
    public function issueJwt(array $claims = []): string
    {
        /** @var \Tymon\JWTAuth\JWTAuth $jwt */
        $jwt = app('tymon.jwt.auth');
        $jwt->factory()->emptyClaims();

        return $jwt->claims($claims)->fromUser($this);
    }

    public function getJWTIdentifier()
    {
        return $this->getKey();
    }

    public function getJWTCustomClaims()
    {
        return [
            'tv' => $this->currentTokenVersion(),
        ];
    }
}
