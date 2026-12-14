<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserDigitalSignature extends Model
{
    protected $fillable = [
        'user_id',
        'signer_name',
        'signer_title',
        'signer_department',
        'signature_image',
        'pin_hash',
        'public_key',
        'private_key_encrypted',
        'key_fingerprint',
        'is_active',
    ];

    protected $hidden = [
        'pin_hash',
        'private_key_encrypted',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
