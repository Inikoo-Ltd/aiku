<?php

/*
 * Author Louis Perez
 * Created on 31-12-2026-13h-10m
 * GitHub: https://github.com/louis-perez
 * Copyright 2026
*/

namespace App\Enums\UI\Dispatch;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;

enum PrintStationsTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case COMPUTERS = 'computers';
    case PRINTS = 'prints';

    public function blueprint(): array
    {
        return match ($this) {
            self::COMPUTERS => [
                'title' => __('Computers'),
                'icon'  => 'fal fa-desktop',
            ],
            self::PRINTS => [
                'title' => __('Prints'),
                'icon'  => 'fal fa-print',
            ],
        };
    }
}
