<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Enums\Web\Seo;

use App\Enums\EnumHelperTrait;

enum SeoAuditStateEnum: string
{
    use EnumHelperTrait;

    case RUNNING   = 'running';
    case COMPLETED = 'completed';
    case BLOCKED   = 'blocked';
    case FAILED    = 'failed';
}
