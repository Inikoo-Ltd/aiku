<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Tue, 01 Dec 2026 06:40:00 Malaysia Time, Kuala Lumpur, Malaysia
 * Copyright (c) 2026, Raul A Perusquia Flores
 */

namespace App\Enums\UI\DevOps;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;

enum ClaudeRunsTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case OVERVIEW = 'overview';
    case RUNS = 'runs';

    public function blueprint(): array
    {
        return match ($this) {
            self::OVERVIEW => [
                'title' => __('Overview'),
                'icon'  => 'fal fa-tachometer-alt-fast',
            ],
            self::RUNS => [
                'title' => __('Runs'),
                'icon'  => 'fal fa-list',
            ],
        };
    }
}
