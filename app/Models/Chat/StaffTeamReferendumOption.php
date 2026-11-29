<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Sun, 29 Nov 2026 20:00:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Chat;

use App\Models\Traits\HasImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\MediaLibrary\HasMedia;

class StaffTeamReferendumOption extends Model implements HasMedia
{
    use HasImage;

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_keep' => 'boolean',
            'crest'   => 'array',
        ];
    }

    public function referendum(): BelongsTo
    {
        return $this->belongsTo(StaffTeamReferendum::class, 'staff_team_referendum_id');
    }
}
