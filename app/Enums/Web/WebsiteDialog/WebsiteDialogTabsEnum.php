<?php

namespace App\Enums\Web\WebsiteDialog;

use App\Enums\EnumHelperTrait;
use App\Enums\HasTabs;

enum WebsiteDialogTabsEnum: string
{
    use EnumHelperTrait;
    use HasTabs;

    case SHOWCASE = 'showcase';
    case SNAPSHOTS = 'snapshots';
    case HISTORY = 'history';

    public function blueprint(): array
    {
        return match ($this) {
            WebsiteDialogTabsEnum::SHOWCASE => [
                'title' => __('Showcase'),
                'icon'  => 'fal fa-tachometer-alt-fast',
                'type'  => 'icon',
            ],
            WebsiteDialogTabsEnum::SNAPSHOTS => [
                'title' => __('Snapshots'),
                'icon'  => 'fal fa-layer-group',
                'type'  => 'icon',
            ],
            WebsiteDialogTabsEnum::HISTORY => [
                'title' => __('History'),
                'icon'  => 'fal fa-clock',
                'type'  => 'icon',
                'align' => 'right',
            ],
        };
    }

    public static function labels(): array
    {
        return [
            'showcase'  => __('Showcase'),
            'snapshots' => __('Snapshots'),
            'history'   => __('History'),
        ];
    }
}
