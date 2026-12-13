<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Catatan progres atau perubahan status pada job. */
class JobNote extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['job_id', 'user_id', 'kind', 'body'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
