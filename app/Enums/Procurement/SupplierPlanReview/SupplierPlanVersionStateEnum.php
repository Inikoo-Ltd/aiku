<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Enums\Procurement\SupplierPlanReview;

use App\Enums\EnumHelperTrait;

enum SupplierPlanVersionStateEnum: string
{
    use EnumHelperTrait;

    case DRAFT = 'draft';
    case PUBLISHED = 'published';
    case SUPERSEDED = 'superseded';

    public static function labels(): array
    {
        return [
            'draft'      => __('Draft'),
            'published'  => __('Published'),
            'superseded' => __('Superseded'),
        ];
    }
}
