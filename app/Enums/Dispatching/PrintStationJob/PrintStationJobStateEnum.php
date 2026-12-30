<?php

/*
 * Author: Raul Perusquia
 * Created: Wed, 30 Dec 2026 13:20:00 Malaysia Time
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\Dispatching\PrintStationJob;

use App\Enums\EnumHelperTrait;

enum PrintStationJobStateEnum: string
{
    use EnumHelperTrait;

    case QUEUED = 'queued';
    case CLAIMED = 'claimed';
    case DONE = 'done';
    case FAILED = 'failed';
    case FELL_BACK = 'fell_back';
}
