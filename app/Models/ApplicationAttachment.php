<?php

namespace App\Models;

use App\Models\Concerns\HasUlid;
use Database\Factories\ApplicationAttachmentFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * @property string $ulid
 */
class ApplicationAttachment extends Model
{
    /** @use HasFactory<ApplicationAttachmentFactory> */
    use HasFactory, HasUlid;

    protected $fillable = [
        'application_id',
        'message_id',
        'uploaded_by',
        'original_name',
        'file_path',
        'mime_type',
        'size',
    ];

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return BelongsTo<ApplicationMessage, $this>
     */
    public function message(): BelongsTo
    {
        return $this->belongsTo(ApplicationMessage::class, 'message_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function uploader(): BelongsTo
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }
}
