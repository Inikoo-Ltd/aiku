<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Fri, 25 Dec 2026 05:30:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use Illuminate\Database\Eloquent\Model;

/**
 * One of a person's normal My notes (INI-788), encrypted at rest with the app key. Notes of the Hidden folder are StaffNote.
 * Never audited, indexed for search or shown to anybody but its author.
 *
 * @property int $id
 * @property string $ulid
 * @property int $user_id
 * @property int $version
 * @property string $content JSON with title and text
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class StaffPlainNote extends Model
{
    protected $guarded = [];

    protected $hidden = ['content'];

    protected function casts(): array
    {
        return ['content' => 'encrypted'];
    }

    /**
     * @return array{id: string, version: int, content: string, updated_at: string|null}
     */
    public function forOwner(): array
    {
        return ['id' => $this->ulid, 'version' => $this->version, 'content' => $this->content, 'updated_at' => $this->updated_at?->toIso8601String()];
    }
}
