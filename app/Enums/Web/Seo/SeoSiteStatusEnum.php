<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Enums\Web\Seo;

use App\Enums\EnumHelperTrait;

enum SeoSiteStatusEnum: string
{
    use EnumHelperTrait;

    case ACTIVE   = 'active';
    case INACTIVE = 'inactive';
    case RESEARCH = 'research';
}
