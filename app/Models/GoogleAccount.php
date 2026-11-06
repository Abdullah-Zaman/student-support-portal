<?php

namespace App\Models;

use Database\Factories\GoogleAccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * A staff member's connected Gmail, used to send forwards from their own
 * account (gmail.send scope only). Tokens are encrypted at rest; no
 * Google password is ever stored.
 *
 * @property int $id
 * @property int $user_id
 * @property string $google_email
 * @property string|null $access_token
 * @property string $refresh_token
 * @property Carbon|null $token_expires_at
 * @property string|null $scopes
 * @property bool $needs_reconnect
 * @property Carbon $connected_at
 * @property Carbon|null $inbox_synced_at
 */
class GoogleAccount extends Model
{
    /** @use HasFactory<GoogleAccountFactory> */
    use HasFactory;

    public const GMAIL_SEND_SCOPE = 'https://www.googleapis.com/auth/gmail.send';

    public const GMAIL_READONLY_SCOPE = 'https://www.googleapis.com/auth/gmail.readonly';

    public const GMAIL_MODIFY_SCOPE = 'https://www.googleapis.com/auth/gmail.modify';

    /**
     * A token holding the mailbox scope may only exist for a user who may
     * use the mailbox.
     */
    protected static function booted(): void
    {
        static::saving(function (GoogleAccount $account): void {
            $scopesChanged = ! $account->exists || $account->isDirty('scopes');

            if ($scopesChanged && $account->hasModifyScope() && ! $account->user()->first()?->canUseMailbox()) {
                throw new LogicException('The mailbox scope is only for users with the mailbox enabled.');
            }
        });
    }

    public function hasModifyScope(): bool
    {
        return in_array(self::GMAIL_MODIFY_SCOPE, preg_split('/\s+/', (string) $this->scopes, -1, PREG_SPLIT_NO_EMPTY) ?: [], true);
    }

    protected $fillable = [
        'user_id',
        'google_email',
        'access_token',
        'refresh_token',
        'token_expires_at',
        'scopes',
        'needs_reconnect',
        'connected_at',
        'inbox_synced_at',
    ];

    protected $hidden = [
        'access_token',
        'refresh_token',
    ];

    protected function casts(): array
    {
        return [
            'access_token' => 'encrypted',
            'refresh_token' => 'encrypted',
            'token_expires_at' => 'datetime',
            'needs_reconnect' => 'boolean',
            'connected_at' => 'datetime',
            'inbox_synced_at' => 'datetime',
        ];
    }

    /**
     * Whether Google granted the read-only scope, which is what lets the
     * portal import replies. Accounts connected before replies existed
     * only have gmail.send and must reconnect.
     */
    public function hasReadScope(): bool
    {
        return in_array(self::GMAIL_READONLY_SCOPE, preg_split('/\s+/', (string) $this->scopes, -1, PREG_SPLIT_NO_EMPTY) ?: [], true);
    }

    /**
     * Connected, not revoked, and allowed to read replies.
     */
    public function canReceiveReplies(): bool
    {
        return ! $this->needs_reconnect && $this->hasReadScope();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Whether the stored access token can still be used for a minute.
     */
    public function hasFreshAccessToken(): bool
    {
        return $this->access_token !== null
            && $this->token_expires_at !== null
            && $this->token_expires_at->isAfter(now()->addMinute());
    }
}
