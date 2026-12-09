<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Enums\Procurement\SupplierPlanReview;

use App\Enums\EnumHelperTrait;

enum SupplierPlanReviewStateEnum: string
{
    use EnumHelperTrait;

    case NOT_REQUESTED = 'not_requested';
    case AWAITING_REVIEW = 'awaiting_review';
    case REVIEWED = 'reviewed';
    case DEFERRED = 'deferred';

    public static function labels(): array
    {
        return [
            'not_requested'   => __('Not reviewed yet'),
            'awaiting_review' => __('Awaiting buyer review'),
            'reviewed'        => __('Buyer reviewed'),
            'deferred'        => __('Deferred'),
        ];
    }
}
