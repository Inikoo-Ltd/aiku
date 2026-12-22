<?php

/*
 * Author: Ganes <gustiganes@gmail.com>
 * Created on: 27-03-2025, Bali, Indonesia
 * Github: https://github.com/Ganes556
 * Copyright: 2025
 *
*/

namespace App\Enums\Web\Webpage;

use App\Enums\EnumHelperTrait;
use Illuminate\Support\Arr;

enum WebpageSeoStructureTypeEnum: string
{
    use EnumHelperTrait;

    case ECOMMERCE = 'ecommerce';
    case ORGANISATION = 'organisation';
    case NEWS = 'news';



    public static function labels(): array
    {
        return [
            'ecommerce' => __('E-commerce'),
            'organisation' => __('Organisation'),
            'news' => __('News'),
        ];
    }

    public function label(): string
    {
        return Arr::get($this->labels(), $this->value);
    }
}
