<?php

namespace App\Actions\Traits\Dashboards\Settings;

use App\Enums\UI\Dashboard\PartnerSalesTypeEnum;
use Illuminate\Support\Arr;

trait WithDashboardPartnersTypeSettings
{
    public function dashboardPartnersTypeSettings(array $settings, string $align = 'left'): array
    {
        $id = 'partners_type';

        return [
            'id'      => $id,
            'display' => true,
            'align'   => $align,
            'type'    => 'toggle',
            'value'   => $this->dashboardPartnerSales($settings)->value,
            'options' => PartnerSalesTypeEnum::options(),
        ];
    }

    public function dashboardPartnerSales(array $settings): PartnerSalesTypeEnum
    {
        return PartnerSalesTypeEnum::tryFrom((string) Arr::get($settings, 'partners_type')) ?? PartnerSalesTypeEnum::EXTERNAL;
    }
}
