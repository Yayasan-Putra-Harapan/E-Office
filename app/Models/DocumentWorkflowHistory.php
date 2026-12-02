<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;

class DocumentWorkflowHistory extends Model
{
    protected $fillable = [
        'document_type',
        'document_id',
        'actor_id',
        'event',
        'from_state',
        'to_state',
        'output',
    ];

    public function document(): MorphTo
    {
        return $this->morphTo();
    }

    public function actor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'actor_id');
    }
}
