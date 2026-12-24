<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Thu, 24 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Models\SysAdmin\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * The key of one person's My notes (INI-788), locked twice on their device: with their notes passphrase and with their
 * recovery key. aiku never receives either, so nobody here can open it.
 *
 * @property int $id
 * @property int $user_id
 * @property string $key_id
 * @property int $revision
 * @property int $format
 * @property int $iterations
 * @property string $salt
 * @property string $passphrase_nonce
 * @property string $passphrase_wrapped_key
 * @property string $recovery_nonce
 * @property string $recovery_wrapped_key
 * @property string $write_proof_hash
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
class StaffNoteKey extends Model
{
    protected $guarded = [];

    protected $hidden = ['salt', 'passphrase_nonce', 'passphrase_wrapped_key', 'recovery_nonce', 'recovery_wrapped_key', 'write_proof_hash'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
