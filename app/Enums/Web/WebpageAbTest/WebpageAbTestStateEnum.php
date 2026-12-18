<?php

namespace App\Enums\Web\WebpageAbTest;

use App\Enums\EnumHelperTrait;

enum WebpageAbTestStateEnum: string
{
    use EnumHelperTrait;

    case DRAFT = 'draft';
    case RUNNING = 'running';
    case STOPPED = 'stopped';

    public static function labels(): array
    {
        return [
            'draft'   => __('Draft'),
            'running' => __('Running'),
            'stopped' => __('Stopped'),
        ];
    }
}
