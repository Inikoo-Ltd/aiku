<?php

/*
    * Author: Vika Aqordi
    * Created on: 2026-12-08 14:00
    * Github: https://github.com/aqordeon
    * Copyright: 2026
*/

namespace App\Enums\Procurement\SupplierPlanReview;

use App\Enums\EnumHelperTrait;

enum SupplierPlanLineDecisionEnum: string
{
    use EnumHelperTrait;

    case ACCEPTED = 'accepted';
    case AMENDED = 'amended';
    case DEFERRED = 'deferred';
    case DECLINED = 'declined';

    public static function labels(): array
    {
        return [
            'accepted' => __('Accepted'),
            'amended'  => __('Amended'),
            'deferred' => __('Deferred'),
            'declined' => __('Declined'),
        ];
    }

    public function plansAnOrder(): bool
    {
        return $this === self::ACCEPTED || $this === self::AMENDED;
    }
}
