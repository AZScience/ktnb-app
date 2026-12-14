<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SignedDocument extends Model
{
    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'id',
        'verification_code',
        'document_type',
        'source_id',
        'document_title',
        'document_date',
        'content_summary',
        'content_snapshot',
        'content_hash',
        'original_filename',
        'signatures',
        'status',
        'revoked_at',
        'revoked_by',
        'revoke_reason',
        'created_by',
    ];

    protected $casts = [
        'signatures' => 'array',
        'revoked_at' => 'datetime',
    ];

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
