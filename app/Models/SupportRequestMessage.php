<?php

namespace App\Models;

use App\Enums\RoleName;
use Database\Factories\SupportRequestMessageFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One reply on a support request, from the Super Admin or the reporter.
 * read_at is when the other side saw it ("Seen").
 *
 * @property int $support_request_id
 * @property int $sender_id
 * @property string $body
 * @property Carbon|null $read_at
 */
class SupportRequestMessage extends Model
{
    /** @use HasFactory<SupportRequestMessageFactory> */
    use HasFactory;

    protected $fillable = ['support_request_id', 'sender_id', 'body', 'read_at'];

    protected function casts(): array
    {
        return ['read_at' => 'datetime'];
    }

    /**
     * @return BelongsTo<SupportRequest, $this>
     */
    public function supportRequest(): BelongsTo
    {
        return $this->belongsTo(SupportRequest::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function sender(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sender_id');
    }

    /**
     * Messages the user has not read yet: sent by the other side, on a
     * request that is theirs (the reporter's own, or any for the Super Admin).
     *
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeUnreadFor(Builder $query, User $user): Builder
    {
        return $query->whereNull('read_at')
            ->where('sender_id', '!=', $user->id)
            ->whereHas('supportRequest', function (Builder $request) use ($user): void {
                if (! $user->hasRole(RoleName::SuperAdmin->value)) {
                    $request->where('reporter_id', $user->id);
                }
            });
    }
}
