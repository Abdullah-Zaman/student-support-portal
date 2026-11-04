<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A Gmail thread in one staff member's mailbox that belongs to an
 * application. The inbox sync only ever reads threads listed here.
 *
 * @property int $user_id
 * @property int $application_id
 * @property string $gmail_thread_id
 * @property string|null $history_id
 */
class CorrespondenceMailboxThread extends Model
{
    protected $fillable = ['user_id', 'application_id', 'gmail_thread_id', 'history_id'];

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }
}
