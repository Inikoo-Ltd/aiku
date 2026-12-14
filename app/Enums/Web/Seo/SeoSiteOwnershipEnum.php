<?php

/*
 * Author: stewicca <stewicalf@gmail.com>
 * Copyright (c) 2026, Steven Wicca Alfredo
 */

namespace App\Enums\Web\Seo;

use App\Enums\EnumHelperTrait;

enum SeoSiteOwnershipEnum: string
{
    use EnumHelperTrait;

    case INTERNAL = 'internal';
    case EXTERNAL = 'external';
}
