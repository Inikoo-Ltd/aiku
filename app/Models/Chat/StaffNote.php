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
 * One of a person's My notes (INI-788), encrypted on their device. Not a chat message: search, notifications, access
 * reviews and the assistant never read it, and aiku cannot.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property string $key_id
 * @property int $version
 * @property string $nonce
 * @property string $ciphertext
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read User $user
 */
class StaffNote extends Model
{
    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array{id: string, key_id: string, version: int, nonce: string, ciphertext: string, updated_at: string|null}
     */
    public function forOwner(): array
    {
        return [
            'id'         => $this->ulid,
            'key_id'     => $this->key_id,
            'version'    => $this->version,
            'nonce'      => $this->nonce,
            'ciphertext' => $this->ciphertext,
            'updated_at' => $this->updated_at?->toIso8601String(),
        ];
    }
}
