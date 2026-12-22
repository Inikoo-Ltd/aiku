<?php

/*
 * Author: Raul Perusquia <raul@inikoo.com>
 * Created: Wed, 08 May 2024 14:32:45 British Summer Time, Sheffield, UK
 * Copyright (c) 2024, Raul A Perusquia Flores
 */

namespace App\Enums\UI\Production;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;

enum ArtefactTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case SHOWCASE                = 'showcase';
    case CURRENT_ORDERS          = 'current_orders';
    case BATCHES                 = 'batches';
    case MANUFACTURE_TASKS       = 'manufacture_tasks';
    case LABELS                  = 'labels';
    case COMPLIANCE              = 'compliance';
    case HISTORY                 = 'history';

    public function blueprint(): array
    {
        return match ($this) {
            ArtefactTabsEnum::CURRENT_ORDERS => [
                'title' => __('Current orders'),
                'icon'  => 'fal fa-clipboard-list',
            ],
            ArtefactTabsEnum::BATCHES => [
                'title' => __('Production history'),
                'icon'  => 'fal fa-layer-group',
            ],
            ArtefactTabsEnum::MANUFACTURE_TASKS => [
                'title' => __('Manufacture tasks'),
                'icon'  => 'fal fa-hamsa',
            ],
            ArtefactTabsEnum::LABELS => [
                'title' => __('Labels'),
                'icon'  => 'fal fa-tags',
            ],
            ArtefactTabsEnum::COMPLIANCE => [
                'title' => __('Compliance'),
                'icon'  => 'fal fa-clipboard-check',
            ],
            ArtefactTabsEnum::HISTORY => [
                'align' => 'right',
                'type'  => 'icon',
                'title' => __('History'),
                'icon'  => 'fal fa-clock',
            ],
            ArtefactTabsEnum::SHOWCASE => [
                'title' => __('Showcase'),
                'icon'  => 'fas fa-info-circle',
            ],
        };
    }
}
