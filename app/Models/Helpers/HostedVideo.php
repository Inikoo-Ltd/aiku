<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Mon, 07 Dec 2026 23:55:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Models\Helpers;

use Illuminate\Database\Eloquent\Model;

/**
 * A video file on the video bucket (HELP-5131), v/<md5>.mp4 with its poster beside it as .jpg.
 *
 * @property int $id
 * @property string $key
 * @property int|null $size
 * @property string|null $vimeo_id
 * @property string|null $title
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @mixin \Eloquent
 */
class HostedVideo extends Model
{
    protected $guarded = [];
}
